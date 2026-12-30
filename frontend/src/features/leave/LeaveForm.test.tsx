// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ApiError } from '../../api/client'
import type { LeaveDto, LeaveInput } from '../../api/leaves'
import { LeaveForm } from './LeaveForm'
import { attachmentError, splitErrors } from './leaveFormRules'

afterEach(cleanup)

const people = [
  { id: 1, name: 'Daniel Lee' },
  { id: 2, name: 'Siti Noor' },
  { id: 3, name: 'Wei Ong' },
]

function setup(props: Partial<Parameters<typeof LeaveForm>[0]> = {}) {
  const onSubmit = vi.fn<(input: LeaveInput) => Promise<void>>().mockResolvedValue(undefined)
  render(
    <LeaveForm isManager={false} currentUser={people[0]} people={people} onSubmit={onSubmit} onClose={() => {}} {...props} />,
  )
  return { onSubmit, user: userEvent.setup() }
}

const optionNames = (label: string) =>
  within(screen.getByLabelText(label)).getAllByRole('option').map((o) => o.textContent)

const pick = (file: File) => fireEvent.change(screen.getByLabelText('Supporting attachment (optional)'), { target: { files: [file] } })

describe('LeaveForm', () => {
  it('locks the end date to the start date for AM or PM leave', async () => {
    const { user, onSubmit } = setup()
    fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '2030-03-04' } })
    await user.selectOptions(screen.getByLabelText('Period'), 'AM')
    const end = screen.getByLabelText('End date') as HTMLInputElement
    expect(end.disabled).toBe(true)
    expect(end.value).toBe('2030-03-04')

    fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '2030-03-06' } })
    expect(end.value).toBe('2030-03-06')
    await user.click(screen.getByRole('button', { name: 'Submit' }))
    expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ period: 'AM', from: '2030-03-06', to: '2030-03-06' }))
  })

  it('leaves the applicant out of the relief options, following the manager’s applicant choice', async () => {
    const { user, onSubmit } = setup({ isManager: true })
    expect(optionNames('Relief person (optional)')).toEqual(['None', 'Siti Noor', 'Wei Ong'])

    await user.selectOptions(screen.getByLabelText('Relief person (optional)'), 'Siti Noor')
    await user.selectOptions(screen.getByLabelText('Applicant'), 'Siti Noor')
    expect(optionNames('Relief person (optional)')).toEqual(['None', 'Daniel Lee', 'Wei Ong'])
    // The relief person picked earlier became the applicant, so the choice is cleared.
    expect((screen.getByLabelText('Relief person (optional)') as HTMLSelectElement).value).toBe('')

    await user.click(screen.getByRole('button', { name: 'Submit' }))
    expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ user_id: 2, relief_user_id: null }))
  })

  it('offers staff no applicant selector', () => {
    setup()
    expect(screen.queryByLabelText('Applicant')).toBeNull()
  })

  it('rejects a wrong file type or a file over 5 MB before calling the server', async () => {
    const { user, onSubmit } = setup()
    pick(new File(['x'], 'notes.txt', { type: 'text/plain' }))
    expect(screen.getByText('The attachment must be a PDF, JPG or PNG file.')).toBeTruthy()

    const big = new File(['x'], 'mc.pdf', { type: 'application/pdf' })
    Object.defineProperty(big, 'size', { value: 5 * 1024 * 1024 + 1 })
    pick(big)
    expect(screen.getByText('The attachment must not be larger than 5 MB.')).toBeTruthy()

    await user.click(screen.getByRole('button', { name: 'Submit' }))
    // The rejected file is dropped, so the application goes without it.
    expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ attachment: null }))
  })

  it('shows server errors beside their fields and unknown keys at the top', async () => {
    const { user, onSubmit } = setup()
    onSubmit.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', {
        from: ['You already have leave on 4 Mar 2030.'],
        type: ['Only 2 Annual leave day(s) remain for 2030.'],
        relief_user_id: ['The relief person cannot be the applicant.'],
        something_else: ['Please try again later.'],
      }),
    )
    await user.click(screen.getByRole('button', { name: 'Submit' }))

    const start = screen.getByLabelText('Start date')
    expect(start.getAttribute('aria-invalid')).toBe('true')
    expect(document.getElementById(start.getAttribute('aria-describedby') ?? '')?.textContent).toBe('You already have leave on 4 Mar 2030.')
    expect(screen.getByText('Only 2 Annual leave day(s) remain for 2030.')).toBeTruthy()
    expect(screen.getByText('The relief person cannot be the applicant.')).toBeTruthy()
    const form = screen.getByRole('dialog').querySelector('form')!
    expect(form.firstElementChild?.textContent).toBe('Please try again later.')
  })

  it('shows the current attachment when editing and sends a replacement file', async () => {
    const leave: LeaveDto = {
      id: 7,
      employee: { id: 1, name: 'Daniel Lee' },
      type: 'Medical',
      period: 'Full',
      from: '2030-03-04',
      to: '2030-03-05',
      days: 2,
      reason: 'Flu',
      attachment_name: 'mc-sample.pdf',
      awaiting_document: false,
      relief: { id: 3, name: 'Wei Ong' },
      notes: null,
      status: 'Pending',
      decided_by: null,
      decided_at: null,
      created_at: null,
      can: { update: true, decide: false, cancel: true },
    }
    const { user, onSubmit } = setup({ leave, isManager: true })
    expect(screen.queryByLabelText('Applicant')).toBeNull()
    expect(screen.getByText(/Current: mc-sample\.pdf/)).toBeTruthy()

    const replacement = new File(['%PDF'], 'mc-new.pdf', { type: 'application/pdf' })
    pick(replacement)
    await user.click(screen.getByRole('button', { name: 'Save' }))
    expect(onSubmit).toHaveBeenCalledWith(
      expect.objectContaining({ type: 'Medical', from: '2030-03-04', to: '2030-03-05', relief_user_id: 3, attachment: replacement }),
    )
    expect(onSubmit.mock.calls[0][0]).not.toHaveProperty('user_id')
  })
})

describe('leave form rules', () => {
  it('accepts PDF, JPG and PNG up to 5 MB', () => {
    expect(attachmentError(new File(['x'], 'scan.JPG', { type: 'image/jpeg' }))).toBeNull()
    expect(attachmentError(new File(['x'], 'scan.png', { type: '' }))).toBeNull()
    expect(attachmentError(new File(['x'], 'scan.pdf', { type: 'image/gif' }))).not.toBeNull()
  })

  it('groups nested keys under their field', () => {
    expect(splitErrors({ 'attachment.0': ['Too big.'], days: ['No days.'] })).toEqual({
      fields: { attachment: ['Too big.'] },
      general: ['No days.'],
    })
  })
})

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../test/renderWithProviders'
import type { ContactDto, ContactParams } from '../api/contacts'
import RelationsPage from './RelationsPage'

const state = vi.hoisted(() => ({
  contacts: [] as unknown[],
  lastParams: null as unknown,
  save: vi.fn(),
}))

// The server filters by group and search; the mock does the group part so tab switches show different rows.
vi.mock('../hooks/useContacts', () => ({
  useContacts: (params: ContactParams) => {
    state.lastParams = params
    const rows = (state.contacts as ContactDto[]).filter((c) => c.group === params.group)
    return { data: { data: rows }, isPending: false, isError: false }
  },
  useSaveContact: () => ({ mutateAsync: state.save }),
  useArchiveContact: () => ({ mutate: vi.fn() }),
  useDeleteContact: () => ({ mutate: vi.fn() }),
  useUploadContactPhoto: () => ({ mutate: vi.fn() }),
  useRemoveContactPhoto: () => ({ mutate: vi.fn() }),
}))
vi.mock('../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [] }) }))
vi.mock('../hooks/useProjects', () => ({ useProjects: () => ({ data: { projects: [] } }) }))

function contact(overrides: Partial<ContactDto>): ContactDto {
  return {
    id: 1, group: 'Staff', name: 'Aina Rahman', designation: 'Project Lead', department: null, phone: '+60 00-000 0001',
    email: 'aina@example.com', organisation: 'Pepper Labs', website: null, address: null, photo_url: null, tags: [], notes: null,
    manager: null, projects: [], last_interaction_at: null, archived: false, can_delete: true,
    ...overrides,
  }
}

const tab = (name: string) => screen.getByRole('tab', { name })

describe('RelationsPage', () => {
  beforeEach(() => {
    state.contacts = [
      contact({ id: 1 }),
      contact({ id: 2, group: 'Partner', name: 'Siti Noor', organisation: 'CloudCo' }),
      contact({ id: 3, group: 'Client', name: 'Puan Rosni', organisation: 'Agency B' }),
    ]
    state.save.mockReset()
  })

  it('renders the group tabs with Staff selected by default', () => {
    renderWithProviders(<RelationsPage />)
    expect(screen.getByRole('tablist', { name: 'Contact groups' })).toBeTruthy()
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).toEqual(['Staff', 'Partner', 'Client'])
    expect(tab('Staff').getAttribute('aria-selected')).toBe('true')
  })

  it('shows the Add contact button beside the tabs', () => {
    renderWithProviders(<RelationsPage />)
    const button = screen.getByRole('button', { name: 'Add contact' })
    expect(screen.getByRole('tablist').parentElement?.contains(button)).toBe(true)
  })

  it('requests and lists the contacts of the selected group', async () => {
    const user = userEvent.setup()
    renderWithProviders(<RelationsPage />)
    expect(screen.getByText('Aina Rahman')).toBeTruthy()
    expect(screen.queryByText('Siti Noor')).toBeNull()

    await user.click(tab('Client'))
    expect(screen.getByText('Puan Rosni')).toBeTruthy()
    expect((state.lastParams as ContactParams).group).toBe('Client')
  })

  it('sends a debounced search to the server', async () => {
    const user = userEvent.setup()
    renderWithProviders(<RelationsPage />)
    await user.type(screen.getByRole('searchbox', { name: 'Search contacts' }), 'rah')
    await new Promise((r) => setTimeout(r, 350))
    expect((state.lastParams as ContactParams).search).toBe('rah')
  })

  it('saves a new contact and selects its group tab', async () => {
    state.save.mockResolvedValue({})
    const user = userEvent.setup()
    renderWithProviders(<RelationsPage />)
    await user.click(screen.getByRole('button', { name: 'Add contact' }))
    await user.selectOptions(screen.getByLabelText('Group'), 'Partner')
    await user.type(screen.getByLabelText('Name'), 'Zed Partner')
    await user.type(screen.getByLabelText('Tags (comma separated)'), 'key account, technical')
    await user.click(screen.getByRole('button', { name: 'Save' }))

    expect(state.save).toHaveBeenCalledWith({
      id: undefined,
      input: expect.objectContaining({ group: 'Partner', name: 'Zed Partner', tags: ['key account', 'technical'] }),
    })
    await waitFor(() => expect(tab('Partner').getAttribute('aria-selected')).toBe('true'))
  })

  it('opens a detail panel with contact actions', async () => {
    const user = userEvent.setup()
    renderWithProviders(<RelationsPage />)
    await user.click(screen.getByRole('button', { name: 'Aina Rahman' }))
    const panel = screen.getByRole('dialog', { name: 'Contact Aina Rahman' })
    expect(panel.textContent).toContain('aina@example.com')
    expect(screen.getByRole('button', { name: /Archive/ })).toBeTruthy()
  })

  it('opens the tab named by a valid ?tab= value', () => {
    renderWithProviders(<RelationsPage />, { initialEntries: ['/relations?tab=Partner'] })
    expect(tab('Partner').getAttribute('aria-selected')).toBe('true')
    expect(screen.getByText('Siti Noor')).toBeTruthy()
  })

  it('falls back to Staff for an unknown ?tab= value', () => {
    renderWithProviders(<RelationsPage />, { initialEntries: ['/relations?tab=bogus'] })
    expect(tab('Staff').getAttribute('aria-selected')).toBe('true')
  })
})

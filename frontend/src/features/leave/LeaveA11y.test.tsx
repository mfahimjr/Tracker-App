// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { LeaveDto } from '../../api/leaves'
import { renderWithProviders } from '../../test/renderWithProviders'
import { today } from '../../lib/format'
import LeavePage from '../../pages/LeavePage'
import { LeaveTable } from './LeaveTable'

// Spec 14.19, 14.21: tables scroll sideways on phones, colours come from theme tokens, and every
// control is reachable by Tab with a visible focus ring.

vi.mock('../../store/useMe', () => ({
  useMe: () => ({ name: 'Wei Ong', email: '', phone: '', role: 'Staff', isManager: false }),
}))

vi.mock('../../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [] }) }))

vi.mock('../../hooks/useLeaves', async (importOriginal) => {
  const ok = (data: unknown) => ({ data, isPending: false, isError: false, isFetching: false })
  const day = today()
  return {
    ...(await importOriginal<object>()),
    useLeaves: () => ok({ data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }),
    useLeave: () => ok(undefined),
    useLeaveRoster: () =>
      ok([{ id: 1, employee: { id: 2, name: 'Siti Noor' }, type: 'Annual', period: 'Full', from: day, to: day, relief: null, status: 'Approved' }]),
    useLeaveBalances: () => ok({ data: [], year: 2030 }),
    useLeaveCalendar: () =>
      ok([{ id: 1, employee: { id: 2, name: 'Siti Noor' }, type: 'Annual', period: 'Full', from: day, to: day, status: 'Approved', pending: false }]),
    useLeaveAvailability: () => ok(undefined),
    useLeaveSummary: () => ok({ date: day, roster: [], upcoming: [], balances: { year: 2030, items: [] } }),
    useSaveLeave: () => ({ mutateAsync: vi.fn() }),
    useDecideLeave: () => ({ mutate: vi.fn() }),
  }
})

// Leave component sources, tests excluded, plus the page itself.
const sources: Record<string, string> = {
  ...import.meta.glob<string>(['./*.tsx', '!./*.test.tsx'], { query: '?raw', import: 'default', eager: true }),
  ...import.meta.glob<string>('../../pages/LeavePage.tsx', { query: '?raw', import: 'default', eager: true }),
}

const FOCUSABLE = 'button, a[href], input, select, textarea, [tabindex]'
const focusables = (root: HTMLElement) =>
  [...root.querySelectorAll<HTMLElement>(FOCUSABLE)].filter((el) => el.tabIndex >= 0 && !el.hasAttribute('disabled'))

const leave = (overrides: Partial<LeaveDto> = {}): LeaveDto => ({
  id: 7,
  employee: { id: 2, name: 'Siti Noor' },
  type: 'Annual',
  period: 'Full',
  from: '2099-03-02',
  to: '2099-03-03',
  days: 2,
  awaiting_document: false,
  relief: null,
  status: 'Pending',
  decided_by: null,
  decided_at: null,
  created_at: null,
  can: { update: true, decide: false, cancel: true },
  ...overrides,
})

describe('Leave page responsiveness and accessibility', () => {
  it('covers every leave component in the source scan', () => {
    expect(Object.keys(sources).length).toBeGreaterThan(10)
  })

  it('wraps every table in TableScroll', () => {
    for (const [file, src] of Object.entries(sources)) {
      const tables = src.match(/<table\b/g)?.length ?? 0
      const scrolls = src.match(/<TableScroll>/g)?.length ?? 0
      expect(scrolls, file).toBeGreaterThanOrEqual(tables)
    }
  })

  it('uses theme tokens instead of hardcoded colours', () => {
    // text-white on a token-coloured fill (bg-ac, TYPE_COLOR chips) follows ui.tsx Tag and primary Button.
    const banned = /#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(|\b(bg|border|outline|ring)-(white|black)\b|\btext-black\b|\b(bg|text|border|outline|ring)-(gray|slate|zinc|neutral|stone|red|green|blue|amber|yellow|orange|emerald|sky|indigo|violet|purple|pink|rose|teal|cyan|lime|fuchsia)-\d{2,3}\b/
    const textOnly = /\btext-white\b/
    for (const [file, src] of Object.entries(sources)) {
      expect(src.match(banned)?.[0], file).toBeUndefined()
      for (const line of src.split('\n').filter((l) => textOnly.test(l))) {
        expect(line, file).toMatch(/bg-ac|bg-grad|background|TYPE_COLOR|e\.pending/)
      }
    }
  })

  it('renders the roster and list tables inside a horizontal scroll region', () => {
    renderWithProviders(<LeavePage />, { role: 'Staff' })
    const roster = screen.getByRole('table')
    expect(roster.parentElement?.className).toContain('overflow-x-auto')
    renderWithProviders(<LeaveTable rows={[leave()]} loading={false} showApplicant actions={{ onDetails: vi.fn(), onEdit: vi.fn(), onCancel: vi.fn() }} />)
    for (const table of screen.getAllByRole('table')) expect(table.parentElement?.className).toContain('overflow-x-auto')
  })

  it('keeps day details reachable on phones, where chips shrink to a dot', () => {
    renderWithProviders(<LeavePage />, { role: 'Staff' })
    const dayButton = screen.getByRole('button', { name: /, 1 on leave/ })
    // The chip is hidden below md, so the button label and the roster carry the details.
    const chip = screen.getByTitle('Siti Noor · Annual')
    expect(chip.className).toContain('max-md:hidden')
    expect(dayButton.closest('div')?.parentElement?.querySelector('.md\\:hidden')).toBeTruthy()
  })

  it('reaches every control on the Daily Leave tab by Tab, each with a focus ring', async () => {
    const user = userEvent.setup()
    const { container } = renderWithProviders(<LeavePage />, { role: 'Staff' })
    const targets = focusables(container)
    expect(targets.length).toBeGreaterThan(5)
    const reached = new Set<Element>()
    for (let i = 0; i < targets.length; i++) {
      await user.tab()
      if (document.activeElement) reached.add(document.activeElement)
    }
    for (const el of targets) {
      expect(reached.has(el), el.outerHTML.slice(0, 80)).toBe(true)
      expect(el.className, el.outerHTML.slice(0, 80)).toMatch(/focus(-visible)?:outline-/)
    }
  })

  it('reaches the row actions of the leave list by Tab', async () => {
    const user = userEvent.setup()
    renderWithProviders(<LeaveTable rows={[leave()]} loading={false} showApplicant actions={{ onDetails: vi.fn(), onEdit: vi.fn(), onCancel: vi.fn() }} />)
    const row = screen.getAllByRole('row')[1]
    for (const name of ['Details', 'Edit', 'Cancel']) {
      await user.tab()
      expect(document.activeElement).toBe(within(row).getByRole('button', { name }))
    }
  })
})

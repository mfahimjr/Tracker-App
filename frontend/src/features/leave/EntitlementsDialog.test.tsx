// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import { ApiError } from '../../api/client'
import { calendarApi, entitlementsApi, leavesApi, summaryApi, type Entitlement } from '../../api/leaves'
import { usersApi } from '../../api/users'
import LeavePage from '../../pages/LeavePage'
import { EntitlementsDialog } from './EntitlementsDialog'
import { entitlementError } from './entitlementRules'
import { LeaveListTab } from './LeaveListTab'

const YEAR = new Date().getFullYear()

function ent(overrides: Partial<Entitlement> = {}): Entitlement {
  return {
    user_id: 2,
    user_name: 'Siti Noor',
    year: YEAR,
    type: 'Annual',
    days: 14,
    used: 3,
    pending: 1.5,
    remaining: 9.5,
    is_default: false,
    ...overrides,
  }
}

const ROWS: Entitlement[] = [
  ent(),
  ent({ type: 'Medical', days: 14, used: 0, pending: 0, remaining: 14, is_default: true }),
  ent({ type: 'Replacement', days: 0, used: 0, pending: 0, remaining: 0, is_default: true }),
  ent({ user_id: 3, user_name: 'Wei Ling', type: 'Annual', days: 16, used: 0, pending: 0, remaining: 16 }),
  ent({ user_id: 3, user_name: 'Wei Ling', type: 'Medical', days: 14, used: 0, pending: 0, remaining: 14, is_default: true }),
  ent({ user_id: 3, user_name: 'Wei Ling', type: 'Replacement', days: 0, used: 0, pending: 0, remaining: 0, is_default: true }),
]

afterEach(() => vi.restoreAllMocks())

describe('entitlementError', () => {
  it('accepts 0 and multiples of 0.5 up to 365 only (spec 8.9)', () => {
    for (const ok of ['0', '0.5', '14', '364.5', '365']) expect(entitlementError(ok)).toBeNull()
    for (const bad of ['', ' ', '-0.5', '365.5', '0.3', '1.25', 'abc']) expect(entitlementError(bad)).not.toBeNull()
  })
})

describe('EntitlementsDialog', () => {
  it('shows a skeleton, then one row per user with the capped types and usage (spec 8.6, 8.10)', async () => {
    const get = vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    renderWithProviders(<EntitlementsDialog enabled onClose={() => {}} />)
    expect(screen.getAllByTestId('entitlements-skeleton').length).toBeGreaterThan(0)

    const siti = (await screen.findByRole('rowheader', { name: 'Siti Noor' })).closest('tr')!
    expect(get).toHaveBeenCalledWith(YEAR)
    expect(screen.getByRole('rowheader', { name: 'Wei Ling' })).toBeTruthy()
    const headers = screen.getAllByRole('columnheader').map((h) => h.textContent)
    expect(headers).toEqual(['Employee', 'Annual', 'Medical', 'Replacement'])
    expect(within(siti).getByText('Used 3 · Pending 1.5 · Remaining 9.5')).toBeTruthy()
    // Medical and Replacement are defaults for Siti; Annual is stored.
    expect(within(siti).getAllByText('Default')).toHaveLength(2)
    expect(screen.queryByText('Unpaid')).toBeNull()
  })

  it('loads the chosen year', async () => {
    const get = vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    const user = userEvent.setup()
    renderWithProviders(<EntitlementsDialog enabled onClose={() => {}} />)
    await screen.findByRole('rowheader', { name: 'Siti Noor' })
    await user.selectOptions(screen.getByLabelText('Year'), String(YEAR + 1))
    await waitFor(() => expect(get).toHaveBeenCalledWith(YEAR + 1))
  })

  it('shows an error with a retry action', async () => {
    const get = vi.spyOn(entitlementsApi, 'get').mockRejectedValue(new ApiError(500, 'Server error'))
    const user = userEvent.setup()
    renderWithProviders(<EntitlementsDialog enabled onClose={() => {}} />)
    expect(await screen.findByText('Could not load entitlements')).toBeTruthy()
    get.mockResolvedValue(ROWS)
    await user.click(screen.getByRole('button', { name: 'Try again' }))
    expect(await screen.findByRole('rowheader', { name: 'Siti Noor' })).toBeTruthy()
  })

  it('does not load entitlements when disabled (Staff, spec 8.8)', () => {
    const get = vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    renderWithProviders(<EntitlementsDialog enabled={false} onClose={() => {}} />)
    expect(get).not.toHaveBeenCalled()
  })

  it('saves one cell and toasts the result (spec 8.5)', async () => {
    vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    const put = vi.spyOn(entitlementsApi, 'put').mockResolvedValue(ent({ days: 18.5, remaining: 14 }))
    const user = userEvent.setup()
    renderWithProviders(<EntitlementsDialog enabled onClose={() => {}} />)
    await user.click(await screen.findByRole('button', { name: 'Edit Annual entitlement for Siti Noor' }))
    const input = screen.getByLabelText('Annual entitlement for Siti Noor') as HTMLInputElement
    expect(input.step).toBe('0.5')
    expect(input.min).toBe('0')
    expect(input.max).toBe('365')
    await user.clear(input)
    await user.type(input, '18.5')
    await user.click(screen.getByRole('button', { name: 'Save' }))
    expect(put).toHaveBeenCalledWith({ user_id: 2, year: YEAR, type: 'Annual', days: 18.5 })
    expect(await screen.findByText('Annual entitlement for Siti Noor set to 18.5 days')).toBeTruthy()
    await waitFor(() => expect(screen.queryByLabelText('Annual entitlement for Siti Noor')).toBeNull())
  })

  it('blocks values that are not a multiple of 0.5 before calling the API', async () => {
    vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    const put = vi.spyOn(entitlementsApi, 'put')
    const user = userEvent.setup()
    renderWithProviders(<EntitlementsDialog enabled onClose={() => {}} />)
    await user.click(await screen.findByRole('button', { name: 'Edit Annual entitlement for Siti Noor' }))
    const input = screen.getByLabelText('Annual entitlement for Siti Noor')
    await user.clear(input)
    await user.type(input, '2.3{Enter}')
    expect(screen.getByRole('alert').textContent).toMatch(/multiple of 0\.5/)
    expect(put).not.toHaveBeenCalled()
  })

  it('shows the server 422 on the cell without a toast (spec 8.7)', async () => {
    vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    const msg = 'Cannot be below the 4.5 days already used or pending.'
    vi.spyOn(entitlementsApi, 'put').mockRejectedValue(new ApiError(422, msg, { days: [msg] }))
    const user = userEvent.setup()
    renderWithProviders(<EntitlementsDialog enabled onClose={() => {}} />)
    await user.click(await screen.findByRole('button', { name: 'Edit Annual entitlement for Siti Noor' }))
    const input = screen.getByLabelText('Annual entitlement for Siti Noor')
    await user.clear(input)
    await user.type(input, '2{Enter}')
    const alert = await screen.findByRole('alert')
    expect(alert.textContent).toBe(msg)
    expect(input.getAttribute('aria-describedby')).toBe(alert.id)
    // Shown once, inline; the toast region stays empty.
    expect(screen.getAllByText(msg)).toHaveLength(1)
  })

  it('Escape in the input cancels the edit and keeps the dialog open', async () => {
    vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    const onClose = vi.fn()
    const user = userEvent.setup()
    renderWithProviders(<EntitlementsDialog enabled onClose={onClose} />)
    await user.click(await screen.findByRole('button', { name: 'Edit Medical entitlement for Wei Ling' }))
    await user.keyboard('{Escape}')
    expect(screen.queryByLabelText('Medical entitlement for Wei Ling')).toBeNull()
    expect(onClose).not.toHaveBeenCalled()
  })
})

// Through the real client: the request that leaves the browser, and the refetch after saving.
describe('EntitlementsDialog over HTTP', () => {
  const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })

  afterEach(() => vi.unstubAllGlobals())

  it('PUTs the chosen user, year, type and days, then reloads the table (spec 8.5, 14.17)', async () => {
    document.cookie = 'XSRF-TOKEN=token'
    let rows = ROWS
    const fetchMock = vi.fn(async (url: string, init: RequestInit = {}) => {
      if (url.startsWith('/api/v1/leave-entitlements') && (init.method ?? 'GET') === 'GET') return json({ data: rows })
      if (url === '/api/v1/leave-entitlements' && init.method === 'PUT') {
        const saved = ent({ user_id: 3, user_name: 'Wei Ling', type: 'Replacement', days: 2.5, used: 0, pending: 0, remaining: 2.5 })
        // The server now stores the new value, so the next GET returns it.
        rows = ROWS.map((r) => (r.user_id === 3 && r.type === 'Replacement' ? saved : r))
        return json({ data: saved })
      }
      return json({ message: 'Not found' }, 404)
    })
    vi.stubGlobal('fetch', fetchMock)
    const gets = () => fetchMock.mock.calls.filter(([, init]) => (init?.method ?? 'GET') === 'GET').length

    const user = userEvent.setup()
    renderWithProviders(<EntitlementsDialog enabled onClose={() => {}} />)
    await user.click(await screen.findByRole('button', { name: 'Edit Replacement entitlement for Wei Ling' }))
    expect(gets()).toBe(1)
    const input = screen.getByLabelText('Replacement entitlement for Wei Ling')
    await user.clear(input)
    await user.type(input, '2.5{Enter}')

    // `init` is optional in the mock's signature, so name the PUT call's shape (as api/leaves.test.ts does).
    const [url, init] = fetchMock.mock.calls.find(([, options]) => options?.method === 'PUT') as [string, RequestInit]
    expect(url).toBe('/api/v1/leave-entitlements')
    expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('token')
    expect(JSON.parse(String(init.body))).toEqual({ user_id: 3, year: YEAR, type: 'Replacement', days: 2.5 })

    // The save invalidates the entitlements query, so the table refetches and shows the stored value.
    await waitFor(() => expect(gets()).toBe(2))
    const wei = screen.getByRole('rowheader', { name: 'Wei Ling' }).closest('tr')!
    const replacement = within(wei).getAllByRole('cell')[2]
    expect(await within(replacement).findByText('2.5 days')).toBeTruthy()
    expect(within(replacement).queryByText('Default')).toBeNull()
    // Siti's cells are untouched.
    const siti = screen.getByRole('rowheader', { name: 'Siti Noor' }).closest('tr')!
    expect(within(within(siti).getAllByRole('cell')[2]).getByText('0 days')).toBeTruthy()
  })
})

describe('Entitlements entry point', () => {
  function stubList() {
    vi.spyOn(leavesApi, 'list').mockResolvedValue({ data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } } as never)
    vi.spyOn(leavesApi, 'balances').mockResolvedValue({ data: [], year: YEAR })
    vi.spyOn(usersApi, 'options').mockResolvedValue([])
  }
  const actions = { onDetails: () => {}, onEdit: () => {}, onCancel: () => {} }

  it('Managers open the dialog from the All Leave header (spec 14.16)', async () => {
    stubList()
    vi.spyOn(entitlementsApi, 'get').mockResolvedValue(ROWS)
    const user = userEvent.setup()
    renderWithProviders(<LeaveListTab isManager actions={actions} />)
    await user.click(screen.getByRole('button', { name: 'Entitlements' }))
    expect(screen.getByRole('dialog', { name: 'Leave entitlements' })).toBeTruthy()
    expect(await screen.findByRole('rowheader', { name: 'Siti Noor' })).toBeTruthy()
  })

  it('Staff never see the button or load entitlements', () => {
    stubList()
    const get = vi.spyOn(entitlementsApi, 'get')
    renderWithProviders(<LeaveListTab isManager={false} actions={actions} />, { role: 'Staff' })
    expect(screen.queryByRole('button', { name: 'Entitlements' })).toBeNull()
    expect(get).not.toHaveBeenCalled()
  })

  it('Staff on the Leave page get no Entitlements button and send no entitlements request (spec 8.8)', async () => {
    stubList()
    vi.spyOn(leavesApi, 'roster').mockResolvedValue([])
    vi.spyOn(calendarApi, 'get').mockResolvedValue([])
    vi.spyOn(summaryApi, 'get').mockResolvedValue({ date: '2030-03-04', roster: [], upcoming: [], balances: { year: YEAR, items: [] } })
    const get = vi.spyOn(entitlementsApi, 'get')
    const put = vi.spyOn(entitlementsApi, 'put')
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=daily'], role: 'Staff' })
    await user.click(screen.getByRole('tab', { name: 'My Leave' }))
    expect(await screen.findByText('My leave applications')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Entitlements' })).toBeNull()
    expect(screen.queryByRole('dialog', { name: 'Leave entitlements' })).toBeNull()
    expect(get).not.toHaveBeenCalled()
    expect(put).not.toHaveBeenCalled()
  })
})

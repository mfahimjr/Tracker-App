// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../test/renderWithProviders'
import type { FinanceOverview, Invoice, Transaction } from '../api/finance'
import { computeTotals } from '../api/finance'
import { ringgitToSen } from '../features/billing/money'
import BillingPage from './BillingPage'

const state = vi.hoisted(() => ({
  invoices: [] as unknown[],
  transactions: [] as unknown[],
  saveTx: vi.fn(),
}))

const overview: FinanceOverview = {
  from: '2026-01-01', to: '2026-12-10', invoiced_sen: 1_000_000, collected_sen: 400_000, outstanding_sen: 600_000, outstanding_count: 3,
  overdue_sen: 250_000, overdue_count: 1, income_sen: 450_000, expense_sen: 120_000, net_cash_flow_sen: 330_000,
  revenue_by_project: [{ project_id: 1, name: 'Alpha portal', total_sen: 1_000_000 }],
  expense_by_category: [{ category: 'Hosting', total_sen: 120_000 }],
  monthly: [{ month: '2026-12', income_sen: 450_000, expense_sen: 120_000 }],
}

vi.mock('../hooks/useFinance', () => ({
  useFinanceOverview: () => ({ data: overview, isError: false }),
  useInvoices: () => ({ data: { data: state.invoices, meta: { current_page: 1, last_page: 1, total: 1, per_page: 20 } }, isPending: false, isError: false }),
  useTransactions: () => ({ data: { data: state.transactions, meta: { current_page: 1, last_page: 1, total: 1, per_page: 20 } }, isPending: false, isError: false }),
  useSaveTransaction: () => ({ mutate: state.saveTx, mutateAsync: state.saveTx }),
  useDeleteTransaction: () => ({ mutate: vi.fn() }),
  useSaveInvoice: () => ({ mutateAsync: vi.fn(), isPending: false }),
}))
vi.mock('../hooks/useProjects', () => ({ useProjects: () => ({ data: { projects: [] } }), errorMessage: () => 'error' }))
vi.mock('../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [] }) }))
vi.mock('../api/financeExtras', async (orig) => ({
  ...(await orig<typeof import('../api/financeExtras')>()),
  subscriptionsApi: {
    list: async () => [
      {
        id: 1, name: 'AI usage', vendor: 'Lantern', currency: 'USD', amount_minor: 10000, exchange_rate: 4.45, rate_date: '2026-12-10', rate_source: 'Demo',
        myr_amount_sen: 44500, monthly_myr_sen: 44500, cycle: 'Monthly', next_billing_date: '2026-12-12', status: 'Active', owner: null,
        department: 'Engineering', project: null, payment_method: 'Card', reminder_days: 7, cancelled_on: null, notes: null,
      },
    ],
    summary: async () => ({ active_count: 1, monthly_myr_sen: 44500, yearly_myr_sen: 534000, upcoming: [], by_vendor: [], by_department: [], renewal_spend_myr_sen: 0 }),
  },
  ratesApi: {
    list: async () => ({ mode: 'demo', last_sync: null, rates: [{ currency: 'USD', rate: 4.45, effective_date: '2026-12-10', source: 'Demo' }] }),
    inflation: async () => ({ source: 'Demo', dataset: 'cpi', date: '2026-10-01', index: 134.2, inflation_pct: 1.6, fetched_at: '', note: '' }),
  },
  costingApi: { list: async () => [] },
}))

const tab = (name: string) => screen.getByRole('tab', { name })

function invoice(overrides: Partial<Invoice> = {}): Invoice {
  return {
    id: 5, number: 'INV-00005', contact_id: null, client_name: 'Aurora Logistics', client_email: null, project: null,
    issue_date: '2026-11-01', due_date: '2026-12-01', status: 'Sent', display_status: 'Overdue', overdue: true,
    subtotal_sen: 250_000, discount_sen: 0, tax_sen: 0, total_sen: 250_000, paid_sen: 0, balance_sen: 250_000,
    terms: null, notes: null, sent_at: null, ...overrides,
  }
}

function transaction(overrides: Partial<Transaction> = {}): Transaction {
  return {
    id: 9, date: '2026-12-05', type: 'Income', category: 'Client payment', description: 'Payment for INV-00004', counterparty: 'Meridian',
    reference: null, project: null, invoice: { id: 4, number: 'INV-00004' }, amount_sen: 100_000, currency: 'MYR', payment_method: 'FPX',
    status: 'Completed', reconciled: false, notes: null, from_invoice_payment: true, ...overrides,
  }
}

describe('BillingPage', () => {
  beforeEach(() => {
    state.invoices = [invoice()]
    state.transactions = [transaction(), transaction({ id: 10, type: 'Expense', category: 'Hosting', description: 'Cloud bill', invoice: null, from_invoice_payment: false })]
    state.saveTx.mockReset()
  })

  it('orders the tabs and opens on the Overview', () => {
    renderWithProviders(<BillingPage />)
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).toEqual(['Overview', 'Invoices', 'Transactions', 'Subscriptions', 'Costing'])
    expect(tab('Overview').getAttribute('aria-selected')).toBe('true')
  })

  it('shows invoiced and cash figures separately on the overview', () => {
    renderWithProviders(<BillingPage />)
    expect(screen.getByText('Invoiced')).toBeTruthy()
    expect(screen.getByText('Collected')).toBeTruthy()
    expect(screen.getByText('Overdue (1)')).toBeTruthy()
    expect(screen.getByText('RM 3,300.00')).toBeTruthy()
    expect(screen.getAllByText('Alpha portal').length).toBeGreaterThan(0)
  })

  it('lists invoices with a text status and a link to the detail page', () => {
    renderWithProviders(<BillingPage />, { initialEntries: ['/billing?tab=invoices'] })
    const link = screen.getByRole('link', { name: 'INV-00005' })
    expect(link.getAttribute('href')).toBe('/billing/invoices/5')
    expect(within(screen.getAllByRole('row')[1]).getByText('Overdue')).toBeTruthy()
  })

  it('keeps invoice payments read-only in the ledger and toggles reconciliation', async () => {
    renderWithProviders(<BillingPage />, { initialEntries: ['/billing?tab=transactions'] })
    const rows = screen.getAllByRole('row').slice(1)
    expect(within(rows[0]).getByText('Edit on invoice')).toBeTruthy()
    expect(within(rows[1]).getByRole('button', { name: 'Edit' })).toBeTruthy()
    await userEvent.click(screen.getByRole('checkbox', { name: 'Reconciled: Cloud bill' }))
    expect(state.saveTx).toHaveBeenCalledWith({ id: 10, input: { reconciled: true } })
    expect(screen.getByRole('link', { name: 'Export CSV' }).getAttribute('href')).toContain('/api/v1/transactions/export')
  })

  it('shows subscriptions in their currency with the MYR value and labels demo rates', async () => {
    renderWithProviders(<BillingPage />, { initialEntries: ['/billing?tab=subscriptions'] })
    expect(screen.getByRole('button', { name: 'Add subscription' })).toBeTruthy()
    expect(await screen.findByText('USD 100.00')).toBeTruthy()
    expect(screen.getByText('at 4.45 (Demo)')).toBeTruthy()
    expect(await screen.findByText('Demo rates')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Record renewal' })).toBeTruthy()
  })

  it('previews costing as you type and labels the inflation reference', async () => {
    renderWithProviders(<BillingPage />, { initialEntries: ['/billing?tab=costing'] })
    await userEvent.clear(screen.getByLabelText('Line 1 quantity'))
    await userEvent.type(screen.getByLabelText('Line 1 quantity'), '10')
    await userEvent.type(screen.getByLabelText('Line 1 unit cost'), '1000')
    // RM 10,000 direct, 10% contingency, 30% margin: break-even RM 11,000, price RM 15,714.29.
    expect(screen.getByText('RM 11,000.00')).toBeTruthy()
    expect(screen.getByText('RM 15,714.29')).toBeTruthy()
    expect(await screen.findByText('Demo figure')).toBeTruthy()
  })

  it('falls back to the Overview for ?tab=bogus', () => {
    renderWithProviders(<BillingPage />, { initialEntries: ['/billing?tab=bogus'] })
    expect(tab('Overview').getAttribute('aria-selected')).toBe('true')
  })
})

describe('invoice money helpers', () => {
  it('parses ringgit to sen without float drift', () => {
    expect(ringgitToSen('1,234.56')).toBe(123456)
    expect(ringgitToSen('0.1')).toBe(10)
    expect(ringgitToSen('19.999')).toBe(1999)
    expect(ringgitToSen('abc')).toBe(0)
  })

  it('previews the same totals as the server', () => {
    const t = computeTotals(
      [
        { quantity: 2, unit_price_sen: 150000, tax_rate: 8 },
        { quantity: 1.5, unit_price_sen: 33333, tax_rate: 0 },
      ],
      10000,
    )
    expect(t.lines.map((l) => l.line_total_sen)).toEqual([300000, 50000])
    expect(t.total_sen).toBe(364000)
  })
})

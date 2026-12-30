import { api, queryString } from './client'
import type { PaymentLink } from './financeExtras'
import type { InvoiceStatus, PaymentMethod, TransactionStatus, TransactionType } from '../lib/constants'

// Money is always whole sen (master prompt section 22).

export interface InvoiceItem {
  id?: number
  description: string
  quantity: number
  unit_price_sen: number
  tax_rate: number
  line_total_sen?: number
  tax_sen?: number
}

export interface InvoicePayment {
  id: number
  amount_sen: number
  paid_on: string
  method: PaymentMethod
  reference: string | null
  notes: string | null
  transaction_id: number | null
}

export interface Invoice {
  id: number
  number: string
  contact_id: number | null
  client_name: string
  client_email: string | null
  project: { id: number; name: string } | null
  issue_date: string
  due_date: string
  status: InvoiceStatus
  // Adds the derived Overdue.
  display_status: InvoiceStatus | 'Overdue'
  overdue: boolean
  subtotal_sen: number
  discount_sen: number
  tax_sen: number
  total_sen: number
  paid_sen: number
  balance_sen: number
  terms: string | null
  notes: string | null
  sent_at: string | null
  items?: InvoiceItem[]
  payments?: InvoicePayment[]
  payment_links?: PaymentLink[]
  // Directories files linked to the invoice (tracker-2-phase4-directories 11.4).
  attachments_count?: number
}

export interface InvoiceInput {
  client_name: string
  client_email?: string | null
  contact_id?: number | null
  project_id?: number | null
  issue_date: string
  due_date: string
  discount_sen?: number
  terms?: string | null
  notes?: string | null
  items: InvoiceItem[]
}

export interface PaymentInput {
  amount_sen: number
  paid_on: string
  method: PaymentMethod
  reference?: string | null
  notes?: string | null
}

export interface Transaction {
  id: number
  date: string
  type: TransactionType
  category: string
  description: string
  counterparty: string | null
  reference: string | null
  project: { id: number; name: string } | null
  invoice: { id: number; number: string } | null
  amount_sen: number
  currency: string
  payment_method: PaymentMethod | null
  status: TransactionStatus
  reconciled: boolean
  notes: string | null
  from_invoice_payment: boolean
}

export interface TransactionInput {
  date: string
  type: TransactionType
  category: string
  description: string
  counterparty?: string | null
  reference?: string | null
  project_id?: number | null
  amount_sen: number
  payment_method?: PaymentMethod | null
  status: TransactionStatus
  reconciled?: boolean
  notes?: string | null
}

export interface FinanceOverview {
  from: string
  to: string
  invoiced_sen: number
  collected_sen: number
  outstanding_sen: number
  outstanding_count: number
  overdue_sen: number
  overdue_count: number
  income_sen: number
  expense_sen: number
  net_cash_flow_sen: number
  revenue_by_project: { project_id: number | null; name: string; total_sen: number }[]
  expense_by_category: { category: string; total_sen: number }[]
  monthly: { month: string; income_sen: number; expense_sen: number }[]
}

interface Page<T> {
  data: T[]
  meta: { current_page: number; last_page: number; total: number; per_page: number }
}

export interface InvoiceParams {
  search?: string
  status?: InvoiceStatus | 'Overdue' | ''
  project_id?: number
  page?: number
  per_page?: number
}

export interface TransactionParams {
  type?: TransactionType | ''
  status?: TransactionStatus | ''
  category?: string
  search?: string
  from?: string
  to?: string
  page?: number
  per_page?: number
}

export const invoicesApi = {
  list: (params: InvoiceParams = {}) => api.get<Page<Invoice>>(`/v1/invoices${queryString(params)}`),
  get: async (id: number) => (await api.get<{ data: Invoice }>(`/v1/invoices/${id}`)).data,
  create: async (input: InvoiceInput) => (await api.post<{ data: Invoice }>('/v1/invoices', input)).data,
  update: async (id: number, input: Partial<InvoiceInput>) => (await api.patch<{ data: Invoice }>(`/v1/invoices/${id}`, input)).data,
  remove: (id: number) => api.delete(`/v1/invoices/${id}`),
  send: async (id: number) => (await api.post<{ data: Invoice }>(`/v1/invoices/${id}/send`)).data,
  cancel: async (id: number) => (await api.post<{ data: Invoice }>(`/v1/invoices/${id}/cancel`)).data,
  recordPayment: async (id: number, input: PaymentInput) => (await api.post<{ data: Invoice }>(`/v1/invoices/${id}/payments`, input)).data,
  removePayment: async (id: number, paymentId: number) => (await api.delete<{ data: Invoice }>(`/v1/invoices/${id}/payments/${paymentId}`)).data,
}

export const transactionsApi = {
  list: (params: TransactionParams = {}) => api.get<Page<Transaction>>(`/v1/transactions${queryString(params)}`),
  create: async (input: TransactionInput) => (await api.post<{ data: Transaction }>('/v1/transactions', input)).data,
  update: async (id: number, input: Partial<TransactionInput>) => (await api.patch<{ data: Transaction }>(`/v1/transactions/${id}`, input)).data,
  remove: (id: number) => api.delete(`/v1/transactions/${id}`),
  exportUrl: (params: TransactionParams = {}) => `/api/v1/transactions/export${queryString({ ...params, page: undefined, per_page: undefined })}`,
}

export const financeApi = {
  overview: async (from?: string, to?: string) =>
    (await api.get<{ data: FinanceOverview }>(`/v1/finance/overview${queryString({ from, to })}`)).data,
}

// Invoice arithmetic mirrored from App\Support\InvoiceTotals so the form previews the server's totals.
export function computeTotals(items: Pick<InvoiceItem, 'quantity' | 'unit_price_sen' | 'tax_rate'>[], discountSen = 0) {
  let subtotal = 0
  let tax = 0
  const lines = items.map((i) => {
    const hundredths = Math.round((Number(i.quantity) || 0) * 100)
    const lineTotal = Math.floor((hundredths * (i.unit_price_sen || 0) + 50) / 100)
    const rate = Math.round((Number(i.tax_rate) || 0) * 100)
    const lineTax = Math.floor((lineTotal * rate + 5000) / 10000)
    subtotal += lineTotal
    tax += lineTax
    return { line_total_sen: lineTotal, tax_sen: lineTax }
  })
  const discount = Math.min(Math.max(0, discountSen), subtotal)
  return { lines, subtotal_sen: subtotal, discount_sen: discount, tax_sen: tax, total_sen: subtotal - discount + tax }
}

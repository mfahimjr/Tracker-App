import { api } from './client'
import type { Invoice } from './finance'
import type { CostingSection, Currency, PaymentMethod } from '../lib/constants'

// Phase 3, second slice: payment links, subscriptions, exchange rates, DOSM reference and costing.

export interface PaymentLink {
  id: number
  provider: 'billplz'
  mode: 'simulator' | 'sandbox' | 'live'
  bill_id: string
  url: string
  amount_sen: number
  status: 'pending' | 'paid' | 'expired'
  paid_at: string | null
}

export interface Subscription {
  id: number
  name: string
  vendor: string | null
  currency: Currency
  amount_minor: number
  exchange_rate: number
  rate_date: string | null
  rate_source: string | null
  myr_amount_sen: number
  monthly_myr_sen: number
  cycle: 'Monthly' | 'Quarterly' | 'Yearly'
  next_billing_date: string
  status: 'Active' | 'Paused' | 'Cancelled'
  owner: { id: number; name: string } | null
  department: string | null
  project: { id: number; name: string } | null
  payment_method: PaymentMethod | null
  reminder_days: number
  cancelled_on: string | null
  notes: string | null
}

export interface SubscriptionInput {
  name: string
  vendor?: string | null
  currency: Currency
  amount_minor: number
  cycle: Subscription['cycle']
  next_billing_date: string
  status?: 'Active' | 'Paused'
  owner_id?: number | null
  department?: string | null
  project_id?: number | null
  payment_method?: PaymentMethod | null
  reminder_days?: number
  notes?: string | null
}

export interface SubscriptionSummary {
  active_count: number
  monthly_myr_sen: number
  yearly_myr_sen: number
  upcoming: { id: number; name: string; next_billing_date: string; myr_amount_sen: number }[]
  by_vendor: { label: string; monthly_myr_sen: number }[]
  by_department: { label: string; monthly_myr_sen: number }[]
  renewal_spend_myr_sen: number
}

export interface RatesInfo {
  mode: 'demo' | 'live'
  last_sync: string | null
  rates: { currency: Currency; rate: number | null; effective_date: string | null; source: 'BNM' | 'Demo' | null }[]
}

export interface InflationReference {
  source: 'OpenDOSM' | 'Demo'
  dataset: string
  date: string
  index: number
  inflation_pct: number
  fetched_at: string
  note: string
}

export interface CostingLine {
  section: CostingSection
  description?: string
  quantity: number
  unit_cost_sen: number
}

export interface CostingResult {
  by_section: Record<CostingSection, number>
  direct_cost_sen: number
  contingency_sen: number
  total_cost_sen: number
  break_even_sen: number
  recommended_price_sen: number
  gross_profit_sen: number | null
  margin_pct: number | null
}

export interface CostingInput {
  name: string
  project_id?: number | null
  lines: CostingLine[]
  contingency_pct: number
  target_margin_pct: number
  quoted_price_sen?: number | null
  notes?: string | null
}

export interface CostingScenario extends Omit<CostingInput, 'project_id'> {
  id: number
  project: { id: number; name: string } | null
  result: CostingResult
  updated_at: string
}

type SimulatorBill = { bill_id: string; invoice_number: string; client_name: string; amount_sen: number; status: PaymentLink['status'] }

export const paymentLinksApi = {
  create: async (invoiceId: number) => (await api.post<{ data: Invoice }>(`/v1/invoices/${invoiceId}/payment-link`)).data,
  refresh: async (linkId: number) => (await api.post<{ data: Invoice }>(`/v1/payment-links/${linkId}/refresh`)).data,
  simulator: async (bill: string) => (await api.get<{ data: SimulatorBill }>(`/payment-simulator/${encodeURIComponent(bill)}`)).data,
  simulatePay: async (bill: string) =>
    (await api.post<{ data: { outcome: string; status: PaymentLink['status'] } }>(`/payment-simulator/${encodeURIComponent(bill)}/pay`)).data,
}

export const subscriptionsApi = {
  list: async () => (await api.get<{ data: Subscription[] }>('/v1/subscriptions')).data,
  summary: async () => (await api.get<{ data: SubscriptionSummary }>('/v1/subscriptions/summary')).data,
  create: async (input: SubscriptionInput) => (await api.post<{ data: Subscription }>('/v1/subscriptions', input)).data,
  update: async (id: number, input: Partial<SubscriptionInput>) => (await api.patch<{ data: Subscription }>(`/v1/subscriptions/${id}`, input)).data,
  remove: (id: number) => api.delete(`/v1/subscriptions/${id}`),
  renew: async (id: number) => (await api.post<{ data: Subscription }>(`/v1/subscriptions/${id}/renew`)).data,
  cancel: async (id: number) => (await api.post<{ data: Subscription }>(`/v1/subscriptions/${id}/cancel`)).data,
}

export const ratesApi = {
  list: async () => (await api.get<{ data: RatesInfo }>('/v1/exchange-rates')).data,
  sync: async () => (await api.post<{ data: { source: string; stored: number; error: string | null } }>('/v1/exchange-rates/sync')).data,
  inflation: async () => (await api.get<{ data: InflationReference }>('/v1/reference/inflation')).data,
}

export const costingApi = {
  list: async (projectId?: number) =>
    (await api.get<{ data: CostingScenario[] }>(`/v1/costing-scenarios${projectId ? `?project_id=${projectId}` : ''}`)).data,
  create: async (input: CostingInput) => (await api.post<{ data: CostingScenario }>('/v1/costing-scenarios', input)).data,
  update: async (id: number, input: CostingInput) => (await api.put<{ data: CostingScenario }>(`/v1/costing-scenarios/${id}`, input)).data,
  remove: (id: number) => api.delete(`/v1/costing-scenarios/${id}`),
}

// Mirrors App\Support\Costing, for an instant preview while typing; saved figures come from the server.
export function computeCosting(lines: CostingLine[], contingencyPct: number, targetMarginPct: number, quotedPriceSen: number | null): CostingResult {
  const bySection: Record<CostingSection, number> = { labour: 0, services: 0, software: 0, equipment: 0, travel: 0, training: 0, misc: 0 }
  for (const l of lines) {
    const hundredths = Math.round((Number(l.quantity) || 0) * 100)
    bySection[l.section] += Math.floor((hundredths * (l.unit_cost_sen || 0) + 50) / 100)
  }
  const direct = Object.values(bySection).reduce((a, b) => a + b, 0)
  const contingency = Math.floor((direct * Math.round((contingencyPct || 0) * 100) + 5000) / 10000)
  const total = direct + contingency
  const margin = Math.min(Math.max(targetMarginPct || 0, 0), 95)
  const recommended = Math.ceil(total / (1 - margin / 100))
  const profit = quotedPriceSen === null ? null : quotedPriceSen - total
  const marginPct = quotedPriceSen && profit !== null ? Math.round((profit / quotedPriceSen) * 1000) / 10 : null
  return {
    by_section: bySection,
    direct_cost_sen: direct,
    contingency_sen: contingency,
    total_cost_sen: total,
    break_even_sen: total,
    recommended_price_sen: recommended,
    gross_profit_sen: profit,
    margin_pct: marginPct,
  }
}

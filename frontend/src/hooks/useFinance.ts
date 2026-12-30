import { keepPreviousData, useQuery } from '@tanstack/react-query'
import {
  financeApi,
  invoicesApi,
  transactionsApi,
  type InvoiceInput,
  type InvoiceParams,
  type PaymentInput,
  type TransactionInput,
  type TransactionParams,
} from '../api/finance'
import { useApiMutation } from './useApiMutation'

// Every finance write refreshes invoices, transactions, the overview and the calendar.
const FINANCE = ['invoices', 'transactions', 'finance-overview', 'calendar']

export const useInvoices = (params: InvoiceParams) =>
  useQuery({ queryKey: ['invoices', params], queryFn: () => invoicesApi.list(params), placeholderData: keepPreviousData })

export const useInvoice = (id: number) => useQuery({ queryKey: ['invoices', 'one', id], queryFn: () => invoicesApi.get(id), retry: false })

export const useTransactions = (params: TransactionParams) =>
  useQuery({ queryKey: ['transactions', params], queryFn: () => transactionsApi.list(params), placeholderData: keepPreviousData })

export const useFinanceOverview = (from?: string, to?: string, enabled = true) =>
  useQuery({ queryKey: ['finance-overview', from, to], queryFn: () => financeApi.overview(from, to), enabled })

export const useSaveInvoice = () =>
  useApiMutation(
    ({ id, input }: { id?: number; input: InvoiceInput }) => (id ? invoicesApi.update(id, input) : invoicesApi.create(input)),
    { invalidate: FINANCE, form: true, success: (inv, v) => (v.id ? `${inv.number} saved` : `${inv.number} created as a draft`) },
  )

export const useInvoiceAction = () =>
  useApiMutation(
    ({ id, action }: { id: number; action: 'send' | 'cancel' }) => invoicesApi[action](id),
    { invalidate: FINANCE, success: (inv, v) => (v.action === 'send' ? `${inv.number} sent` : `${inv.number} cancelled`) },
  )

export const useDeleteInvoice = () => useApiMutation((id: number) => invoicesApi.remove(id), { invalidate: FINANCE, success: 'Draft deleted' })

export const useRecordPayment = () =>
  useApiMutation(({ id, input }: { id: number; input: PaymentInput }) => invoicesApi.recordPayment(id, input), {
    invalidate: FINANCE,
    form: true,
    success: (inv) => (inv.status === 'Paid' ? `${inv.number} is fully paid` : 'Payment recorded'),
  })

export const useRemovePayment = () =>
  useApiMutation(({ id, paymentId }: { id: number; paymentId: number }) => invoicesApi.removePayment(id, paymentId), {
    invalidate: FINANCE,
    success: 'Payment removed',
  })

export const useSaveTransaction = () =>
  useApiMutation(
    ({ id, input }: { id?: number; input: Partial<TransactionInput> }) =>
      id ? transactionsApi.update(id, input) : transactionsApi.create(input as TransactionInput),
    { invalidate: FINANCE, form: true, success: (_t, v) => (v.id ? 'Transaction saved' : 'Transaction added') },
  )

export const useDeleteTransaction = () =>
  useApiMutation((id: number) => transactionsApi.remove(id), { invalidate: FINANCE, success: 'Transaction deleted' })

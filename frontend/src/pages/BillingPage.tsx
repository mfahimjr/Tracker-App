import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Bar, BarChart, CartesianGrid, Legend as ChartLegend, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { FormDialog, type FieldDef, type FormValues } from '../components/FormDialog'
import { TabPanel, TabSwitcher, type TabDef } from '../components/TabSwitcher'
import { Button, Card, EmptyState, ErrorState, Skeleton, Stat, Tag, TableScroll, td, th } from '../components/ui'
import type { Transaction, TransactionParams } from '../api/finance'
import { transactionsApi } from '../api/finance'
import { InvoiceDialog } from '../features/billing/InvoiceDialog'
import { InvoiceStatusBadge } from '../features/billing/InvoiceStatusBadge'
import { ringgitToSen, senToRinggit } from '../features/billing/money'
import { useDebounced } from '../hooks/useDebounced'
import { useDeleteTransaction, useFinanceOverview, useInvoices, useSaveTransaction, useTransactions } from '../hooks/useFinance'
import { useProjects } from '../hooks/useProjects'
import { useTabParam } from '../hooks/useTabParam'
import {
  INVOICE_STATUSES,
  PAYMENT_METHODS,
  TRANSACTION_CATEGORIES,
  TRANSACTION_STATUSES,
  TRANSACTION_TYPES,
  type InvoiceStatus,
  type PaymentMethod,
  type TransactionStatus,
  type TransactionType,
} from '../lib/constants'
import { MONTHS, fmtDate, money, today } from '../lib/format'
import type { Subscription } from '../api/financeExtras'
import { CostingTab } from '../features/billing/CostingTab'
import { SubscriptionsTab } from '../features/billing/SubscriptionsTab'
import { useFeedback } from '../feedback/useFeedback'

const STATUS_COLOR: Record<string, string> = {
  Active: 'var(--s0)',
  Completed: 'var(--s0)',
  Income: 'var(--s0)',
  Failed: 'var(--s2)',
  Pending: 'var(--s1)',
  Paused: 'var(--s1)',
  Cancelled: 'var(--s3)',
  Expense: 'var(--s3)',
}

const TABS = [
  { key: 'overview', label: 'Overview' },
  { key: 'invoices', label: 'Invoices' },
  { key: 'transactions', label: 'Transactions' },
  { key: 'subscriptions', label: 'Subscriptions' },
  { key: 'costing', label: 'Costing' },
] as const satisfies readonly TabDef[]
const TAB_KEYS = TABS.map((t) => t.key)

export default function BillingPage() {
  const [tab, setTab] = useTabParam(TAB_KEYS, 'overview')
  const [invoiceDialog, setInvoiceDialog] = useState(false)
  const [txDialog, setTxDialog] = useState<{ item?: Transaction } | null>(null)
  const [subDialog, setSubDialog] = useState<{ item?: Subscription } | null>(null)
  const navigate = useNavigate()

  return (
    <>
      <TabSwitcher
        id="billing-tabs"
        label="Billing sections"
        tabs={TABS}
        selected={tab}
        onSelect={setTab}
        actions={
          tab === 'overview' || tab === 'invoices' ? (
            <Button variant="primary" onClick={() => setInvoiceDialog(true)}>New invoice</Button>
          ) : tab === 'transactions' ? (
            <Button variant="primary" onClick={() => setTxDialog({})}>Add transaction</Button>
          ) : tab === 'subscriptions' ? (
            <Button variant="primary" onClick={() => setSubDialog({})}>Add subscription</Button>
          ) : undefined
        }
      />

      <TabPanel tabsId="billing-tabs" tabKey={tab}>
        {tab === 'overview' && <OverviewTab />}
        {tab === 'invoices' && <InvoicesTab />}
        {tab === 'transactions' && <TransactionsTab onEdit={(t) => setTxDialog({ item: t })} />}
        {tab === 'subscriptions' && <SubscriptionsTab dialog={subDialog} setDialog={setSubDialog} />}
        {tab === 'costing' && <CostingTab />}
      </TabPanel>

      {invoiceDialog && <InvoiceDialog onClose={() => setInvoiceDialog(false)} onSaved={(inv) => navigate(`/billing/invoices/${inv.id}`)} />}
      {txDialog && <TransactionDialog item={txDialog.item} onClose={() => setTxDialog(null)} />}
    </>
  )
}

const monthLabel = (ym: string) => MONTHS[Number(ym.slice(5, 7)) - 1].slice(0, 3)

// Master prompt section 12. Invoiced revenue and cash received are separate figures.
function OverviewTab() {
  const year = today().slice(0, 4)
  const [from, setFrom] = useState(`${year}-01-01`)
  const [to, setTo] = useState(today())
  const overview = useFinanceOverview(from, to)
  const o = overview.data

  if (overview.isError) return <ErrorState onRetry={() => overview.refetch()} />

  const chart = (o?.monthly ?? []).map((m) => ({ month: monthLabel(m.month), Income: m.income_sen / 100, Expense: m.expense_sen / 100 }))
  const chartText = (o?.monthly ?? []).map((m) => `${monthLabel(m.month)}: income ${money(m.income_sen)}, expense ${money(m.expense_sen)}`).join('; ')

  return (
    <>
      <div className="mb-3 flex flex-wrap items-end gap-2 text-sm">
        <label className="text-mu">From <input type="date" value={from} onChange={(e) => e.target.value && setFrom(e.target.value)} className="ml-1 rounded-md border border-bd bg-card px-2 py-1" /></label>
        <label className="text-mu">To <input type="date" value={to} onChange={(e) => e.target.value && setTo(e.target.value)} className="ml-1 rounded-md border border-bd bg-card px-2 py-1" /></label>
      </div>
      {!o ? (
        <Skeleton className="h-40" />
      ) : (
        <>
          <div className="mb-4 grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3.5">
            <Stat label="Invoiced" value={money(o.invoiced_sen)} small />
            <Stat label="Collected" value={money(o.collected_sen)} small accent="var(--s0)" />
            <Stat label={`Outstanding (${o.outstanding_count})`} value={money(o.outstanding_sen)} small accent="var(--s1)" />
            <Stat label={`Overdue (${o.overdue_count})`} value={money(o.overdue_sen)} small accent="var(--s2)" />
            <Stat label="Expenses paid" value={money(o.expense_sen)} small accent="var(--s3)" />
            <Stat label="Net cash flow" value={money(o.net_cash_flow_sen)} small accent={o.net_cash_flow_sen < 0 ? 'var(--s2)' : 'var(--s0)'} />
          </div>
          <p className="mb-4 text-xs text-mu">
            Invoiced counts issued invoices by issue date. Collected, expenses and cash flow count completed transactions by date, so a payment is never counted twice.
            Outstanding and overdue are as of today.
          </p>
          <div className="grid gap-4 lg:grid-cols-2">
            <Card className="!mb-0">
              <h3 className="mb-2 text-sm font-semibold">Cash in and out, last six months</h3>
              <div role="img" aria-label={chartText} className="h-64">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={chart}>
                    <CartesianGrid strokeDasharray="3 3" stroke="var(--bd)" />
                    <XAxis dataKey="month" tick={{ fontSize: 12 }} />
                    <YAxis tick={{ fontSize: 12 }} />
                    <Tooltip formatter={(v) => `RM ${Number(v).toLocaleString('en-MY', { minimumFractionDigits: 2 })}`} />
                    <ChartLegend />
                    <Bar dataKey="Income" fill="#16a34a" radius={[4, 4, 0, 0]} />
                    <Bar dataKey="Expense" fill="#e11d48" radius={[4, 4, 0, 0]} />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            </Card>
            <Card className="!mb-0">
              <h3 className="mb-2 text-sm font-semibold">Revenue by project</h3>
              {o.revenue_by_project.length === 0 && <p className="text-mu">No invoices issued in this period.</p>}
              <Breakdown rows={o.revenue_by_project.map((r) => ({ label: r.name, sen: r.total_sen }))} color="var(--ac)" />
              <h3 className="mt-4 mb-2 text-sm font-semibold">Expenses by category</h3>
              {o.expense_by_category.length === 0 && <p className="text-mu">No expenses in this period.</p>}
              <Breakdown rows={o.expense_by_category.map((r) => ({ label: r.category, sen: r.total_sen }))} color="var(--s3)" />
            </Card>
          </div>
        </>
      )}
    </>
  )
}

function Breakdown({ rows, color }: { rows: { label: string; sen: number }[]; color: string }) {
  const max = Math.max(1, ...rows.map((r) => r.sen))
  return (
    <ul className="space-y-1.5">
      {rows.map((r) => (
        <li key={r.label} className="text-sm">
          <div className="flex justify-between gap-2"><span className="truncate">{r.label}</span><span className="font-medium">{money(r.sen)}</span></div>
          <div className="mt-0.5 h-1.5 rounded-full bg-s4/40"><div className="h-full rounded-full" style={{ width: `${(r.sen / max) * 100}%`, background: color }} /></div>
        </li>
      ))}
    </ul>
  )
}

function InvoicesTab() {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState<InvoiceStatus | 'Overdue' | ''>('')
  const [page, setPage] = useState(1)
  const debounced = useDebounced(search, 300)
  const list = useInvoices({ search: debounced, status, page, per_page: 20 })

  return (
    <Card>
      <div className="mb-3 flex flex-wrap gap-2">
        <input
          type="search"
          aria-label="Search invoices"
          placeholder="Search number or client"
          value={search}
          onChange={(e) => { setSearch(e.target.value); setPage(1) }}
          className="min-w-52 flex-1 rounded-lg border border-bd bg-card px-3 py-2 text-sm"
        />
        <select aria-label="Filter by status" value={status} onChange={(e) => { setStatus(e.target.value as InvoiceStatus | 'Overdue' | ''); setPage(1) }} className="rounded-lg border border-bd bg-card px-2.5 py-2 text-sm">
          <option value="">All statuses</option>
          {[...INVOICE_STATUSES, 'Overdue'].map((s) => <option key={s} value={s}>{s}</option>)}
        </select>
      </div>
      {list.isPending && <Skeleton className="h-40" />}
      {list.isError && <ErrorState onRetry={() => list.refetch()} />}
      {list.data?.data.length === 0 && <EmptyState title="No invoices" message="Create an invoice to bill a client." />}
      {list.data && list.data.data.length > 0 && (
        <TableScroll>
          <table className="w-full min-w-190 border-collapse">
            <thead>
              <tr>{['No.', 'Client', 'Project', 'Issued', 'Due', 'Total', 'Balance', 'Status'].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
            </thead>
            <tbody>
              {list.data.data.map((i) => (
                <tr key={i.id}>
                  <td className={td}><Link to={`/billing/invoices/${i.id}`} className="font-medium text-ac hover:underline">{i.number}</Link></td>
                  <td className={td}>{i.client_name}</td>
                  <td className={td}>{i.project?.name ?? <span className="text-mu">-</span>}</td>
                  <td className={td + ' whitespace-nowrap'}>{fmtDate(i.issue_date)}</td>
                  <td className={td + ' whitespace-nowrap'}>{fmtDate(i.due_date)}</td>
                  <td className={td}>{money(i.total_sen)}</td>
                  <td className={td}>{money(i.balance_sen)}</td>
                  <td className={td}><InvoiceStatusBadge status={i.display_status} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
      <Pager page={page} last={list.data?.meta.last_page ?? 1} onPage={setPage} />
    </Card>
  )
}

function Pager({ page, last, onPage }: { page: number; last: number; onPage: (p: number) => void }) {
  if (last <= 1) return null
  return (
    <div className="mt-3 flex items-center justify-end gap-2 text-sm">
      <Button disabled={page <= 1} onClick={() => onPage(page - 1)}>Previous</Button>
      <span className="text-mu">Page {page} of {last}</span>
      <Button disabled={page >= last} onClick={() => onPage(page + 1)}>Next</Button>
    </div>
  )
}

function TransactionsTab({ onEdit }: { onEdit: (t: Transaction) => void }) {
  const { confirm } = useFeedback()
  const [filters, setFilters] = useState<TransactionParams>({ type: '', status: '', search: '' })
  const [page, setPage] = useState(1)
  const search = useDebounced(filters.search ?? '', 300)
  const params = { ...filters, search, page, per_page: 20 }
  const list = useTransactions(params)
  const remove = useDeleteTransaction()
  const save = useSaveTransaction()
  const set = (patch: Partial<TransactionParams>) => { setFilters((f) => ({ ...f, ...patch })); setPage(1) }

  return (
    <Card>
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <input type="search" aria-label="Search transactions" placeholder="Search description, vendor or reference" value={filters.search} onChange={(e) => set({ search: e.target.value })} className="min-w-52 flex-1 rounded-lg border border-bd bg-card px-3 py-2 text-sm" />
        <select aria-label="Filter by type" value={filters.type} onChange={(e) => set({ type: e.target.value as TransactionType | '' })} className="rounded-lg border border-bd bg-card px-2.5 py-2 text-sm">
          <option value="">Income and expense</option>
          {TRANSACTION_TYPES.map((t) => <option key={t} value={t}>{t}</option>)}
        </select>
        <select aria-label="Filter by status" value={filters.status} onChange={(e) => set({ status: e.target.value as TransactionStatus | '' })} className="rounded-lg border border-bd bg-card px-2.5 py-2 text-sm">
          <option value="">All statuses</option>
          {TRANSACTION_STATUSES.map((t) => <option key={t} value={t}>{t}</option>)}
        </select>
        <a href={transactionsApi.exportUrl({ ...filters, search })} className="rounded-lg border border-bd bg-card px-3.5 py-2 text-sm font-medium hover:bg-acs">Export CSV</a>
      </div>
      {list.isPending && <Skeleton className="h-40" />}
      {list.isError && <ErrorState onRetry={() => list.refetch()} />}
      {list.data?.data.length === 0 && <EmptyState title="No transactions" message="Payments recorded on invoices and expenses you add appear here." />}
      {list.data && list.data.data.length > 0 && (
        <TableScroll>
          <table className="w-full min-w-200 border-collapse">
            <thead>
              <tr>{['Date', 'Description', 'Category', 'Project', 'Amount', 'Status', 'Reconciled', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
            </thead>
            <tbody>
              {list.data.data.map((t) => (
                <tr key={t.id}>
                  <td className={td + ' whitespace-nowrap'}>{fmtDate(t.date)}</td>
                  <td className={td}>
                    {t.description}
                    {t.counterparty && <span className="block text-xs text-mu">{t.counterparty}</span>}
                    {t.invoice && <Link to={`/billing/invoices/${t.invoice.id}`} className="block text-xs text-ac hover:underline">{t.invoice.number}</Link>}
                  </td>
                  <td className={td}>{t.category}</td>
                  <td className={td}>{t.project?.name ?? <span className="text-mu">-</span>}</td>
                  <td className={td + ' whitespace-nowrap'}>
                    <Tag color={STATUS_COLOR[t.type]}>{t.type === 'Expense' ? '-' : '+'}</Tag> {money(t.amount_sen)}
                  </td>
                  <td className={td}><Tag color={STATUS_COLOR[t.status]}>{t.status}</Tag></td>
                  <td className={td}>
                    <input
                      type="checkbox"
                      aria-label={`Reconciled: ${t.description}`}
                      checked={t.reconciled}
                      onChange={(e) => save.mutate({ id: t.id, input: { reconciled: e.target.checked } })}
                    />
                  </td>
                  <td className={td + ' whitespace-nowrap'}>
                    {t.from_invoice_payment ? (
                      <span className="text-xs text-mu">Edit on invoice</span>
                    ) : (
                      <>
                        <Button variant="ghost" onClick={() => onEdit(t)}>Edit</Button>
                        <Button variant="danger" onClick={async () => { if (await confirm('Delete this transaction?')) remove.mutate(t.id) }}>Delete</Button>
                      </>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
      <Pager page={page} last={list.data?.meta.last_page ?? 1} onPage={setPage} />
    </Card>
  )
}

function TransactionDialog({ item, onClose }: { item?: Transaction; onClose: () => void }) {
  const save = useSaveTransaction()
  const projects = useProjects({ per_page: 100, sort: 'name' })
  const fields: FieldDef[] = [
    { key: 'date', label: 'Date', type: 'date' },
    { key: 'type', label: 'Type', type: 'select', options: TRANSACTION_TYPES },
    // One list for both types; the server checks the category belongs to the chosen type.
    {
      key: 'category',
      label: 'Category',
      type: 'select',
      choices: TRANSACTION_TYPES.flatMap((t) => TRANSACTION_CATEGORIES[t].map((c) => ({ value: c, label: `${c} (${t.toLowerCase()})` }))),
    },
    { key: 'description', label: 'Description' },
    { key: 'counterparty', label: 'Vendor or client' },
    { key: 'amount', label: 'Amount (RM)', type: 'number' },
    { key: 'payment_method', label: 'Payment method', type: 'select', options: PAYMENT_METHODS },
    { key: 'project_id', label: 'Project', type: 'select', choices: [{ value: '', label: 'General' }, ...(projects.data?.projects ?? []).map((p) => ({ value: p.id, label: p.name }))] },
    { key: 'reference', label: 'Reference' },
    { key: 'status', label: 'Status', type: 'select', options: TRANSACTION_STATUSES },
    { key: 'notes', label: 'Notes', type: 'area' },
  ]

  async function submit(v: FormValues) {
    const amount = ringgitToSen(String(v.amount ?? ''))
    if (amount <= 0) return 'Enter an amount above zero.'
    if (!String(v.description ?? '').trim()) return 'Enter a description.'
    await save.mutateAsync({
      id: item?.id,
      input: {
        date: String(v.date),
        type: v.type as TransactionType,
        category: String(v.category),
        description: String(v.description).trim(),
        counterparty: String(v.counterparty ?? '') || null,
        amount_sen: amount,
        payment_method: (String(v.payment_method ?? '') || null) as PaymentMethod | null,
        project_id: v.project_id ? Number(v.project_id) : null,
        reference: String(v.reference ?? '') || null,
        status: v.status as TransactionStatus,
        notes: String(v.notes ?? '') || null,
      },
    })
    onClose()
  }

  return (
    <FormDialog
      title={item ? 'Edit transaction' : 'New transaction'}
      fields={fields}
      initial={
        item
          ? {
              date: item.date, type: item.type, category: item.category, description: item.description, counterparty: item.counterparty ?? '',
              amount: Number(senToRinggit(item.amount_sen)), payment_method: item.payment_method ?? 'Bank transfer',
              project_id: item.project ? String(item.project.id) : '', reference: item.reference ?? '', status: item.status, notes: item.notes ?? '',
            }
          : { date: today(), type: 'Expense', category: TRANSACTION_CATEGORIES.Expense[0], status: 'Completed', payment_method: 'Bank transfer', project_id: '' }
      }
      onSubmit={submit}
      onClose={onClose}
    />
  )
}

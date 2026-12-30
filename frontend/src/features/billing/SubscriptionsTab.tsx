import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { FormDialog, type FieldDef, type FormValues } from '../../components/FormDialog'
import { Badge, Button, Card, EmptyState, ErrorState, Skeleton, Stat, TableScroll, td, th } from '../../components/ui'
import { ratesApi, subscriptionsApi, type Subscription } from '../../api/financeExtras'
import { useFeedback } from '../../feedback/useFeedback'
import { errorMessage, useProjects } from '../../hooks/useProjects'
import { useUserOptions } from '../../hooks/useUserOptions'
import { CURRENCIES, PAYMENT_METHODS, SUBSCRIPTION_CYCLES, type Currency, type PaymentMethod } from '../../lib/constants'
import { fmtDisplayDateTime } from '../../lib/displayTime'
import { fmtDate, money } from '../../lib/format'
import { ringgitToSen, senToRinggit } from './money'

const fmtMinor = (currency: string, minor: number) => `${currency} ${(minor / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

const STATUS_TONE = { Active: 'success', Paused: 'warning', Cancelled: 'neutral' } as const

// Master prompt section 14: subscriptions in their own currency with the MYR value at the BNM (or labelled demo) rate.
export function SubscriptionsTab({ dialog, setDialog }: { dialog: { item?: Subscription } | null; setDialog: (d: { item?: Subscription } | null) => void }) {
  const qc = useQueryClient()
  const { toast, confirm } = useFeedback()
  const list = useQuery({ queryKey: ['subscriptions'], queryFn: subscriptionsApi.list })
  const summary = useQuery({ queryKey: ['subscriptions', 'summary'], queryFn: subscriptionsApi.summary })
  const rates = useQuery({ queryKey: ['exchange-rates'], queryFn: ratesApi.list })
  const users = useUserOptions()
  const projects = useProjects({ per_page: 100, sort: 'name' })
  const [syncing, setSyncing] = useState(false)

  const refresh = () => Promise.all(['subscriptions', 'transactions', 'finance-overview', 'calendar', 'exchange-rates'].map((k) => qc.invalidateQueries({ queryKey: [k] })))

  async function act(fn: () => Promise<unknown>, message: string) {
    try {
      await fn()
      toast(message)
      await refresh()
    } catch (e) {
      toast(errorMessage(e))
    }
  }

  async function syncRates() {
    setSyncing(true)
    try {
      const r = await ratesApi.sync()
      toast(r.error ? `${r.error} Demo rates were stored instead.` : `Stored ${r.stored} rates from ${r.source}.`)
      await refresh()
    } catch (e) {
      toast(errorMessage(e))
    } finally {
      setSyncing(false)
    }
  }

  const fields: FieldDef[] = [
    { key: 'name', label: 'Subscription' },
    { key: 'vendor', label: 'Vendor' },
    { key: 'currency', label: 'Currency', type: 'select', options: CURRENCIES },
    { key: 'amount', label: 'Amount per cycle', type: 'number' },
    { key: 'cycle', label: 'Billing cycle', type: 'select', options: SUBSCRIPTION_CYCLES },
    { key: 'next_billing_date', label: 'Next billing date', type: 'date' },
    { key: 'owner_id', label: 'Owner', type: 'select', choices: [{ value: '', label: 'No owner' }, ...(users.data ?? []).map((u) => ({ value: String(u.id), label: u.name }))] },
    { key: 'department', label: 'Department' },
    { key: 'project_id', label: 'Project', type: 'select', choices: [{ value: '', label: 'General' }, ...(projects.data?.projects ?? []).map((p) => ({ value: p.id, label: p.name }))] },
    { key: 'payment_method', label: 'Payment method', type: 'select', options: PAYMENT_METHODS },
    { key: 'reminder_days', label: 'Remind me this many days before', type: 'number' },
    { key: 'notes', label: 'Notes', type: 'area' },
  ]

  async function save(v: FormValues) {
    if (!String(v.name ?? '').trim()) return 'Enter the subscription name.'
    const amount = ringgitToSen(String(v.amount ?? ''))
    if (amount <= 0) return 'Enter an amount above zero.'
    const input = {
      name: String(v.name).trim(),
      vendor: String(v.vendor ?? '') || null,
      currency: v.currency as Currency,
      amount_minor: amount,
      cycle: v.cycle as Subscription['cycle'],
      next_billing_date: String(v.next_billing_date),
      owner_id: v.owner_id ? Number(v.owner_id) : null,
      department: String(v.department ?? '') || null,
      project_id: v.project_id ? Number(v.project_id) : null,
      payment_method: (String(v.payment_method ?? '') || null) as PaymentMethod | null,
      reminder_days: Number(v.reminder_days ?? 7),
      notes: String(v.notes ?? '') || null,
    }
    if (dialog?.item) await subscriptionsApi.update(dialog.item.id, input)
    else await subscriptionsApi.create(input)
    toast(dialog?.item ? 'Subscription saved' : 'Subscription added')
    setDialog(null)
    await refresh()
  }

  const s = summary.data
  return (
    <>
      <div className="mb-4 grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3.5">
        <Stat label="Active subscriptions" value={s ? String(s.active_count) : '-'} small />
        <Stat label="Per month (MYR)" value={s ? money(s.monthly_myr_sen) : '-'} small />
        <Stat label="Per year (MYR)" value={s ? money(s.yearly_myr_sen) : '-'} small accent="var(--s1)" />
        <Stat label="Renewals paid this year" value={s ? money(s.renewal_spend_myr_sen) : '-'} small accent="var(--s3)" />
      </div>

      <Card>
        {list.isPending && <Skeleton className="h-40" />}
        {list.isError && <ErrorState onRetry={() => list.refetch()} />}
        {list.data?.length === 0 && <EmptyState title="No subscriptions" message="Track software and service subscriptions in any currency." />}
        {list.data && list.data.length > 0 && (
          <TableScroll>
            <table className="w-full min-w-220 border-collapse">
              <thead>
                <tr>{['Subscription', 'Amount', 'MYR', 'Cycle', 'Next billing', 'Owner', 'Status', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
              </thead>
              <tbody>
                {list.data.map((sub) => (
                  <tr key={sub.id}>
                    <td className={td}>
                      <b>{sub.name}</b>
                      <span className="block text-xs text-mu">{[sub.vendor, sub.department].filter(Boolean).join(' · ') || '-'}</span>
                    </td>
                    <td className={td + ' whitespace-nowrap'}>{fmtMinor(sub.currency, sub.amount_minor)}</td>
                    <td className={td + ' whitespace-nowrap'}>
                      {money(sub.myr_amount_sen)}
                      {sub.currency !== 'MYR' && <span className="block text-xs text-mu">at {sub.exchange_rate} ({sub.rate_source})</span>}
                    </td>
                    <td className={td}>{sub.cycle}</td>
                    <td className={td + ' whitespace-nowrap'}>{sub.status === 'Cancelled' ? '-' : fmtDate(sub.next_billing_date)}</td>
                    <td className={td}>{sub.owner?.name ?? <span className="text-mu">-</span>}</td>
                    <td className={td}><Badge tone={STATUS_TONE[sub.status]}>{sub.status}</Badge></td>
                    <td className={td + ' whitespace-nowrap'}>
                      {sub.status === 'Active' && (
                        <Button variant="ghost" onClick={() => void act(() => subscriptionsApi.renew(sub.id), `${sub.name} renewal recorded`)}>Record renewal</Button>
                      )}
                      {sub.status !== 'Cancelled' && <Button variant="ghost" onClick={() => setDialog({ item: sub })}>Edit</Button>}
                      {sub.status !== 'Cancelled' && (
                        <Button
                          variant="danger"
                          onClick={async () => {
                            if (await confirm(`Cancel ${sub.name}?`)) void act(() => subscriptionsApi.cancel(sub.id), 'Subscription cancelled')
                          }}
                        >
                          Cancel
                        </Button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableScroll>
        )}
        <p className="mt-2.5 text-xs text-mu">Recording a renewal adds a Software expense to Transactions at the latest rate and moves the next billing date on by one cycle.</p>
      </Card>

      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="!mb-0">
          <h3 className="mb-2 text-sm font-semibold">Renewals in the next 30 days</h3>
          {s?.upcoming.length === 0 && <p className="text-mu">None due.</p>}
          <ul className="space-y-1.5 text-sm">
            {s?.upcoming.map((u) => (
              <li key={u.id} className="flex justify-between gap-2"><span>{u.name} <span className="text-xs text-mu">{fmtDate(u.next_billing_date)}</span></span><span>{money(u.myr_amount_sen)}</span></li>
            ))}
          </ul>
        </Card>
        <Card className="!mb-0">
          <h3 className="mb-2 text-sm font-semibold">Monthly spend by vendor and department</h3>
          <ul className="space-y-1 text-sm">
            {s?.by_vendor.slice(0, 5).map((r) => <li key={`v-${r.label}`} className="flex justify-between gap-2"><span className="truncate">{r.label}</span><span>{money(r.monthly_myr_sen)}</span></li>)}
          </ul>
          <hr className="my-2 border-bd" />
          <ul className="space-y-1 text-sm">
            {s?.by_department.map((r) => <li key={`d-${r.label}`} className="flex justify-between gap-2"><span>{r.label}</span><span>{money(r.monthly_myr_sen)}</span></li>)}
          </ul>
        </Card>
        <Card className="!mb-0">
          <div className="mb-2 flex items-center justify-between gap-2">
            <h3 className="text-sm font-semibold">Exchange rates (MYR per unit)</h3>
            <Button variant="ghost" disabled={syncing} onClick={() => void syncRates()}>{syncing ? 'Syncing…' : 'Sync now'}</Button>
          </div>
          {rates.data && (
            <>
              <ul className="space-y-1 text-sm">
                {rates.data.rates.map((r) => (
                  <li key={r.currency} className="flex justify-between gap-2">
                    <span>{r.currency}</span>
                    <span>{r.rate ?? '-'} <span className="text-xs text-mu">{r.source ?? ''} {r.effective_date ? fmtDate(r.effective_date) : ''}</span></span>
                  </li>
                ))}
              </ul>
              <p className="mt-2 text-xs text-mu">
                {rates.data.mode === 'live' ? 'Source: Bank Negara Malaysia.' : <><Badge tone="neutral">Demo rates</Badge> Illustrative, not market data. Set BNM_MODE=live for Bank Negara Malaysia rates.</>}
                {rates.data.last_sync && <> Last sync {fmtDisplayDateTime(rates.data.last_sync)}.</>}
              </p>
            </>
          )}
        </Card>
      </div>

      {dialog && (
        <FormDialog
          title={dialog.item ? `Edit ${dialog.item.name}` : 'New subscription'}
          fields={fields}
          initial={
            dialog.item
              ? {
                  name: dialog.item.name, vendor: dialog.item.vendor ?? '', currency: dialog.item.currency, amount: Number(senToRinggit(dialog.item.amount_minor)),
                  cycle: dialog.item.cycle, next_billing_date: dialog.item.next_billing_date, owner_id: dialog.item.owner ? String(dialog.item.owner.id) : '',
                  department: dialog.item.department ?? '', project_id: dialog.item.project ? String(dialog.item.project.id) : '',
                  payment_method: dialog.item.payment_method ?? 'Card', reminder_days: dialog.item.reminder_days, notes: dialog.item.notes ?? '',
                }
              : { currency: 'MYR', cycle: 'Monthly', payment_method: 'Card', reminder_days: 7, owner_id: '', project_id: '' }
          }
          onSubmit={save}
          onClose={() => setDialog(null)}
        />
      )}
    </>
  )
}

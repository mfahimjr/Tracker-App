import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, Printer } from 'lucide-react'
import { FormDialog } from '../components/FormDialog'
import { useQueryClient } from '@tanstack/react-query'
import { Badge, Button, Card, ErrorState, Skeleton, TableScroll, td, th } from '../components/ui'
import type { Invoice } from '../api/finance'
import { paymentLinksApi } from '../api/financeExtras'
import { errorMessage } from '../hooks/useProjects'
import { useFeedback } from '../feedback/useFeedback'
import { InvoiceDialog } from '../features/billing/InvoiceDialog'
import { InvoiceStatusBadge } from '../features/billing/InvoiceStatusBadge'
import { InvoiceAttachments } from '../features/directories/InvoiceAttachments'
import { ringgitToSen, senToRinggit } from '../features/billing/money'
import { useDeleteInvoice, useInvoice, useInvoiceAction, useRecordPayment, useRemovePayment } from '../hooks/useFinance'
import { PAYMENT_METHODS, type PaymentMethod } from '../lib/constants'
import { fmtDate, money, today } from '../lib/format'

const LINK_TONE = { pending: 'info', paid: 'success', expired: 'neutral' } as const

// Billplz payment links. The invoice is marked paid only when Billplz's signed callback arrives.
function PaymentLinks({ invoice, open }: { invoice: Invoice; open: boolean }) {
  const qc = useQueryClient()
  const { toast } = useFeedback()
  const [busy, setBusy] = useState(false)
  const links = invoice.payment_links ?? []

  async function run(fn: () => Promise<unknown>, message?: string) {
    setBusy(true)
    try {
      await fn()
      if (message) toast(message)
      await Promise.all(['invoices', 'transactions', 'finance-overview'].map((k) => qc.invalidateQueries({ queryKey: [k] })))
    } catch (e) {
      toast(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card className="print:hidden">
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold">Online payment (Billplz)</h3>
        {open && (
          <Button disabled={busy} onClick={() => void run(() => paymentLinksApi.create(invoice.id), 'Payment link created')}>
            {links.some((l) => l.status === 'pending') ? 'New link for the balance' : 'Create payment link'}
          </Button>
        )}
      </div>
      {links.length === 0 && <p className="text-sm text-mu">No payment links yet. A link asks the client to pay the balance online.</p>}
      <ul className="space-y-2">
        {links.map((l) => (
          <li key={l.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-bd px-3 py-2 text-sm">
            <span>
              <Badge tone={LINK_TONE[l.status]}>{l.status === 'pending' ? 'Awaiting payment' : l.status === 'paid' ? 'Paid' : 'Expired'}</Badge>{' '}
              {money(l.amount_sen)} · {l.bill_id}
              {l.mode === 'simulator' && <> <Badge tone="neutral">Simulator</Badge></>}
              {l.mode === 'sandbox' && <> <Badge tone="warning">Sandbox</Badge></>}
            </span>
            {l.status === 'pending' && (
              <span className="flex gap-1">
                <Button variant="ghost" onClick={() => void navigator.clipboard?.writeText(l.url).then(() => toast('Link copied'))}>Copy link</Button>
                <a href={l.url} target="_blank" rel="noopener noreferrer" className="px-1.5 py-0.5 text-sm text-ac hover:underline">Open</a>
                {l.mode !== 'simulator' && <Button variant="ghost" disabled={busy} onClick={() => void run(() => paymentLinksApi.refresh(l.id))}>Check status</Button>}
              </span>
            )}
          </li>
        ))}
      </ul>
      {links.some((l) => l.mode === 'simulator') && (
        <p className="mt-2 text-xs text-mu">Simulator links work without a Billplz account and move no money. Set BILLPLZ_MODE=sandbox with keys to use the Billplz sandbox.</p>
      )}
    </Card>
  )
}

// Master prompt section 13: invoice detail, payment history, balance and a printable invoice.
export default function InvoicePage() {
  const id = Number(useParams().id)
  const navigate = useNavigate()
  const { confirm } = useFeedback()
  const invoice = useInvoice(id)
  const action = useInvoiceAction()
  const remove = useDeleteInvoice()
  const recordPayment = useRecordPayment()
  const removePayment = useRemovePayment()
  const [editing, setEditing] = useState(false)
  const [paying, setPaying] = useState(false)

  if (invoice.isPending) return <Skeleton className="h-96" />
  if (invoice.isError || !invoice.data) {
    return (
      <>
        <p role="alert" className="mb-3 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">This item is not available</p>
        <ErrorState onRetry={() => invoice.refetch()} />
      </>
    )
  }
  const inv = invoice.data
  const open = inv.status === 'Sent' || inv.status === 'Partially paid'

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2 print:hidden">
        <Link to="/billing?tab=invoices" className="flex items-center gap-1 text-sm text-ac hover:underline">
          <ArrowLeft className="size-4" aria-hidden="true" /> All invoices
        </Link>
        <div className="flex flex-wrap gap-2">
          {inv.status === 'Draft' && (
            <>
              <Button onClick={() => setEditing(true)}>Edit</Button>
              <Button
                variant="danger"
                onClick={async () => {
                  if (await confirm(`Delete draft ${inv.number}?`)) remove.mutate(inv.id, { onSuccess: () => navigate('/billing?tab=invoices') })
                }}
              >
                Delete draft
              </Button>
              <Button variant="primary" onClick={() => action.mutate({ id: inv.id, action: 'send' })}>
                {inv.client_email ? 'Send to client' : 'Mark as sent'}
              </Button>
            </>
          )}
          {open && <Button onClick={() => setEditing(true)}>Edit</Button>}
          {open && <Button variant="primary" onClick={() => setPaying(true)}>Record payment</Button>}
          {(inv.status === 'Draft' || inv.status === 'Sent') && inv.paid_sen === 0 && (
            <Button
              variant="danger"
              onClick={async () => {
                if (await confirm(`Cancel ${inv.number}? Its number stays on record.`)) action.mutate({ id: inv.id, action: 'cancel' })
              }}
            >
              Cancel invoice
            </Button>
          )}
          <Button onClick={() => window.print()}>
            <Printer className="mr-1 inline size-4" aria-hidden="true" />Print or save PDF
          </Button>
        </div>
      </div>

      <Card className="print:border-0 print:shadow-none">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <p className="text-xs font-semibold tracking-wider text-mu uppercase">Invoice</p>
            <h2 className="text-2xl font-bold tracking-tight">{inv.number}</h2>
            <div className="mt-1"><InvoiceStatusBadge status={inv.display_status} /></div>
          </div>
          <div className="text-right text-sm">
            <p className="font-semibold">Pepper Labs Sdn Bhd</p>
            <p className="text-mu">Kuala Lumpur, Malaysia</p>
          </div>
        </div>

        <div className="mt-5 grid gap-4 text-sm sm:grid-cols-3">
          <div>
            <p className="text-xs text-mu">Bill to</p>
            <p className="font-medium">{inv.client_name}</p>
            {inv.client_email && <p className="text-mu">{inv.client_email}</p>}
          </div>
          <div>
            <p className="text-xs text-mu">Issued · Due</p>
            <p>{fmtDate(inv.issue_date)} · {fmtDate(inv.due_date)}</p>
          </div>
          <div>
            <p className="text-xs text-mu">Project</p>
            <p>{inv.project ? <Link to={`/projects/${inv.project.id}`} className="text-ac hover:underline">{inv.project.name}</Link> : '-'}</p>
          </div>
        </div>

        <TableScroll>
          <table className="mt-5 w-full min-w-150 border-collapse">
            <thead>
              <tr>
                {['Description', 'Qty', 'Unit price', 'Tax', 'Amount'].map((h) => <th key={h} className={th + (h === 'Description' ? '' : ' text-right')}>{h}</th>)}
              </tr>
            </thead>
            <tbody>
              {inv.items?.map((item) => (
                <tr key={item.id}>
                  <td className={td}>{item.description}</td>
                  <td className={td + ' text-right'}>{item.quantity}</td>
                  <td className={td + ' text-right'}>{money(item.unit_price_sen)}</td>
                  <td className={td + ' text-right'}>{item.tax_rate}%</td>
                  <td className={td + ' text-right'}>{money(item.line_total_sen ?? 0)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>

        <dl className="ml-auto mt-3 w-full max-w-72 text-sm">
          <div className="flex justify-between py-0.5"><dt>Subtotal</dt><dd>{money(inv.subtotal_sen)}</dd></div>
          {inv.discount_sen > 0 && <div className="flex justify-between py-0.5"><dt>Discount</dt><dd>- {money(inv.discount_sen)}</dd></div>}
          <div className="flex justify-between py-0.5"><dt>Tax</dt><dd>{money(inv.tax_sen)}</dd></div>
          <div className="flex justify-between border-t border-bd py-1 font-semibold"><dt>Total</dt><dd>{money(inv.total_sen)}</dd></div>
          <div className="flex justify-between py-0.5 text-mu"><dt>Paid</dt><dd>{money(inv.paid_sen)}</dd></div>
          <div className="flex justify-between py-0.5 text-base font-bold"><dt>Balance due</dt><dd>{money(inv.balance_sen)}</dd></div>
        </dl>

        {inv.terms && <p className="mt-4 text-sm"><span className="text-mu">Terms: </span>{inv.terms}</p>}
        {inv.notes && <p className="mt-1 text-sm whitespace-pre-line"><span className="text-mu">Notes: </span>{inv.notes}</p>}
        <p className="mt-4 text-xs text-mu">This invoice is not an LHDN-validated e-invoice.</p>
      </Card>

      <Card className="print:hidden">
        <h3 className="mb-2 text-sm font-semibold">Payment history</h3>
        {inv.payments?.length === 0 && <p className="text-mu">No payments recorded.</p>}
        {inv.payments && inv.payments.length > 0 && (
          <TableScroll>
            <table className="w-full min-w-130 border-collapse">
              <thead>
                <tr>{['Date', 'Method', 'Reference', 'Amount', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
              </thead>
              <tbody>
                {inv.payments.map((p) => (
                  <tr key={p.id}>
                    <td className={td}>{fmtDate(p.paid_on)}</td>
                    <td className={td}>{p.method}</td>
                    <td className={td}>{p.reference ?? '-'}</td>
                    <td className={td}>{money(p.amount_sen)}</td>
                    <td className={td + ' text-right'}>
                      <Button
                        variant="danger"
                        onClick={async () => {
                          if (await confirm('Remove this payment? Its ledger transaction is removed too.')) removePayment.mutate({ id: inv.id, paymentId: p.id })
                        }}
                      >
                        Remove
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableScroll>
        )}
        <p className="mt-2 text-xs text-mu">
          Each payment adds an Income transaction to the ledger.
        </p>
      </Card>

      <PaymentLinks invoice={inv} open={open} />

      <InvoiceAttachments invoiceId={inv.id} number={inv.number} />

      {editing && <InvoiceDialog invoice={inv} onClose={() => setEditing(false)} />}
      {paying && (
        <FormDialog
          title={`Record payment for ${inv.number}`}
          submitLabel="Record payment"
          fields={[
            { key: 'amount', label: `Amount (RM), balance ${money(inv.balance_sen)}`, type: 'number' },
            { key: 'paid_on', label: 'Paid on', type: 'date' },
            { key: 'method', label: 'Method', type: 'select', options: PAYMENT_METHODS },
            { key: 'reference', label: 'Reference (optional)' },
          ]}
          initial={{ amount: Number(senToRinggit(inv.balance_sen)), paid_on: today(), method: 'Bank transfer' }}
          onSubmit={async (v) => {
            const amount = ringgitToSen(String(v.amount ?? ''))
            if (amount <= 0) return 'Enter an amount above zero.'
            await recordPayment.mutateAsync({
              id: inv.id,
              input: { amount_sen: amount, paid_on: String(v.paid_on), method: v.method as PaymentMethod, reference: String(v.reference ?? '') || null },
            })
            setPaying(false)
          }}
          onClose={() => setPaying(false)}
        />
      )}
    </>
  )
}

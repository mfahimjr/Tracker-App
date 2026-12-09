import { useState, type FormEvent } from 'react'
import { Plus, Trash2 } from 'lucide-react'
import { ApiError } from '../../api/client'
import { computeTotals, type Invoice, type InvoiceInput } from '../../api/finance'
import { Button, Modal } from '../../components/ui'
import { useSaveInvoice } from '../../hooks/useFinance'
import { useProjects } from '../../hooks/useProjects'
import { DEFAULT_TAX_RATE } from '../../lib/constants'
import { addDays, money, today } from '../../lib/format'
import { ringgitToSen } from './money'

const CONTROL = 'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

interface Line {
  description: string
  quantity: string
  price: string
  tax_rate: string
}

const blankLine = (): Line => ({ description: '', quantity: '1', price: '', tax_rate: String(DEFAULT_TAX_RATE) })

// Create or edit an invoice with its lines (master prompt section 13). Totals preview the server's arithmetic.
export function InvoiceDialog({ invoice, onClose, onSaved }: { invoice?: Invoice; onClose: () => void; onSaved?: (inv: Invoice) => void }) {
  const save = useSaveInvoice()
  const projects = useProjects({ per_page: 100, sort: 'name' })
  const paid = (invoice?.paid_sen ?? 0) > 0
  const [form, setForm] = useState({
    client_name: invoice?.client_name ?? '',
    client_email: invoice?.client_email ?? '',
    project_id: invoice?.project ? String(invoice.project.id) : '',
    issue_date: invoice?.issue_date ?? today(),
    due_date: invoice?.due_date ?? addDays(today(), 30),
    discount: invoice ? String(invoice.discount_sen / 100) : '0',
    terms: invoice?.terms ?? 'Payment within 30 days by bank transfer.',
    notes: invoice?.notes ?? '',
  })
  const [lines, setLines] = useState<Line[]>(
    invoice?.items?.map((i) => ({ description: i.description, quantity: String(i.quantity), price: String(i.unit_price_sen / 100), tax_rate: String(i.tax_rate) })) ?? [blankLine()],
  )
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [error, setError] = useState<string | null>(null)

  const items = lines.map((l) => ({
    description: l.description.trim(),
    quantity: Number(l.quantity),
    unit_price_sen: ringgitToSen(l.price),
    tax_rate: Number(l.tax_rate) || 0,
  }))
  const totals = computeTotals(items, ringgitToSen(form.discount))

  const setLine = (k: number, patch: Partial<Line>) => setLines((ls) => ls.map((l, i) => (i === k ? { ...l, ...patch } : l)))
  const err = (key: string) => errors[key]?.[0]

  async function submit(e: FormEvent) {
    e.preventDefault()
    setErrors({})
    setError(null)
    if (!form.client_name.trim()) return setErrors({ client_name: ['Enter the client.'] })
    if (items.some((i) => !i.description)) return setError('Describe every line, or remove empty ones.')
    const input: InvoiceInput = {
      client_name: form.client_name.trim(),
      client_email: form.client_email.trim() || null,
      project_id: form.project_id ? Number(form.project_id) : null,
      issue_date: form.issue_date,
      due_date: form.due_date,
      discount_sen: ringgitToSen(form.discount),
      terms: form.terms.trim() || null,
      notes: form.notes.trim() || null,
      items,
    }
    try {
      const saved = await save.mutateAsync({ id: invoice?.id, input })
      onSaved?.(saved)
      onClose()
    } catch (e2) {
      if (e2 instanceof ApiError && e2.status === 422) {
        setErrors(e2.errors)
        if (Object.keys(e2.errors).some((k) => k.startsWith('items'))) setError(Object.entries(e2.errors).find(([k]) => k.startsWith('items'))?.[1][0] ?? null)
      } else if (e2 instanceof ApiError) {
        setError(e2.message)
      }
    }
  }

  return (
    <Modal title={invoice ? `Edit ${invoice.number}` : 'New invoice'} onClose={onClose} wide>
      <form onSubmit={submit} noValidate>
        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <label htmlFor="inv-client" className="text-xs font-medium text-mu">Client</label>
            <input id="inv-client" value={form.client_name} onChange={(e) => setForm({ ...form, client_name: e.target.value })} className={CONTROL} />
            {err('client_name') && <p role="alert" className="mt-1 text-xs text-danger">{err('client_name')}</p>}
          </div>
          <div>
            <label htmlFor="inv-email" className="text-xs font-medium text-mu">Client email (for sending)</label>
            <input id="inv-email" type="email" value={form.client_email} onChange={(e) => setForm({ ...form, client_email: e.target.value })} className={CONTROL} />
            {err('client_email') && <p role="alert" className="mt-1 text-xs text-danger">{err('client_email')}</p>}
          </div>
          <div>
            <label htmlFor="inv-project" className="text-xs font-medium text-mu">Project</label>
            <select id="inv-project" value={form.project_id} onChange={(e) => setForm({ ...form, project_id: e.target.value })} className={CONTROL}>
              <option value="">No project</option>
              {(projects.data?.projects ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label htmlFor="inv-issue" className="text-xs font-medium text-mu">Issue date</label>
              <input id="inv-issue" type="date" value={form.issue_date} onChange={(e) => setForm({ ...form, issue_date: e.target.value })} className={CONTROL} />
            </div>
            <div>
              <label htmlFor="inv-due" className="text-xs font-medium text-mu">Due date</label>
              <input id="inv-due" type="date" value={form.due_date} onChange={(e) => setForm({ ...form, due_date: e.target.value })} className={CONTROL} />
              {err('due_date') && <p role="alert" className="mt-1 text-xs text-danger">{err('due_date')}</p>}
            </div>
          </div>
        </div>

        <fieldset className="mt-4" disabled={false}>
          <legend className="text-sm font-semibold">Lines{paid && <span className="ml-2 text-xs font-normal text-mu">The total cannot go below the {money(invoice?.paid_sen ?? 0)} already paid.</span>}</legend>
          <div className="mt-2 space-y-2">
            {lines.map((l, k) => (
              <div key={k} className="grid grid-cols-[1fr_auto] gap-2 rounded-lg border border-bd p-2 sm:grid-cols-[minmax(0,3fr)_5rem_7rem_5rem_6rem_auto] sm:items-end">
                <div className="col-span-2 sm:col-span-1">
                  <label htmlFor={`line-${k}-d`} className="text-[11px] text-mu">Description</label>
                  <input id={`line-${k}-d`} value={l.description} onChange={(e) => setLine(k, { description: e.target.value })} className={CONTROL} />
                </div>
                <div>
                  <label htmlFor={`line-${k}-q`} className="text-[11px] text-mu">Qty</label>
                  <input id={`line-${k}-q`} type="number" min="0.01" step="0.01" value={l.quantity} onChange={(e) => setLine(k, { quantity: e.target.value })} className={CONTROL} />
                </div>
                <div>
                  <label htmlFor={`line-${k}-p`} className="text-[11px] text-mu">Unit price (RM)</label>
                  <input id={`line-${k}-p`} type="number" min="0" step="0.01" value={l.price} onChange={(e) => setLine(k, { price: e.target.value })} className={CONTROL} />
                </div>
                <div>
                  <label htmlFor={`line-${k}-t`} className="text-[11px] text-mu">Tax %</label>
                  <input id={`line-${k}-t`} type="number" min="0" max="100" step="0.01" value={l.tax_rate} onChange={(e) => setLine(k, { tax_rate: e.target.value })} className={CONTROL} />
                </div>
                <div className="self-center text-right text-sm font-medium sm:pb-2">{money(totals.lines[k]?.line_total_sen ?? 0)}</div>
                <button
                  type="button"
                  aria-label={`Remove line ${k + 1}`}
                  disabled={lines.length === 1}
                  onClick={() => setLines((ls) => ls.filter((_, i) => i !== k))}
                  className="grid size-8 cursor-pointer place-items-center self-center rounded-md text-danger hover:bg-danger/10 disabled:cursor-not-allowed disabled:opacity-40"
                >
                  <Trash2 className="size-4" aria-hidden="true" />
                </button>
              </div>
            ))}
          </div>
          <Button className="mt-2" onClick={() => setLines((ls) => [...ls, blankLine()])}>
            <Plus className="mr-1 inline size-4" aria-hidden="true" />Add line
          </Button>
        </fieldset>

        <div className="mt-4 grid gap-3 sm:grid-cols-[1fr_16rem]">
          <div className="grid gap-3">
            <div>
              <label htmlFor="inv-terms" className="text-xs font-medium text-mu">Terms</label>
              <input id="inv-terms" value={form.terms} onChange={(e) => setForm({ ...form, terms: e.target.value })} className={CONTROL} />
            </div>
            <div>
              <label htmlFor="inv-notes" className="text-xs font-medium text-mu">Notes</label>
              <textarea id="inv-notes" rows={2} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} className={CONTROL} />
            </div>
          </div>
          <dl className="rounded-lg bg-acs p-3 text-sm" aria-label="Totals">
            <div className="flex justify-between"><dt>Subtotal</dt><dd>{money(totals.subtotal_sen)}</dd></div>
            <div className="mt-1 flex items-center justify-between gap-2">
              <dt><label htmlFor="inv-discount">Discount (RM)</label></dt>
              <dd><input id="inv-discount" type="number" min="0" step="0.01" value={form.discount} onChange={(e) => setForm({ ...form, discount: e.target.value })} className="w-24 rounded-md border border-bd bg-card px-2 py-1 text-right" /></dd>
            </div>
            <div className="mt-1 flex justify-between"><dt>Tax</dt><dd>{money(totals.tax_sen)}</dd></div>
            <div className="mt-2 flex justify-between border-t border-bd pt-2 text-base font-semibold"><dt>Total</dt><dd>{money(totals.total_sen)}</dd></div>
          </dl>
        </div>

        {error && <p role="alert" className="mt-3 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">{error}</p>}
        <div className="mt-4 flex justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={save.isPending}>{save.isPending ? 'Saving…' : invoice ? 'Save invoice' : 'Create draft'}</Button>
        </div>
      </form>
    </Modal>
  )
}

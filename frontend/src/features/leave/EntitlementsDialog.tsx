import { useState, type FormEvent } from 'react'
import { ApiError } from '../../api/client'
import type { EntitledLeaveType, Entitlement } from '../../api/leaves'
import { Badge, Button, ErrorState, Modal, Skeleton, TableScroll, td, th } from '../../components/ui'
import { useLeaveEntitlements, useSaveEntitlement } from '../../hooks/useLeaves'
import { ENTITLED_TYPES, MAX_ENTITLEMENT, entitlementError } from './entitlementRules'

interface UserRow {
  id: number
  name: string
  cells: Partial<Record<EntitledLeaveType, Entitlement>>
}

// The API returns one row per user and type, ordered by name (spec 8.6); the table shows one line per user.
function byUser(items: Entitlement[]): UserRow[] {
  const rows = new Map<number, UserRow>()
  for (const e of items) {
    const row = rows.get(e.user_id) ?? { id: e.user_id, name: e.user_name ?? `User ${e.user_id}`, cells: {} }
    row.cells[e.type] = e
    rows.set(e.user_id, row)
  }
  return [...rows.values()]
}

// Same focus ring as the other form controls (LeaveForm CONTROL).
const FOCUS = 'focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

const cellKey = (e: Pick<Entitlement, 'user_id' | 'type'>) => `${e.user_id}|${e.type}`

// Manager-only view and edit of yearly Entitlements (spec 8.5-8.10, 14.16). Callers only mount it
// for Managers; `enabled` also keeps the query off for Staff, who would get 403 (spec 8.8).
export function EntitlementsDialog({ enabled, onClose }: { enabled: boolean; onClose: () => void }) {
  // Read once on open, so the year list stays stable across renders.
  const [current] = useState(() => new Date().getFullYear())
  const [year, setYear] = useState(current)
  const [editing, setEditing] = useState<string | null>(null)
  const query = useLeaveEntitlements(year, enabled)
  const years = [current - 1, current, current + 1]
  const rows = query.data ? byUser(query.data) : []

  return (
    <Modal title="Leave entitlements" onClose={onClose} wide>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-mu">Days per year for each capped leave type. Unpaid leave has no cap.</p>
        <label className="flex items-center gap-2 text-sm">
          Year
          <select
            value={year}
            onChange={(e) => { setYear(Number(e.target.value)); setEditing(null) }}
            className={`rounded-lg border border-bd bg-card px-2 py-1.5 text-sm text-tx ${FOCUS}`}
          >
            {years.map((y) => <option key={y} value={y}>{y}</option>)}
          </select>
        </label>
      </div>
      {query.isError ? (
        <ErrorState title="Could not load entitlements" onRetry={() => query.refetch()} />
      ) : (
        <TableScroll>
          <table className="w-full min-w-150 border-collapse text-sm">
            <caption className="sr-only">Leave entitlements for {year}</caption>
            <thead>
              <tr>
                <th scope="col" className={th}>Employee</th>
                {ENTITLED_TYPES.map((t) => <th key={t} scope="col" className={th}>{t}</th>)}
              </tr>
            </thead>
            <tbody>
              {query.isPending && [0, 1, 2].map((i) => (
                <tr key={i} data-testid="entitlements-skeleton">
                  <td colSpan={ENTITLED_TYPES.length + 1} className="py-2"><Skeleton className="h-10 w-full" /></td>
                </tr>
              ))}
              {query.data && rows.length === 0 && (
                <tr><td colSpan={ENTITLED_TYPES.length + 1} className="py-3 text-mu">No active users.</td></tr>
              )}
              {rows.map((row) => (
                <tr key={row.id}>
                  <th scope="row" className={`${td} text-left font-semibold`}>{row.name}</th>
                  {ENTITLED_TYPES.map((t) => {
                    const e = row.cells[t]
                    return (
                      <td key={t} className={`${td} align-top`}>
                        {e && (
                          <EntitlementCell
                            entitlement={e}
                            editing={editing === cellKey(e)}
                            onEdit={() => setEditing(cellKey(e))}
                            onDone={() => setEditing(null)}
                          />
                        )}
                      </td>
                    )
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
      <div className="mt-4 flex justify-end">
        <Button onClick={onClose}>Close</Button>
      </div>
    </Modal>
  )
}

function EntitlementCell({
  entitlement: e,
  editing,
  onEdit,
  onDone,
}: {
  entitlement: Entitlement
  editing: boolean
  onEdit: () => void
  onDone: () => void
}) {
  const label = `${e.type} entitlement for ${e.user_name ?? `user ${e.user_id}`}`
  if (!editing) {
    return (
      <div className="flex flex-col items-start gap-1">
        <div className="flex flex-wrap items-center gap-1.5">
          <span className="font-semibold">{e.days} days</span>
          {e.is_default && <Badge>Default</Badge>}
        </div>
        <Usage e={e} />
        <Button variant="ghost" className="px-2 py-1 text-xs" aria-label={`Edit ${label}`} onClick={onEdit}>Edit</Button>
      </div>
    )
  }
  // The editor mounts fresh on each edit, so the input starts from the stored value.
  return <EntitlementEditor e={e} label={label} onDone={onDone} />
}

function Usage({ e }: { e: Entitlement }) {
  if (e.used === null || e.pending === null) return null
  return (
    <span className="text-xs text-mu">
      Used {e.used} · Pending {e.pending} · Remaining {e.remaining ?? '-'}
    </span>
  )
}

function EntitlementEditor({ e, label, onDone }: { e: Entitlement; label: string; onDone: () => void }) {
  const [value, setValue] = useState(String(e.days))
  const [touched, setTouched] = useState(false)
  const [serverError, setServerError] = useState<string | null>(null)
  const save = useSaveEntitlement()
  const clientError = entitlementError(value)
  const error = (touched ? clientError : null) ?? serverError
  const errorId = `entitlement-error-${e.user_id}-${e.type}`

  async function submit(ev: FormEvent) {
    ev.preventDefault()
    setTouched(true)
    if (clientError) return
    setServerError(null)
    try {
      await save.mutateAsync({ user_id: e.user_id, year: e.year, type: e.type, days: Number(value) })
      onDone()
    } catch (err) {
      // 422 is shown here (e.g. below used + pending, spec 8.7); other failures are toasted.
      if (err instanceof ApiError && err.status === 422) setServerError(err.errors.days?.[0] ?? err.message)
    }
  }

  return (
    <form onSubmit={submit} className="flex flex-col items-start gap-1" noValidate>
      <div className="flex flex-wrap items-center gap-1.5">
        <input
          type="number"
          inputMode="decimal"
          step={0.5}
          min={0}
          max={MAX_ENTITLEMENT}
          autoFocus
          aria-label={label}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? errorId : undefined}
          value={value}
          onChange={(ev) => { setValue(ev.target.value); setTouched(true); setServerError(null) }}
          // Escape leaves the cell without closing the whole dialog (Modal listens on document).
          onKeyDown={(ev) => { if (ev.key === 'Escape') { ev.stopPropagation(); onDone() } }}
          className={`w-20 rounded-lg border border-bd bg-card px-2 py-1 text-sm text-tx ${FOCUS}`}
        />
        <Button type="submit" variant="primary" className="px-2 py-1 text-xs" disabled={save.isPending}>
          {save.isPending ? 'Saving…' : 'Save'}
        </Button>
        <Button className="px-2 py-1 text-xs" onClick={onDone} disabled={save.isPending}>Cancel</Button>
      </div>
      <Usage e={e} />
      {error && <p id={errorId} role="alert" className="text-xs text-danger">{error}</p>}
    </form>
  )
}

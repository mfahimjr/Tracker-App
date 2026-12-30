import { useId, useState } from 'react'
import { AlertTriangle, CalendarX2, CheckCircle2, UserX } from 'lucide-react'
import { ApiError } from '../../api/client'
import type { LeaveDto } from '../../api/leaves'
import { Button } from '../../components/ui'
import { useLeaveDecision } from '../../hooks/useLeaves'
import { errorMessage } from '../../hooks/useProjects'
import { fmtDate } from '../../lib/format'
import { dateRange } from './meta'

export type DecisionAction = 'approve' | 'reject' | 'requestClarification'

const CONTROL =
  'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx transition focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

const ACTIONS: { key: DecisionAction; label: string; submit: string; note: string; missing?: string }[] = [
  { key: 'approve', label: 'Approve', submit: 'Approve', note: 'Note (optional)' },
  { key: 'reject', label: 'Reject', submit: 'Reject', note: 'Reason (required, shared with the applicant)', missing: 'Enter a reason to reject this application.' },
  {
    key: 'requestClarification',
    label: 'Request clarification',
    submit: 'Send question',
    note: 'Question (required)',
    missing: 'Enter your question for the applicant.',
  },
]

const fmtDays = (days: string[]) => days.map(fmtDate).join(', ')

export function DecisionPanel({
  leave,
  initialAction = 'approve',
  onRefresh,
}: {
  leave: LeaveDto
  initialAction?: DecisionAction
  // Reloads the application after a 409, when another Manager decided it first (spec 5.10).
  onRefresh?: () => void
}) {
  const [action, setAction] = useState<DecisionAction>(initialAction)
  const [note, setNote] = useState('')
  const [noteError, setNoteError] = useState<string | null>(null)
  const [error, setError] = useState<{ message: string; stale: boolean } | null>(null)
  const decide = useLeaveDecision()
  const noteId = useId()
  const hintId = useId()
  const errorId = useId()
  const current = ACTIONS.find((a) => a.key === action)!
  const trimmed = note.trim()
  // Spec 5.5, 5.6: the API refuses a rejection or clarification without a note.
  const missing = current.missing && !trimmed ? current.missing : null

  const overlaps = leave.overlaps ?? []
  const staffing = leave.staffing_conflicts ?? []

  function submit() {
    if (missing) return
    setError(null)
    setNoteError(null)
    decide.mutate(
      { id: leave.id, action, note: trimmed || undefined },
      {
        // useLeaveDecision toasts the outcome, with any staffing conflict dates (spec 5.11).
        onSuccess: () => setNote(''),
        onError: (e) => {
          if (e instanceof ApiError && e.status === 422) {
            const field = e.errors.note?.[0]
            if (field) return setNoteError(field)
          }
          if (e instanceof ApiError && e.status === 409) {
            return setError({ message: 'This application was already decided or changed. Refresh to see its current status.', stale: true })
          }
          setError({ message: errorMessage(e), stale: false })
        },
      },
    )
  }

  return (
    <section aria-labelledby={`${noteId}-heading`} className="mt-4 rounded-xl border border-bd bg-bg/60 p-4">
      <h3 id={`${noteId}-heading`} className="mb-2 text-sm font-semibold">Decision</h3>

      {/* Warnings carry a text label and an icon, never colour alone (spec 14.14, 9.6, 9.7). */}
      <ul aria-label="Decision warnings" className="mb-3 flex flex-col gap-1.5 text-sm">
        {overlaps.map((o) => (
          <li key={`o${o.leave_id}`} className="flex items-start gap-1.5 text-warning">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span><b>Overlap:</b> {o.employee}, {dateRange(o.from, o.to)}</span>
          </li>
        ))}
        {staffing.length > 0 && (
          <li className="flex items-start gap-1.5 text-danger">
            <CalendarX2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span><b>Staffing conflict:</b> approving leaves too few staff on {fmtDays(staffing)}</span>
          </li>
        )}
        {leave.relief_conflict && (
          <li className="flex items-start gap-1.5 text-warning">
            <UserX className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span><b>Relief conflict:</b> {leave.relief?.name ?? 'The relief person'} is on approved leave during these dates</span>
          </li>
        )}
        {overlaps.length === 0 && staffing.length === 0 && !leave.relief_conflict && (
          <li className="flex items-start gap-1.5 text-mu">
            <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>No overlaps or staffing conflicts</span>
          </li>
        )}
      </ul>

      <fieldset className="mb-2">
        <legend className="mb-1 text-sm font-medium">Action</legend>
        <div className="flex flex-wrap gap-3 text-sm">
          {ACTIONS.map((a) => (
            <label key={a.key} className="inline-flex items-center gap-1.5">
              <input
                type="radio"
                name={`${noteId}-action`}
                value={a.key}
                checked={action === a.key}
                onChange={() => { setAction(a.key); setNoteError(null) }}
                className="accent-ac focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac"
              />
              {a.label}
            </label>
          ))}
        </div>
      </fieldset>

      <label htmlFor={noteId} className="text-sm font-medium">{current.note}</label>
      <textarea
        id={noteId}
        rows={3}
        maxLength={1000}
        value={note}
        onChange={(e) => { setNote(e.target.value); setNoteError(null) }}
        aria-invalid={noteError ? true : undefined}
        aria-describedby={missing || noteError ? hintId : undefined}
        className={CONTROL}
      />
      {(noteError ?? missing) && (
        <p id={hintId} className={`mt-1 text-xs ${noteError ? 'text-danger' : 'text-mu'}`}>{noteError ?? missing}</p>
      )}

      {error && (
        <div id={errorId} role="alert" className="mt-2 flex flex-wrap items-center gap-2 text-sm text-danger">
          <span>{error.message}</span>
          {error.stale && onRefresh && <Button onClick={onRefresh}>Refresh</Button>}
        </div>
      )}

      <div className="mt-3 flex flex-wrap justify-end">
        <Button
          variant="primary"
          disabled={!!missing || decide.isPending}
          aria-describedby={error ? errorId : undefined}
          onClick={submit}
        >
          {decide.isPending ? 'Saving…' : current.submit}
        </Button>
      </div>
    </section>
  )
}

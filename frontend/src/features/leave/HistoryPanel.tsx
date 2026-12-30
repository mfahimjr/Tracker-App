import type { LeaveHistoryEntry } from '../../api/leaves'
import { LEAVE_ACTIONS } from '../../lib/constants'
import { fmtDate, fmtIsoTime, isoDay } from '../../lib/format'

type LeaveAction = (typeof LEAVE_ACTIONS)[number]

const isLeaveAction = (a: string): a is LeaveAction => (LEAVE_ACTIONS as readonly string[]).includes(a)

// Known actions show their LEAVE_ACTIONS label; an unknown value still shows as text rather than vanishing.
const actionLabel = (a: string) => (isLeaveAction(a) ? a : a || 'Unknown action')

// The API sends UTC; show it in the display timezone used across the app.
const fmtStamp = (iso: string) => `${fmtDate(isoDay(iso))}, ${fmtIsoTime(iso)}`

// Approval_History side panel (spec 14.15). Entries keep the API's chronological order, oldest first.
export function HistoryPanel({ history, className = '' }: { history: LeaveHistoryEntry[]; className?: string }) {
  return (
    <aside aria-labelledby="leave-history-heading" className={className}>
      <h3 id="leave-history-heading" className="mb-2 text-sm font-semibold">Approval history</h3>
      {history.length === 0 ? (
        <p className="text-sm text-mu">No history recorded for this application yet.</p>
      ) : (
        <ol className="flex flex-col gap-2 border-l-2 border-bd pl-3">
          {history.map((h, i) => (
            <li key={i} className="text-sm">
              <b>{actionLabel(h.action)}</b> by {h.by ?? 'Unknown user'}
              {h.at && (
                <time dateTime={h.at} className="block text-xs text-mu">{fmtStamp(h.at)}</time>
              )}
              {h.note && <p className="text-mu break-words">“{h.note}”</p>}
            </li>
          ))}
        </ol>
      )}
    </aside>
  )
}

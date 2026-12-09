import { useId, useState } from 'react'
import { Button, Modal } from '../../components/ui'
import type { LeaveDto } from '../../api/leaves'
import { PERIOD_LABEL, dateRange } from './meta'

const CONTROL =
  'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx transition focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

// Confirmation step before POST /leaves/{id}/cancel (spec 14.18). The optional note goes
// into the Cancelled Approval_History entry (spec 4.4). Nothing is sent until "Cancel leave".
export function CancelLeaveDialog({
  leave,
  busy = false,
  onConfirm,
  onClose,
}: {
  leave: LeaveDto
  busy?: boolean
  onConfirm: (note?: string) => void
  onClose: () => void
}) {
  const [note, setNote] = useState('')
  const noteId = useId()
  const summaryId = useId()
  return (
    <Modal title="Cancel leave application" onClose={onClose}>
      <p id={summaryId} className="mb-3 text-sm">
        Cancel {leave.employee ? `${leave.employee.name}’s ` : ''}
        <b>{leave.type}</b> leave for <b>{dateRange(leave.from, leave.to)}</b> ({PERIOD_LABEL[leave.period]}, {leave.days} day(s))?
        {leave.status === 'Approved' && ' It is already approved; the days return to the balance.'}
      </p>
      <label htmlFor={noteId} className="text-sm font-medium">Note (optional)</label>
      <textarea
        id={noteId}
        rows={3}
        maxLength={1000}
        value={note}
        onChange={(e) => setNote(e.target.value)}
        aria-describedby={summaryId}
        className={CONTROL}
      />
      <div className="mt-4 flex flex-wrap justify-end gap-2">
        <Button autoFocus onClick={onClose} disabled={busy}>Keep</Button>
        <Button variant="danger" disabled={busy} onClick={() => onConfirm(note.trim() || undefined)}>
          {busy ? 'Cancelling…' : 'Cancel leave'}
        </Button>
      </div>
    </Modal>
  )
}

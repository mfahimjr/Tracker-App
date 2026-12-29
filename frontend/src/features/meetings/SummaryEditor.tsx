import { useState } from 'react'
import type { MeetingDto, MeetingInput } from '../../api/meetings'
import { Button } from '../../components/ui'
import { SafeText } from '../assistant/SafeText'

interface Props {
  meeting: MeetingDto
  canEdit: boolean
  aiOn: boolean
  onSave: (input: MeetingInput) => Promise<void>
  onSummarise: () => void
}

// Requirements 8.5, 8.7 and 8.10: progress and failure of the AI summary, and an editable copy of it.
// The transcript is a separate field and is never changed by summarising.
export function SummaryEditor({ meeting, canEdit, aiOn, onSave, onSummarise }: Props) {
  const [editing, setEditing] = useState(false)
  const [summary, setSummary] = useState(meeting.summary ?? '')
  const [decisions, setDecisions] = useState((meeting.decisions ?? []).join('\n'))
  const [busy, setBusy] = useState(false)
  const working = meeting.summary_status === 'queued' || meeting.summary_status === 'running'

  async function save() {
    setBusy(true)
    try {
      await onSave({ summary: summary.trim() || null, decisions: decisions.split('\n').map((d) => d.trim()).filter(Boolean) })
      setEditing(false)
    } finally {
      setBusy(false)
    }
  }

  return (
    <section aria-label="Summary">
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold">Summary</h3>
        <div className="flex gap-2">
          {canEdit && aiOn && meeting.has_transcript && !working && (
            <Button onClick={onSummarise}>{meeting.summary ? 'Summarise again' : 'Summarise with AI'}</Button>
          )}
          {canEdit && !editing && !working && <Button variant="ghost" onClick={() => {
            setSummary(meeting.summary ?? '')
            setDecisions((meeting.decisions ?? []).join('\n'))
            setEditing(true)
          }}>Edit</Button>}
        </div>
      </div>

      {working && <p role="status" className="rounded-lg bg-info/10 px-3 py-2 text-sm text-info">Preparing the summary… this can take a minute.</p>}
      {meeting.summary_status === 'failed' && (
        <p role="alert" className="mb-2 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
          {meeting.summary_error ?? 'The summary failed.'} The transcript is kept.
          {canEdit && aiOn && <Button variant="ghost" onClick={onSummarise}>Retry</Button>}
        </p>
      )}

      {editing ? (
        <div className="flex flex-col gap-2">
          <label className="text-xs font-medium text-mu">
            Summary
            <textarea rows={5} value={summary} maxLength={20000} onChange={(e) => setSummary(e.target.value)} className="mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-sm text-tx" />
          </label>
          <label className="text-xs font-medium text-mu">
            Decisions, one per line
            <textarea rows={3} value={decisions} onChange={(e) => setDecisions(e.target.value)} className="mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-sm text-tx" />
          </label>
          <div className="flex justify-end gap-2">
            <Button onClick={() => setEditing(false)}>Cancel</Button>
            <Button variant="primary" disabled={busy} onClick={() => void save()}>Save summary</Button>
          </div>
        </div>
      ) : meeting.summary ? (
        <div className="text-sm">
          <SafeText text={meeting.summary} />
          {meeting.decisions.length > 0 && (
            <>
              <h4 className="mt-3 text-xs font-semibold text-mu uppercase">Decisions</h4>
              <ul className="list-disc pl-5">{meeting.decisions.map((d, i) => <li key={i}>{d}</li>)}</ul>
            </>
          )}
          {meeting.summary_status === 'done' && (
            <p className="mt-2 text-[10px] tracking-wide text-mu uppercase">{meeting.summary_demo ? 'Demo output' : 'AI generated · edit it if anything is wrong'}</p>
          )}
        </div>
      ) : (
        !working && <p className="text-sm text-mu">{meeting.has_transcript ? 'No summary yet.' : 'Paste the transcript below to get a summary.'}</p>
      )}
    </section>
  )
}

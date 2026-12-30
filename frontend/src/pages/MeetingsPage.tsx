import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import type { MeetingDto } from '../api/meetings'
import { Badge, Button, Card, EmptyState, ErrorState, Modal, Skeleton } from '../components/ui'
import { TabPanel, TabSwitcher } from '../components/TabSwitcher'
import { ProposalCard } from '../features/assistant/ProposalCard'
import { MeetingForm } from '../features/meetings/MeetingForm'
import { SummaryEditor } from '../features/meetings/SummaryEditor'
import { useFeedback } from '../feedback/useFeedback'
import { useAiStatus, useDeleteMeeting, useMeeting, useMeetings, useSaveMeeting, useSummariseMeeting } from '../hooks/useAi'
import { useTabParam } from '../hooks/useTabParam'
import { fmtDisplayDateTime } from '../lib/displayTime'

const TABS = [
  { key: 'upcoming', label: 'Upcoming' },
  { key: 'past', label: 'Past' },
] as const
type TabKey = (typeof TABS)[number]['key']

function when(m: MeetingDto) {
  if (!m.starts_at) return 'No time set'
  return fmtDisplayDateTime(m.starts_at) + (m.ends_at ? ` to ${fmtDisplayDateTime(m.ends_at).split(', ').pop()}` : '')
}

function TranscriptEditor({ meeting, onSave }: { meeting: MeetingDto; onSave: (text: string | null) => Promise<void> }) {
  const [text, setText] = useState(meeting.transcript ?? '')
  const [busy, setBusy] = useState(false)
  const changed = text !== (meeting.transcript ?? '')

  return (
    <section aria-label="Transcript">
      <h3 className="mb-1 text-sm font-semibold">Transcript</h3>
      <p className="mb-1 text-xs text-mu">Paste the meeting notes or transcript, up to 100,000 characters. Summarising never changes it.</p>
      <textarea
        aria-label="Transcript text"
        rows={8}
        maxLength={100_000}
        value={text}
        onChange={(e) => setText(e.target.value)}
        className="w-full rounded-lg border border-bd bg-card px-3 py-2 font-mono text-xs text-tx"
      />
      <div className="mt-1 flex items-center justify-between text-xs text-mu">
        <span>{text.length.toLocaleString()} / 100,000</span>
        <Button disabled={!changed || busy} onClick={async () => {
          setBusy(true)
          try {
            await onSave(text.trim() || null)
          } finally {
            setBusy(false)
          }
        }}>Save transcript</Button>
      </div>
    </section>
  )
}

function MeetingDetail({ id, onEdit, onClose }: { id: number; onEdit: (m: MeetingDto) => void; onClose: () => void }) {
  const ai = useAiStatus()
  const meeting = useMeeting(id)
  const save = useSaveMeeting()
  const summarise = useSummariseMeeting()
  const remove = useDeleteMeeting()
  const { confirm } = useFeedback()

  return (
    <Modal title={meeting.data?.title ?? 'Meeting'} onClose={onClose} wide>
      {meeting.isPending && <Skeleton className="h-48" />}
      {meeting.isError && <ErrorState message="This meeting could not be loaded." onRetry={() => void meeting.refetch()} />}
      {meeting.data && (() => {
        const m = meeting.data
        const open = (m.proposals ?? []).filter((p) => p.status === 'open' || p.status === 'confirmed')
        return (
          <div className="flex flex-col gap-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <p>{when(m)}{m.location ? ` · ${m.location}` : ''}</p>
                <p className="text-mu">
                  {m.project ? <>Project <Link to={`/projects/${m.project.id}`} className="text-ac hover:underline">{m.project.name}</Link> · </> : null}
                  Organised by {m.creator?.name ?? '-'}
                </p>
                {(m.attendees?.length ?? 0) > 0 && <p className="text-mu">With {m.attendees!.map((a) => a.name).join(', ')}</p>}
              </div>
              {m.can.update && (
                <div className="flex gap-1">
                  <Button onClick={() => onEdit(m)}>Edit</Button>
                  <Button variant="danger" onClick={async () => {
                    if (await confirm(`Delete the meeting "${m.title}"? Its transcript and summary are deleted too.`)) remove.mutate(m.id, { onSuccess: onClose })
                  }}>Delete</Button>
                </div>
              )}
            </div>
            {m.agenda && <section><h3 className="mb-1 text-sm font-semibold">Agenda</h3><p className="whitespace-pre-line">{m.agenda}</p></section>}

            <SummaryEditor
              key={m.updated_at}
              meeting={m}
              canEdit={m.can.update}
              aiOn={ai.enabled}
              onSave={async (input) => { await save.mutateAsync({ id: m.id, input }) }}
              onSummarise={() => summarise.mutate(m.id)}
            />

            {open.length > 0 && (
              <section aria-label="Suggested action items">
                <h3 className="mb-1 text-sm font-semibold">Suggested action items</h3>
                <p className="mb-2 text-xs text-mu">Nothing is created until you confirm each one.</p>
                <div className="grid gap-2 sm:grid-cols-2">
                  {open.map((p) => <ProposalCard key={p.id} proposal={p} />)}
                </div>
              </section>
            )}

            {m.can.update ? (
              <TranscriptEditor key={m.id} meeting={m} onSave={async (transcript) => { await save.mutateAsync({ id: m.id, input: { transcript } }) }} />
            ) : (
              m.has_transcript && <section><h3 className="mb-1 text-sm font-semibold">Transcript</h3><p className="max-h-60 overflow-auto font-mono text-xs whitespace-pre-wrap">{m.transcript}</p></section>
            )}
          </div>
        )
      })()}
    </Modal>
  )
}

// tracker-2-phase4-ai, requirements 8.1 to 8.10. ?new=1 opens the form and ?meeting=<id> a meeting.
export default function MeetingsPage() {
  const [params, setParams] = useSearchParams()
  const [tab, setTab] = useTabParam(TABS.map((t) => t.key), 'upcoming' as TabKey)
  const [page, setPage] = useState(1)
  const meetings = useMeetings(tab, page)
  const save = useSaveMeeting()
  const [form, setForm] = useState<MeetingDto | 'new' | null>(() => (params.get('new') ? 'new' : null))
  const openId = Number(params.get('meeting')) || null

  const setOpen = (id: number | null) => {
    const next = new URLSearchParams(params)
    next.delete('new')
    if (id) next.set('meeting', String(id))
    else next.delete('meeting')
    setParams(next)
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <TabSwitcher id="meetings" label="Meetings" tabs={TABS.map((t) => ({ key: t.key, label: t.label }))} selected={tab} onSelect={(k) => { setTab(k); setPage(1) }} />
        <Button variant="primary" onClick={() => setForm('new')}>+ New meeting</Button>
      </div>

      <TabPanel tabsId="meetings" tabKey={tab}>
      <Card>
        {meetings.isPending && <Skeleton className="h-40" />}
        {meetings.isError && <ErrorState message="Meetings could not be loaded." onRetry={() => void meetings.refetch()} />}
        {meetings.data && meetings.data.data.length === 0 && (
          <EmptyState title={tab === 'upcoming' ? 'No upcoming meetings' : 'No past meetings'} message="Meetings you organise or attend show here and on the Calendar." />
        )}
        <ul className="flex flex-col divide-y divide-bd">
          {meetings.data?.data.map((m) => (
            <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
              <div className="min-w-0">
                <button type="button" onClick={() => setOpen(m.id)} className="cursor-pointer text-left font-medium hover:text-ac hover:underline">{m.title}</button>
                <p className="text-xs text-mu">{when(m)}{m.project ? ` · ${m.project.name}` : ''}</p>
              </div>
              <div className="flex gap-1">
                {m.summary && <Badge tone="success">Summary</Badge>}
                {m.summary_status === 'failed' && <Badge tone="danger">Summary failed</Badge>}
                {m.status === 'completed' && <Badge>Completed</Badge>}
              </div>
            </li>
          ))}
        </ul>
        {meetings.data?.meta && meetings.data.meta.last_page > 1 && (
          <div className="mt-3 flex items-center justify-end gap-2 text-sm">
            <Button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span>Page {meetings.data.meta.current_page} of {meetings.data.meta.last_page}</span>
            <Button disabled={page >= meetings.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </div>
        )}
      </Card>
      </TabPanel>

      {form && (
        <MeetingForm
          meeting={form === 'new' ? undefined : form}
          onClose={() => setForm(null)}
          onSubmit={async (input) => {
            const saved = await save.mutateAsync({ id: form === 'new' ? undefined : form.id, input })
            setForm(null)
            setOpen(saved.id)
          }}
        />
      )}
      {openId && !form && <MeetingDetail id={openId} onEdit={setForm} onClose={() => setOpen(null)} />}
    </>
  )
}

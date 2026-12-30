import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Pin, PinOff, Search } from 'lucide-react'
import type { AnnouncementDto, AnnouncementStatus } from '../../api/announcements'
import { FormDialog, type FieldDef, type FormValues } from '../../components/FormDialog'
import { Badge, Button, Card, ErrorState, Skeleton } from '../../components/ui'
import { fmtDate, isoDay, today } from '../../lib/format'
import { useMe } from '../../store/useMe'
import { useFeedback } from '../../feedback/useFeedback'
import { useDebounced } from '../../hooks/useDebounced'
import {
  useAnnouncements,
  useDeleteAnnouncement,
  useModerateAnnouncement,
  usePinAnnouncement,
  usePostAnnouncement,
} from '../../hooks/useAnnouncements'

const FIELDS: FieldDef[] = [
  { key: 'title', label: 'Title' },
  { key: 'body', label: 'Message', type: 'area' },
  { key: 'publish_at', label: 'Publish from (optional)', type: 'date' },
]

const STATUS_TONE: Record<AnnouncementStatus, 'success' | 'warning' | 'danger'> = {
  Approved: 'success',
  Pending: 'warning',
  Rejected: 'danger',
}

// Master prompt section 7: anyone submits, CEO or Admin approve, reject and pin.
export function AnnouncementsPanel() {
  const [urlParams] = useSearchParams()
  const me = useMe()
  const { confirm, toast } = useFeedback()
  const [search, setSearch] = useState('')
  // ?announcements=<status> from a notification applies that filter (phase 2 completion 27.7).
  const [status, setStatus] = useState<AnnouncementStatus | ''>(() => {
    const raw = urlParams.get('announcements')
    return raw === 'Pending' || raw === 'Approved' || raw === 'Rejected' ? raw : ''
  })
  const [page, setPage] = useState(1)
  const [posting, setPosting] = useState(false)

  const debounced = useDebounced(search.trim())
  const list = useAnnouncements({ search: debounced || undefined, status: status || undefined, page, per_page: 5 })
  const post = usePostAnnouncement()
  const moderate = useModerateAnnouncement()
  const pin = usePinAnnouncement()
  const remove = useDeleteAnnouncement()

  async function submit(values: FormValues) {
    const title = String(values.title ?? '').trim()
    const body = String(values.body ?? '').trim()
    if (!title) return 'Enter a title.'
    if (!body) return 'Enter a message.'
    const created = await post.mutateAsync({ title, body, publish_at: String(values.publish_at ?? '') || null })
    toast(created.status === 'Pending' ? 'Your announcement will go live after an admin approves it.' : 'Announcement posted.')
    setPosting(false)
  }

  async function del(a: AnnouncementDto) {
    if (await confirm(`Delete “${a.title}”?`)) remove.mutate(a.id)
  }

  const rows = list.data?.data ?? []
  const meta = list.data?.meta

  return (
    <Card>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-base font-semibold">Announcements</h3>
        <Button variant="primary" onClick={() => setPosting(true)}>+ Announce</Button>
      </div>
      <div className="mb-3 flex flex-wrap gap-2">
        <label className="relative min-w-48 flex-1">
          <span className="sr-only">Search announcements</span>
          <Search className="pointer-events-none absolute top-2 left-2.5 size-4 text-mu" aria-hidden="true" />
          <input
            type="search"
            placeholder="Search announcements"
            value={search}
            onChange={(e) => { setSearch(e.target.value); setPage(1) }}
            className="w-full rounded-lg border border-bd bg-card py-1.5 pr-3 pl-8 text-sm"
          />
        </label>
        {me.isManager && (
          <select
            aria-label="Filter announcements by status"
            value={status}
            onChange={(e) => { setStatus(e.target.value as AnnouncementStatus | ''); setPage(1) }}
            className="rounded-lg border border-bd bg-card px-2 py-1.5 text-sm"
          >
            <option value="">All statuses</option>
            <option>Pending</option>
            <option>Approved</option>
            <option>Rejected</option>
          </select>
        )}
      </div>

      {list.isError && <ErrorState title="Could not load announcements" onRetry={() => list.refetch()} />}
      {list.isPending && <Skeleton className="h-20 w-full" />}
      {list.data && rows.length === 0 && <p className="text-mu">No announcements.</p>}
      {rows.map((a) => {
        const scheduled = a.status === 'Approved' && a.publish_at !== null && a.publish_at > today()
        return (
          <div key={a.id} className="mb-2.5 rounded-xl border border-bd bg-bg/60 px-4 py-3">
            <div className="flex flex-wrap items-center gap-2">
              {a.pinned && <Pin className="size-4 text-ac" aria-label="Pinned" />}
              <b className="font-semibold">{a.title}</b>
              {a.status !== 'Approved' && (
                <Badge tone={STATUS_TONE[a.status]}>{a.status === 'Pending' ? 'Pending approval' : 'Rejected'}</Badge>
              )}
              {scheduled && <Badge tone="info">Scheduled {fmtDate(a.publish_at)}</Badge>}
            </div>
            <div className="mt-0.5 text-sm whitespace-pre-line">{a.body}</div>
            <div className="mt-1 text-xs text-mu">
              by {a.author?.name ?? 'unknown'}{a.created_at ? ` · ${fmtDate(isoDay(a.created_at))}` : ''}
            </div>
            <div className="mt-1 flex flex-wrap gap-1">
              {a.can.moderate && a.status === 'Pending' && (
                <>
                  <Button variant="ghost" onClick={() => moderate.mutate({ id: a.id, action: 'approve' }, { onSuccess: () => toast('Announcement approved.') })}>Approve</Button>
                  <Button variant="danger" onClick={() => moderate.mutate({ id: a.id, action: 'reject' }, { onSuccess: () => toast('Announcement rejected.') })}>Reject</Button>
                </>
              )}
              {a.can.moderate && a.status === 'Approved' && (
                <Button variant="ghost" onClick={() => pin.mutate({ id: a.id, pinned: !a.pinned })}>
                  {a.pinned ? <><PinOff className="mr-1 inline size-3.5" aria-hidden="true" />Unpin</> : <><Pin className="mr-1 inline size-3.5" aria-hidden="true" />Pin</>}
                </Button>
              )}
              {a.can.update && <Button variant="danger" onClick={() => void del(a)}>Delete</Button>}
            </div>
          </div>
        )
      })}
      {meta && meta.last_page > 1 && (
        <div className="mt-2 flex items-center justify-end gap-2 text-sm">
          <Button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
          <span className="text-mu">Page {meta.current_page} of {meta.last_page}</span>
          <Button disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
        </div>
      )}
      <p className="text-xs text-mu">Anyone can post. Announcements go live after an admin approves them.</p>

      {posting && (
        <FormDialog title="New announcement" fields={FIELDS} submitLabel="Post" onSubmit={submit} onClose={() => setPosting(false)} />
      )}
    </Card>
  )
}

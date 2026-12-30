import { useSearchParams } from 'react-router-dom'
import { Button, Card, EmptyState, ErrorState, Skeleton } from '../components/ui'
import { NotificationItem } from '../features/notifications/NotificationItem'
import { useMarkAllRead, useNotifications, useUnreadCount } from '../hooks/useNotifications'
import { NOTIFICATION_CATEGORIES, type NotificationCategory } from '../lib/constants'
import { useMe } from '../store/useMe'

// Phase 2 completion 16.5, 16.6. Filters live in the URL.
export default function NotificationsPage() {
  const me = useMe()
  const [params, setParams] = useSearchParams()
  const filter = params.get('filter') === 'unread' ? 'unread' : 'all'
  const categories = NOTIFICATION_CATEGORIES.filter((c) => !c.managersOnly || me.isManager)
  const rawCategory = params.get('category')
  const category = (categories.find((c) => c.value === rawCategory)?.value ?? '') as NotificationCategory | ''
  const page = Math.max(1, Number(params.get('page')) || 1)

  const list = useNotifications({ filter, category, page, per_page: 20 })
  const unread = useUnreadCount()
  const markAll = useMarkAllRead()

  function set(change: Record<string, string>) {
    const next = new URLSearchParams(params)
    for (const [k, v] of Object.entries(change)) {
      if (v) next.set(k, v)
      else next.delete(k)
    }
    if (!('page' in change)) next.delete('page')
    setParams(next, { replace: true })
  }

  const meta = list.data?.meta

  return (
    <>
      <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
        <p className="text-sm text-mu">Leave decisions, reminders, deadlines, announcements{me.isManager ? ' and attendance reviews' : ''} that concern you.</p>
        <Button variant="primary" disabled={!unread.data || markAll.isPending} onClick={() => markAll.mutate(category || undefined)}>
          Mark all as read
        </Button>
      </div>

      <Card>
        <div className="mb-3 flex flex-wrap items-center gap-2">
          <div role="group" aria-label="Read state" className="flex gap-1.5">
            {(['all', 'unread'] as const).map((f) => (
              <Button key={f} variant={filter === f ? 'primary' : 'default'} aria-pressed={filter === f} onClick={() => set({ filter: f === 'all' ? '' : f })}>
                {f === 'all' ? 'All' : `Unread${unread.data ? ` (${unread.data})` : ''}`}
              </Button>
            ))}
          </div>
          <label htmlFor="n-category" className="sr-only">Category</label>
          <select
            id="n-category"
            value={category}
            onChange={(e) => set({ category: e.target.value })}
            className="rounded-lg border border-bd bg-card px-2.5 py-2 text-sm"
          >
            <option value="">All categories</option>
            {categories.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
          </select>
        </div>

        {list.isPending && (
          <div className="space-y-2" aria-busy="true">
            {[0, 1, 2, 3].map((k) => <Skeleton key={k} className="h-16" />)}
          </div>
        )}
        {list.isError && <ErrorState message="Could not load notifications." onRetry={() => list.refetch()} />}
        {list.data?.data.length === 0 && (
          <EmptyState
            title={filter === 'unread' ? 'No unread notifications' : 'No notifications'}
            message={category ? 'Nothing in this category yet.' : 'New leave decisions, reminders and deadlines will appear here.'}
          />
        )}
        {list.data && list.data.data.length > 0 && (
          <ul className="-mx-5 border-t border-bd">
            {list.data.data.map((n) => <NotificationItem key={n.id} n={n} showMarkRead />)}
          </ul>
        )}
        {meta && meta.last_page > 1 && (
          <div className="mt-3 flex items-center justify-end gap-2 text-sm">
            <Button disabled={page <= 1} onClick={() => set({ page: String(page - 1) })}>Previous</Button>
            <span className="text-mu">Page {page} of {meta.last_page}</span>
            <Button disabled={page >= meta.last_page} onClick={() => set({ page: String(page + 1) })}>Next</Button>
          </div>
        )}
      </Card>
    </>
  )
}

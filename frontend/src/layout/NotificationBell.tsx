import { Bell } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { Button, ErrorState, Skeleton } from '../components/ui'
import { NotificationItem } from '../features/notifications/NotificationItem'
import { countLabel } from '../features/notifications/countLabel'
import { useMarkAllRead, useNotifications, useUnreadCount } from '../hooks/useNotifications'

// Phase 2 completion 16.1 to 16.4: unread count, the 8 newest, mark all read, Escape returns focus.
export function NotificationBell() {
  const [open, setOpen] = useState(false)
  const unread = useUnreadCount()
  const list = useNotifications({ per_page: 8 }, open)
  const markAll = useMarkAllRead()
  const rootRef = useRef<HTMLDivElement>(null)
  const buttonRef = useRef<HTMLButtonElement>(null)
  const count = unread.data ?? 0

  useEffect(() => {
    if (!open) return
    const onPointer = (e: MouseEvent) => {
      if (!rootRef.current?.contains(e.target as Node)) setOpen(false)
    }
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setOpen(false)
        buttonRef.current?.focus()
      }
    }
    document.addEventListener('mousedown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  return (
    <div ref={rootRef} className="relative">
      <button
        ref={buttonRef}
        type="button"
        aria-haspopup="true"
        aria-expanded={open}
        aria-label={count === 0 ? 'Notifications, none unread' : `Notifications, ${count} unread`}
        onClick={() => setOpen((v) => !v)}
        className="relative grid size-9 place-items-center rounded-lg border border-bd bg-card hover:bg-acs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac"
      >
        <Bell className="size-4.5" aria-hidden="true" />
        {count > 0 && (
          <span aria-hidden="true" className="absolute -top-1.5 -right-1.5 min-w-5 rounded-full bg-danger px-1 text-center text-[10px] leading-5 font-bold text-white">
            {countLabel(count)}
          </span>
        )}
      </button>
      {open && (
        <div role="dialog" aria-label="Notifications" className="absolute right-0 z-30 mt-2 w-[min(22rem,calc(100vw-2rem))] rounded-xl border border-bd bg-card shadow-pop">
          <div className="flex items-center justify-between gap-2 border-b border-bd px-3 py-2">
            <h2 className="text-sm font-semibold">Notifications</h2>
            <Button variant="ghost" disabled={count === 0 || markAll.isPending} onClick={() => markAll.mutate(undefined)}>Mark all as read</Button>
          </div>
          <div className="max-h-96 overflow-auto">
            {list.isPending && (
              <div className="space-y-2 p-3">
                {[0, 1, 2].map((k) => <Skeleton key={k} className="h-12" />)}
              </div>
            )}
            {list.isError && <div className="p-3"><ErrorState message="Could not load notifications." onRetry={() => list.refetch()} /></div>}
            {list.data?.data.length === 0 && <p className="p-4 text-center text-sm text-mu">You are all caught up.</p>}
            {list.data && list.data.data.length > 0 && (
              <ul>{list.data.data.map((n) => <NotificationItem key={n.id} n={n} onOpen={() => setOpen(false)} />)}</ul>
            )}
          </div>
          <div className="border-t border-bd px-3 py-2 text-right">
            <Link to="/notifications" onClick={() => setOpen(false)} className="text-sm font-medium text-ac hover:underline">View all notifications</Link>
          </div>
        </div>
      )}
    </div>
  )
}

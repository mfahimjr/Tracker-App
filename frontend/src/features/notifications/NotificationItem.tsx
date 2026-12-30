import { useNavigate } from 'react-router-dom'
import { relatedPath, type AppNotification } from '../../api/notifications'
import { NOTIFICATION_CATEGORIES } from '../../lib/constants'
import { fmtDisplayDateTime } from '../../lib/displayTime'
import { useMarkRead } from '../../hooks/useNotifications'

const CATEGORY_LABEL = Object.fromEntries(NOTIFICATION_CATEGORIES.map((c) => [c.value, c.label])) as Record<string, string>

// One notification. Unread items carry a dot and the word "Unread", not colour alone (phase 2 completion 16.7).
export function NotificationItem({ n, onOpen, showMarkRead = false }: { n: AppNotification; onOpen?: () => void; showMarkRead?: boolean }) {
  const navigate = useNavigate()
  const markRead = useMarkRead()

  function open() {
    if (!n.read) markRead.mutate(n.id)
    if (n.related) {
      onOpen?.()
      navigate(relatedPath(n.related))
    }
  }

  return (
    <li className={`flex items-start gap-3 border-b border-bd px-3 py-2.5 last:border-b-0 ${n.read ? '' : 'bg-acs/60'}`}>
      <span aria-hidden="true" className={`mt-1.5 size-2 shrink-0 rounded-full ${n.read ? 'bg-transparent' : 'bg-ac'}`} />
      <div className="min-w-0 flex-1">
        <button type="button" onClick={open} disabled={!n.related && n.read} className="block w-full cursor-pointer text-left disabled:cursor-default">
          <span className="text-xs font-medium text-mu">
            {CATEGORY_LABEL[n.category] ?? 'Notification'}
            {!n.read && <span className="ml-1.5 font-semibold text-ac">· Unread</span>}
          </span>
          <span className="block text-sm font-semibold">{n.title}</span>
          <span className="block text-sm text-mu">{n.description}</span>
          <span className="block text-xs text-mu">{fmtDisplayDateTime(n.created_at)}</span>
        </button>
      </div>
      {showMarkRead && !n.read && (
        <button type="button" onClick={() => markRead.mutate(n.id)} className="shrink-0 cursor-pointer rounded px-1.5 py-1 text-xs font-medium text-ac hover:underline">
          Mark read
        </button>
      )}
    </li>
  )
}

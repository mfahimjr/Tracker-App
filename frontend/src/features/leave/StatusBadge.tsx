import type { ReactNode } from 'react'
import { CheckCircle2, CircleHelp, CircleSlash, Clock, XCircle } from 'lucide-react'
import { Badge } from '../../components/ui'
import { LEAVE_STATUSES } from '../../lib/constants'

type KnownStatus = (typeof LEAVE_STATUSES)[number]
type Tone = 'success' | 'warning' | 'danger' | 'neutral'

// Icon plus text label, so a status never depends on colour alone (spec 14.11).
const STATUS_BADGE: Record<KnownStatus, { tone: Tone; icon: ReactNode }> = {
  Pending: { tone: 'warning', icon: <Clock className="size-3" aria-hidden="true" /> },
  Approved: { tone: 'success', icon: <CheckCircle2 className="size-3" aria-hidden="true" /> },
  Rejected: { tone: 'danger', icon: <XCircle className="size-3" aria-hidden="true" /> },
  Cancelled: { tone: 'neutral', icon: <CircleSlash className="size-3" aria-hidden="true" /> },
}

const isKnownStatus = (s: string): s is KnownStatus => (LEAVE_STATUSES as readonly string[]).includes(s)

// An unknown value from the API still shows as neutral text rather than vanishing or crashing.
export function StatusBadge({ status }: { status: string }) {
  if (!isKnownStatus(status)) {
    return <Badge icon={<CircleHelp className="size-3" aria-hidden="true" />}>{status || 'Unknown status'}</Badge>
  }
  const meta = STATUS_BADGE[status]
  return <Badge tone={meta.tone} icon={meta.icon}>{status}</Badge>
}

import { AlertTriangle, CheckCircle2, CircleDashed, Clock, Send, XCircle } from 'lucide-react'
import { Badge } from '../../components/ui'
import type { Invoice } from '../../api/finance'

// Status with an icon and text, not colour alone.
const META = {
  Draft: { tone: 'neutral', Icon: CircleDashed },
  Sent: { tone: 'info', Icon: Send },
  'Partially paid': { tone: 'warning', Icon: Clock },
  Paid: { tone: 'success', Icon: CheckCircle2 },
  Cancelled: { tone: 'neutral', Icon: XCircle },
  Overdue: { tone: 'danger', Icon: AlertTriangle },
} as const

export function InvoiceStatusBadge({ status }: { status: Invoice['display_status'] }) {
  const { tone, Icon } = META[status]
  return (
    <Badge tone={tone} icon={<Icon className="size-3" aria-hidden="true" />}>
      {status}
    </Badge>
  )
}

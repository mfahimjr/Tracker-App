import { Badge } from '../../components/ui'
import type { AlertSeverity } from '../../api/integrations'
import { SEVERITY } from './severity'

export function AlertBadge({ severity }: { severity: AlertSeverity }) {
  const s = SEVERITY[severity]
  const Icon = s.icon
  return <Badge tone={s.tone} icon={<Icon className="size-3" />}>{s.label}</Badge>
}

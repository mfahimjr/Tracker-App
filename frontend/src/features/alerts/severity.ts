import { AlertOctagon, AlertTriangle, Eye, Info } from 'lucide-react'
import type { AlertSeverity } from '../../api/integrations'

// Severity always has text and an icon, never colour alone (tracker-2-phase4-integrations 5.1).
export const SEVERITY: Record<AlertSeverity, { label: string; tone: 'danger' | 'warning' | 'info' | 'neutral'; icon: typeof Info }> = {
  danger: { label: 'Danger', tone: 'danger', icon: AlertOctagon },
  warning: { label: 'Warning', tone: 'warning', icon: AlertTriangle },
  watch: { label: 'Watch', tone: 'info', icon: Eye },
  info: { label: 'Notice', tone: 'neutral', icon: Info },
}

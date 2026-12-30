import { useState } from 'react'
import { AlertTriangle } from 'lucide-react'
import { useAlertsForState } from '../../hooks/useIntegrations'
import { SEVERITY } from './severity'
import { AlertDetail } from './AlertsCard'

// tracker-2-phase4-integrations 5.2: an active warning or danger for the chosen work location's state.
// It informs only and never blocks clock-in.
export function AlertBanner({ state }: { state: string | null | undefined }) {
  const alerts = useAlertsForState(state)
  const [open, setOpen] = useState(false)
  const serious = (alerts.data?.data ?? []).filter((a) => a.severity === 'warning' || a.severity === 'danger')
  if (!state || serious.length === 0) return null
  const top = serious[0]

  return (
    <div role="status" className={`mb-3 flex flex-wrap items-center gap-2 rounded-lg px-3 py-2 text-sm ${top.severity === 'danger' ? 'bg-danger/10 text-danger' : 'bg-warning/10 text-warning'}`}>
      <AlertTriangle className="size-4 shrink-0" aria-hidden="true" />
      <span className="min-w-0 flex-1">
        <b>{SEVERITY[top.severity].label}</b> for {state}: {top.title}
        {top.demo && ' (demo data)'}
        {serious.length > 1 && ` and ${serious.length - 1} more`}
      </span>
      <button type="button" onClick={() => setOpen(true)} className="cursor-pointer font-medium underline">Details</button>
      {open && <AlertDetail alert={top} onClose={() => setOpen(false)} />}
    </div>
  )
}

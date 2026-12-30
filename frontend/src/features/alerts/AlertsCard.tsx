import { useSearchParams } from 'react-router-dom'
import type { AlertDto } from '../../api/integrations'
import { Button, Card, ErrorState, Modal, Skeleton } from '../../components/ui'
import { useAlert, useMyAlerts, useRefreshAlerts } from '../../hooks/useIntegrations'
import { fmtDisplayDateTime, fmtRelative } from '../../lib/displayTime'
import { useMe } from '../../store/useMe'
import { AlertBadge } from './AlertBadge'

const SOURCE_LABEL: Record<string, string> = {
  'met-datagovmy': 'MET Malaysia via data.gov.my',
  'flood-feed': 'Flood feed',
  'demo-weather': 'Demo data',
  'demo-flood': 'Demo data',
}

export function AlertDetail({ alert, onClose }: { alert: AlertDto; onClose: () => void }) {
  return (
    <Modal title={alert.title} onClose={onClose}>
      <div className="flex flex-col gap-2 text-sm">
        <div className="flex flex-wrap items-center gap-2">
          <AlertBadge severity={alert.severity} />
          {alert.demo && <span className="rounded bg-warning/15 px-1.5 py-0.5 text-xs font-semibold text-warning">Demo data</span>}
          {!alert.active && <span className="text-xs text-mu">No longer active</span>}
        </div>
        {/* Source text is plain and shown as text (requirement 3.5). */}
        {alert.body && <p className="whitespace-pre-line">{alert.body}</p>}
        <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
          <dt className="text-mu">Areas</dt><dd>{alert.areas.length ? alert.areas.join(', ') : 'Not stated'}</dd>
          <dt className="text-mu">Issued</dt><dd>{alert.issued_at ? fmtDisplayDateTime(alert.issued_at) : '-'}</dd>
          <dt className="text-mu">Until</dt><dd>{alert.expires_at ? fmtDisplayDateTime(alert.expires_at) : '-'}</dd>
          <dt className="text-mu">Source</dt>
          <dd>
            {SOURCE_LABEL[alert.source] ?? alert.source}
            {alert.source_url && <> · <a href={alert.source_url} target="_blank" rel="noopener noreferrer" className="text-ac hover:underline">Open source</a></>}
          </dd>
        </dl>
        <p className="text-xs text-mu">Alerts are advisory. Follow instructions from the authorities.</p>
      </div>
      <div className="mt-4 flex justify-end"><Button onClick={onClose}>Close</Button></div>
    </Modal>
  )
}

// tracker-2-phase4-integrations 5.1: active alerts for the user's areas, with source, issue time and Last updated.
// ?alert=<id> (from a notification) opens one.
export function AlertsCard() {
  const me = useMe()
  const alerts = useMyAlerts()
  const refresh = useRefreshAlerts()
  const [params, setParams] = useSearchParams()
  const openId = Number(params.get('alert')) || null
  const opened = useAlert(openId)
  const close = () => {
    const next = new URLSearchParams(params)
    next.delete('alert')
    setParams(next)
  }
  const open = (id: number) => {
    const next = new URLSearchParams(params)
    next.set('alert', String(id))
    setParams(next)
  }

  const meta = alerts.data?.meta
  const updated = [meta?.last_updated.weather, meta?.last_updated.flood].filter((t): t is string => Boolean(t)).sort().pop()
  const demo = meta && (meta.mode.weather === 'demo' || meta.mode.flood === 'demo')

  return (
    <Card>
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold">Alerts</h3>
        <div className="flex items-center gap-2 text-xs text-mu">
          {demo && <span className="rounded bg-warning/15 px-1.5 py-0.5 font-semibold text-warning">Demo data</span>}
          <span>Last updated {updated ? fmtRelative(updated) : 'never'}</span>
          {me.isManager && <Button variant="ghost" disabled={refresh.isPending} onClick={() => refresh.mutate(undefined)}>Refresh</Button>}
        </div>
      </div>
      {alerts.isPending && <Skeleton className="h-16" />}
      {alerts.isError && <ErrorState message="Alerts could not be loaded." onRetry={() => void alerts.refetch()} />}
      {alerts.data && meta?.states.length === 0 && (
        <p className="text-sm text-mu">Set your state in Profile, or clock in at a work location, to see alerts for your area.</p>
      )}
      {alerts.data && (meta?.states.length ?? 0) > 0 && alerts.data.data.length === 0 && <p className="text-sm text-mu">No active alerts.</p>}
      <ul className="flex flex-col gap-2">
        {alerts.data?.data.map((a) => (
          <li key={a.id}>
            <button type="button" onClick={() => open(a.id)} className="flex w-full cursor-pointer flex-col gap-0.5 rounded-lg border border-bd p-2 text-left text-sm hover:bg-acs">
              <span className="flex flex-wrap items-center gap-2"><AlertBadge severity={a.severity} /><span className="font-medium">{a.title}</span></span>
              <span className="text-xs text-mu">{a.areas.join(', ')} · {SOURCE_LABEL[a.source] ?? a.source} · issued {a.issued_at ? fmtRelative(a.issued_at) : '-'}</span>
            </button>
          </li>
        ))}
      </ul>
      {openId && opened.data && <AlertDetail alert={opened.data} onClose={close} />}
    </Card>
  )
}

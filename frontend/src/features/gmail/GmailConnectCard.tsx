import { useSearchParams } from 'react-router-dom'
import { Badge, Button, ErrorState, Skeleton } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { useConnectGmail, useDisconnectGmail, useGmailMessages, useGmailStatus } from '../../hooks/useIntegrations'
import { fmtRelative } from '../../lib/displayTime'

const RETURN_MESSAGE: Record<string, string> = {
  connected: 'Gmail connected.',
  denied: 'Gmail was not connected: access was not granted.',
  scope: 'Gmail was not connected: permission to send was not granted.',
  error: 'Gmail could not be connected. Try again.',
}

// tracker-2-phase4-integrations 6.8: connection status, the connected address, connect and disconnect, and
// the simulator label. Google sends the browser back here with ?gmail=<result>.
export function GmailConnectCard() {
  const status = useGmailStatus()
  const connect = useConnectGmail()
  const disconnect = useDisconnectGmail()
  const history = useGmailMessages(Boolean(status.data?.connected))
  const { confirm } = useFeedback()
  const [params] = useSearchParams()
  const returned = params.get('gmail')

  if (status.isPending) return <Skeleton className="h-24" />
  if (status.isError) return <ErrorState message="Gmail status could not be loaded." onRetry={() => void status.refetch()} />
  const s = status.data

  return (
    <div className="flex flex-col gap-4 text-sm">
      {returned && RETURN_MESSAGE[returned] && (
        <p role="status" className={`rounded-lg px-3 py-2 ${returned === 'connected' ? 'bg-success/10 text-success' : 'bg-danger/10 text-danger'}`}>{RETURN_MESSAGE[returned]}</p>
      )}
      <section>
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="text-sm font-semibold">Gmail</h3>
          {s.mode === 'simulator' && <Badge tone="warning">Simulator</Badge>}
          {s.connected && <Badge tone="success">Connected</Badge>}
          {s.status === 'needs_reconnect' && <Badge tone="danger">Needs reconnecting</Badge>}
        </div>
        <p className="mt-1 text-mu">
          {s.mode === 'simulator'
            ? 'Simulator mode: connecting uses a labelled demo account and emails are written to the server log, never delivered.'
            : 'Send emails from Tracker as yourself. Tracker asks only for permission to send, and never reads your inbox.'}
        </p>
        {s.email && <p className="mt-1">Connected as <b>{s.email}</b></p>}
        <div className="mt-2 flex gap-2">
          {!s.connected && (
            <Button variant="primary" disabled={connect.isPending} onClick={() => connect.mutate(undefined, {
              onSuccess: (r) => { if (r.url) window.location.assign(r.url) },
            })}>
              {s.status === 'needs_reconnect' ? 'Reconnect Gmail' : 'Connect Gmail'}
            </Button>
          )}
          {(s.connected || s.status) && (
            <Button variant="danger" disabled={disconnect.isPending} onClick={async () => {
              if (await confirm('Disconnect Gmail? Tracker will no longer send email as you.')) disconnect.mutate(undefined)
            }}>Disconnect</Button>
          )}
        </div>
        <p className="mt-1 text-xs text-mu">Up to {s.limits.per_minute} emails a minute and {s.limits.daily} a day.</p>
      </section>

      {s.connected && (
        <section>
          <h3 className="mb-1 text-sm font-semibold">Recently sent</h3>
          {history.data?.length === 0 && <p className="text-mu">Nothing sent yet.</p>}
          <ul className="flex flex-col gap-1">
            {history.data?.slice(0, 10).map((m) => (
              <li key={m.id} className="flex flex-wrap justify-between gap-2 border-b border-bd py-1">
                <span className="min-w-0 truncate">{m.subject} · {m.to.join(', ')}</span>
                <span className="text-xs text-mu">
                  {m.status === 'failed' ? `Failed (${m.error_code})` : m.status === 'queued' ? 'Sending…' : m.simulated ? 'Simulated' : 'Sent'} · {fmtRelative(m.created_at)}
                </span>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  )
}

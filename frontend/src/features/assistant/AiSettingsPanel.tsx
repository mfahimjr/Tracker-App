import { Badge, ErrorState, Skeleton } from '../../components/ui'
import { useAiSettings, useUpdateAiSettings } from '../../hooks/useAi'

const FEATURE_LABEL: Record<string, string> = {
  assistant: 'Assistant replies',
  search_answer: 'Document answers',
  meeting_summary: 'Meeting summaries',
}

// tracker-2-phase4-ai, requirements 2.7, 9.3 and 9.4. Managers only: switch AI off, include Finance folders,
// see the provider mode, the document index and this month's usage.
export function AiSettingsPanel() {
  const settings = useAiSettings(true)
  const update = useUpdateAiSettings()

  if (settings.isPending) return <Skeleton className="h-48" />
  if (settings.isError) return <ErrorState message="AI settings could not be loaded." onRetry={() => void settings.refetch()} />
  const s = settings.data

  return (
    <div className="flex flex-col gap-5 text-sm">
      <section>
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="text-sm font-semibold">Mode</h3>
          {s.status.mode === 'demo' ? <Badge tone="warning">Demo</Badge> : <Badge tone="success">Live · {s.status.provider}</Badge>}
        </div>
        <p className="mt-1 text-mu">
          {s.status.mode === 'demo'
            ? 'Answers are produced on the server without an outside AI service and are labelled "Demo output". Set AI_MODE=live and AI_API_KEY in the backend .env to go live.'
            : 'Answers come from the configured AI provider, one request at a time, with only what the asking user may see.'}
        </p>
        {s.status.reason && <p className="mt-1 text-warning">{s.status.reason}</p>}
      </section>

      <section className="flex flex-col gap-2">
        <label className="flex items-start gap-2">
          <input type="checkbox" checked={s.enabled} disabled={update.isPending} onChange={(e) => update.mutate({ enabled: e.target.checked })} className="mt-1" />
          <span>
            <span className="font-medium">AI features on</span>
            <span className="block text-mu">Off hides the Assistant, Ask documents and meeting summaries for everyone.</span>
          </span>
        </label>
        <label className="flex items-start gap-2">
          <input type="checkbox" checked={s.include_finance} disabled={update.isPending} onChange={(e) => update.mutate({ include_finance: e.target.checked })} className="mt-1" />
          <span>
            <span className="font-medium">Include Finance folders</span>
            <span className="block text-mu">Lets Managers search invoices and other Finance files with AI. Staff never see them.</span>
          </span>
        </label>
      </section>

      <section>
        <h3 className="text-sm font-semibold">Document index</h3>
        <p className="text-mu">
          {s.index.indexed} indexed · {s.index.pending} waiting · {s.index.failed} failed · {s.index.skipped} not readable (images, ZIP)
        </p>
        {s.index.failed > 0 && <p className="text-xs text-mu">Run <code className="rounded bg-s4 px-1">php artisan ai:reindex --failed</code> on the server to try failed files again.</p>}
      </section>

      <section>
        <h3 className="text-sm font-semibold">Usage in {s.usage.month}</h3>
        <p className="text-mu">
          {s.usage.requests.toLocaleString()} requests · {s.usage.tokens_in.toLocaleString()} tokens in · {s.usage.tokens_out.toLocaleString()} tokens out
        </p>
        {s.usage.by_feature.length > 0 && (
          <ul className="mt-1 list-disc pl-5">
            {s.usage.by_feature.map((f) => <li key={f.feature}>{FEATURE_LABEL[f.feature] ?? f.feature}: {f.requests.toLocaleString()}</li>)}
          </ul>
        )}
        <p className="mt-1 text-xs text-mu">Limits: {s.limits.user_hourly} requests per person per hour, {s.limits.daily.toLocaleString()} per day for the company.</p>
      </section>
    </div>
  )
}

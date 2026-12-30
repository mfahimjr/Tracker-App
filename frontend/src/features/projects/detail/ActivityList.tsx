import type { ActivityDto } from '../../../api/taskDetails'
import { fmtStamp } from './stamp'

// Text comes from the API, built from identifiers (spec 4.4). Rendered as text only.
export function ActivityList({ entries, empty = 'No activity yet.' }: { entries: ActivityDto[]; empty?: string }) {
  if (entries.length === 0) return <p className="text-sm text-mu">{empty}</p>
  return (
    <ul className="flex flex-col">
      {entries.map((a) => (
        <li key={a.id} className="border-b border-bd py-2 text-sm last:border-b-0">
          <p>{a.text}</p>
          {a.changes.length > 0 && (
            <ul className="mt-0.5 text-xs text-mu">
              {a.changes.map((c) => (
                <li key={c.field}>{c.field}: {c.old ?? '-'} → {c.new ?? '-'}</li>
              ))}
            </ul>
          )}
          <p className="mt-0.5 text-xs text-mu">
            <time dateTime={a.created_at}>{fmtStamp(a.created_at)}</time>
          </p>
        </li>
      ))}
    </ul>
  )
}
import type { UseQueryResult } from '@tanstack/react-query'
import type { LeaveSummary, RosterRow } from '../../api/leaves'
import { Avatar } from '../../components/Avatar'
import { Button, ErrorState, Skeleton, Tag } from '../../components/ui'
import { PERIOD_LABEL, TYPE_COLOR, dateRange } from './meta'
import { StatusBadge } from './StatusBadge'

// Who is away today, Approved leave starting in the next 14 days and, for Managers, the
// Pending count, all from GET /v1/leaves/summary (spec 10.1, 10.2, 10.5, 14.8).
export function LeaveSummaryPanel({
  summary,
  onReviewPending,
}: {
  summary: UseQueryResult<LeaveSummary>
  onReviewPending?: () => void
}) {
  if (summary.isError) {
    return <ErrorState title="Could not load the leave summary" onRetry={() => summary.refetch()} />
  }
  if (summary.isPending) {
    return (
      <div className="flex flex-col gap-2" aria-busy="true">
        <Skeleton className="h-5 w-32" />
        <Skeleton className="h-12 w-full" />
        <Skeleton className="h-5 w-40" />
        <Skeleton className="h-24 w-full" />
      </div>
    )
  }

  const { roster, upcoming, pending } = summary.data
  return (
    <div className="flex flex-col gap-4">
      {pending && (
        <section aria-label="Pending applications" className="rounded-xl border border-bd bg-bg/60 px-3 py-2.5">
          <div className="text-xs font-medium tracking-wide text-mu uppercase">Pending applications</div>
          <div className="mt-1 flex items-center justify-between gap-2">
            <span className="text-2xl font-bold">{pending.count}</span>
            {onReviewPending && pending.count > 0 && <Button variant="ghost" onClick={onReviewPending}>Review</Button>}
          </div>
        </section>
      )}
      <SummaryList title="On leave today" rows={roster} empty="No one is on leave today." />
      <SummaryList title="Upcoming leave (next 14 days)" rows={upcoming} empty="No approved leave in the next 14 days." dates />
    </div>
  )
}

function SummaryList({ title, rows, empty, dates = false }: { title: string; rows: RosterRow[]; empty: string; dates?: boolean }) {
  return (
    <section aria-label={title}>
      <h3 className="mb-1.5 text-sm font-semibold">{title} ({rows.length})</h3>
      {rows.length === 0 ? (
        <p className="text-sm text-mu">{empty}</p>
      ) : (
        <ul className="flex flex-col">
          {rows.map((r) => (
            <li key={r.id} className="flex flex-wrap items-center gap-x-2 gap-y-0.5 border-b border-bd py-1.5 text-sm">
              <Avatar name={r.employee.name} size="size-6 text-[10px]" />
              <b>{r.employee.name}</b>
              {/* The API already sends "Away" for masked Medical leave (spec 11.8). */}
              <Tag color={TYPE_COLOR[r.type]}>{r.type}</Tag>
              <span className="text-mu">{dates ? dateRange(r.from, r.to) : PERIOD_LABEL[r.period]}</span>
              {/* Managers' roster also holds Pending leave; label it so it is not read as approved. */}
              {r.status === 'Pending' && <StatusBadge status={r.status} />}
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}

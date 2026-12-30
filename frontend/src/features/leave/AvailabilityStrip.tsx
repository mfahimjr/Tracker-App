import type { UseQueryResult } from '@tanstack/react-query'
import { AlertTriangle } from 'lucide-react'
import type { LeaveAvailability } from '../../api/leaves'
import { Button, ErrorState, Skeleton } from '../../components/ui'
import { fmtDate, parseIso } from '../../lib/format'

// Manager staffing view for the selected day, plus the month's Staffing_Conflict days (spec 9.4, 9.5, 14.7).
export function AvailabilityStrip({
  day,
  month,
  availability,
  onSelect,
}: {
  day: string
  month: number
  availability: UseQueryResult<LeaveAvailability>
  onSelect: (day: string) => void
}) {
  if (availability.isError) {
    return <ErrorState title="Could not load availability" onRetry={() => availability.refetch()} />
  }
  if (availability.isPending) {
    return (
      <div className="mb-3 flex flex-wrap gap-2" aria-busy="true">
        {Array.from({ length: 4 }, (_, k) => <Skeleton key={k} className="h-8 w-28" />)}
      </div>
    )
  }

  const { threshold, days } = availability.data
  const stats = days[day]
  const conflicts = Object.keys(days)
    .filter((d) => days[d].conflict && parseIso(d).getMonth() === month)
    .sort()
  const weekend = [0, 6].includes(parseIso(day).getDay())

  return (
    <div className="mb-3 flex flex-col gap-2 rounded-xl border border-bd bg-bg/60 px-3 py-2.5 text-sm">
      {stats && (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
          <span className="font-semibold">Availability · {fmtDate(day)}</span>
          {weekend ? (
            <span className="text-mu">Weekend</span>
          ) : (
            <>
              <span>Available: <b>{Math.max(0, stats.active - stats.approved - stats.pending)}</b> of {stats.active}</span>
              <span>On approved leave: <b>{stats.approved}</b></span>
              <span>Pending: <b>{stats.pending}</b></span>
              <span className="text-mu">Threshold: {threshold}</span>
              {stats.conflict && (
                <span className="inline-flex items-center gap-1 font-semibold text-danger">
                  <AlertTriangle aria-hidden="true" className="size-3.5" /> Staffing conflict
                </span>
              )}
            </>
          )}
        </div>
      )}
      <div className="flex flex-wrap items-center gap-1.5 text-xs">
        <span className="inline-flex items-center gap-1 font-semibold">
          <AlertTriangle aria-hidden="true" className="size-3.5 text-danger" />
          Staffing conflicts this month:
        </span>
        {conflicts.length === 0 ? (
          <span className="text-mu">None</span>
        ) : (
          conflicts.map((d) => (
            <Button key={d} variant="ghost" aria-label={`Show ${fmtDate(d)}, staffing conflict`} onClick={() => onSelect(d)}>
              {fmtDate(d)}
            </Button>
          ))
        )}
      </div>
    </div>
  )
}

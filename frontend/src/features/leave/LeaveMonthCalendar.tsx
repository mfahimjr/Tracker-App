import { useMemo } from 'react'
import type { UseQueryResult } from '@tanstack/react-query'
import { AlertTriangle, Clock } from 'lucide-react'
import type { CalendarLeaveEvent, LeaveAvailability } from '../../api/leaves'
import { ErrorState, Legend, Skeleton } from '../../components/ui'
import { MONTHS, addDays, fmtDate, parseIso, today } from '../../lib/format'
import { TYPE_COLOR, monthGrid } from './meta'

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
const SHOWN = 2

// Month of Approved leave around the selected roster date; Managers also see Pending leave,
// availability counts and Staffing_Conflict days (spec 9.3, 9.4, 9.5, 14.7).
export function LeaveMonthCalendar({
  day,
  onSelect,
  events,
  availability,
}: {
  day: string
  onSelect: (day: string) => void
  events: UseQueryResult<CalendarLeaveEvent[]>
  // Only passed for Managers.
  availability?: UseQueryResult<LeaveAvailability>
}) {
  const { from, cells, month, year } = monthGrid(day)
  const todayIso = today()
  const days = availability?.data?.days

  const byDay = useMemo(() => {
    const map = new Map<string, CalendarLeaveEvent[]>()
    for (let k = 0; k < cells; k++) {
      const d = addDays(from, k)
      map.set(d, (events.data ?? []).filter((e) => e.from <= d && d <= e.to))
    }
    return map
  }, [events.data, from, cells])

  return (
    <div>
      <h3 className="mb-3 text-sm font-semibold" aria-live="polite">Leave calendar · {MONTHS[month]} {year}</h3>

      {events.isError ? (
        <ErrorState title="Could not load the leave calendar" onRetry={() => events.refetch()} />
      ) : events.isPending ? (
        <div className="grid grid-cols-7 gap-1" aria-busy="true">
          {Array.from({ length: 35 }, (_, k) => <Skeleton key={k} className="h-16" />)}
        </div>
      ) : (
        <div className={`grid grid-cols-7 border-t border-l border-bd ${events.isFetching ? 'opacity-70' : ''}`} aria-busy={events.isFetching}>
          {WEEKDAYS.map((w) => (
            <div key={w} className="border-r border-b border-bd bg-bg py-1.5 text-center text-[11px] font-semibold text-mu">{w}</div>
          ))}
          {Array.from({ length: cells }, (_, k) => {
            const d = addDays(from, k)
            const list = byDay.get(d) ?? []
            const stats = days?.[d]
            const outside = parseIso(d).getMonth() !== month
            const pendingCount = list.filter((e) => e.pending).length
            // Below 768px the chips collapse to a dot, so the day's label carries the Pending count (spec 14.11).
            const label = [
              fmtDate(d),
              `${list.length} on leave`,
              ...(pendingCount > 0 ? [`${pendingCount} pending`] : []),
              ...(stats?.conflict ? ['staffing conflict'] : []),
            ].join(', ')
            return (
              <div
                key={d}
                className={`min-h-22 overflow-hidden border-r border-b border-bd p-1 ${outside ? 'bg-bg text-mu' : ''} ${
                  stats?.conflict ? 'bg-danger/10' : ''
                } ${d === day ? 'outline-2 -outline-offset-2 outline-ac' : ''}`}
              >
                {/* Wraps so the conflict icon drops below the date in narrow cells instead of being clipped. */}
                <div className="flex flex-wrap items-center justify-between gap-1">
                  <button
                    type="button"
                    aria-label={label}
                    aria-pressed={d === day}
                    onClick={() => onSelect(d)}
                    className={`inline-flex size-5.5 cursor-pointer items-center justify-center rounded-full text-xs font-semibold focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ac ${
                      d === todayIso ? 'bg-ac text-white' : ''
                    }`}
                  >
                    {parseIso(d).getDate()}
                  </button>
                  {/* Marker in text and icon, not colour alone (spec 14.7). */}
                  {stats?.conflict && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-danger" title="Staffing conflict">
                      <AlertTriangle aria-hidden="true" className="size-3" />
                      <span className="max-md:sr-only">Conflict</span>
                    </span>
                  )}
                </div>
                {stats && (stats.approved > 0 || stats.pending > 0) && (
                  <div className="text-[10px] text-mu max-md:hidden">
                    {stats.approved} off{stats.pending > 0 ? ` · ${stats.pending} pending` : ''}
                  </div>
                )}
                {list.slice(0, SHOWN).map((e) => (
                  <span
                    key={e.id}
                    title={`${e.employee.name} · ${e.type}${e.pending ? ' (pending)' : ''}`}
                    style={e.pending ? { borderColor: TYPE_COLOR[e.type], color: 'var(--tx)' } : { background: TYPE_COLOR[e.type] }}
                    className={`mt-0.5 flex w-full items-center gap-0.5 truncate rounded-sm px-1.5 py-px text-[10.5px] leading-snug max-md:hidden ${
                      e.pending ? 'border border-dashed' : 'text-white'
                    }`}
                  >
                    {e.pending && <Clock aria-hidden="true" className="size-2.5 shrink-0" />}
                    <span className="truncate">{e.employee.name}{e.pending ? ' (pending)' : ''}</span>
                  </span>
                ))}
                {list.length > 0 && <span className="mt-0.5 block size-1.5 rounded-full bg-ac md:hidden" />}
                {list.length > SHOWN && <span className="block text-[10px] text-mu max-md:hidden">+{list.length - SHOWN} more</span>}
              </div>
            )
          })}
        </div>
      )}

      <Legend
        items={[
          { color: TYPE_COLOR.Annual, label: 'Annual' },
          { color: TYPE_COLOR.Medical, label: 'Medical' },
          { color: TYPE_COLOR.Unpaid, label: 'Unpaid' },
          { color: TYPE_COLOR.Replacement, label: 'Replacement' },
          { color: TYPE_COLOR.Away, label: 'Away' },
        ]}
      />
      {availability && (
        <p className="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-mu">
          <span className="inline-flex items-center gap-1"><Clock aria-hidden="true" className="size-3" /> Dashed with “(pending)”: awaiting a decision</span>
          <span className="inline-flex items-center gap-1 text-danger"><AlertTriangle aria-hidden="true" className="size-3" /> Conflict: more people away than the staffing threshold</span>
        </p>
      )}
    </div>
  )
}

import { useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import type { CalendarEvent } from '../../api/dashboard'
import { Button, ErrorState, Legend, Skeleton } from '../../components/ui'
import { useCalendar } from '../../hooks/useDashboard'
import { MONTHS, addDays, fmtDate, parseIso, today, toIso } from '../../lib/format'
import { TYPE_META, eventPath } from './calendarMeta'

export type CalendarViewMode = 'month' | 'week' | 'day' | 'agenda'

export interface CalendarState {
  view: CalendarViewMode
  anchor: string
  projectId: string | null
}

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
const AGENDA_DAYS = 30

// Monday of the week containing the ISO date.
const weekStart = (iso: string) => addDays(iso, -((parseIso(iso).getDay() + 6) % 7))

// The inclusive date range each view needs from the calendar API (spec 12.2).
function rangeFor(view: CalendarViewMode, anchor: string) {
  if (view === 'week') {
    const from = weekStart(anchor)
    return { from, to: addDays(from, 6), cells: 7 }
  }
  if (view === 'day') return { from: anchor, to: anchor, cells: 1 }
  if (view === 'agenda') return { from: anchor, to: addDays(anchor, AGENDA_DAYS - 1), cells: 0 }
  const d = parseIso(anchor)
  const first = new Date(d.getFullYear(), d.getMonth(), 1)
  const leading = (first.getDay() + 6) % 7
  const cells = Math.ceil((leading + new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()) / 7) * 7
  const from = toIso(new Date(first.getFullYear(), first.getMonth(), 1 - leading))
  return { from, to: addDays(from, cells - 1), cells }
}

function heading(view: CalendarViewMode, anchor: string, from: string, to: string) {
  if (view === 'month') {
    const d = parseIso(anchor)
    return `${MONTHS[d.getMonth()]} ${d.getFullYear()}`
  }
  if (view === 'day') return fmtDate(anchor)
  return `${fmtDate(from)} to ${fmtDate(to)}`
}

const eventLabel = (e: CalendarEvent) =>
  `${TYPE_META[e.type].label}${e.type === 'reminder' && e.time ? ` ${e.time}` : ''} · ${e.title}`

interface Props {
  state: CalendarState
  onChange: (change: Partial<CalendarState>) => void
  // Calendar page extras: Day view, project filter and New reminder.
  full?: boolean
  projects?: { id: string; name: string }[]
  onNewReminder?: (date: string) => void
}

// The shared Calendar_View of the Calendar page and the Dashboard (phase 2 completion 18).
export function CalendarView({ state, onChange, full = false, projects = [], onNewReminder }: Props) {
  const navigate = useNavigate()
  const { view, anchor, projectId } = state
  const [selected, setSelected] = useState(anchor)
  const todayIso = today()
  const views: CalendarViewMode[] = full ? ['month', 'week', 'day', 'agenda'] : ['month', 'week', 'agenda']

  const { from, to, cells } = rangeFor(view, anchor)
  const query = useCalendar(from, to)

  const byDay = useMemo(() => {
    const map = new Map<string, CalendarEvent[]>()
    for (const e of query.data ?? []) {
      // A selected project shows only its start, deadline and action items (18.6).
      if (projectId && String(e.project_id) !== projectId) continue
      const list = map.get(e.date) ?? []
      list.push(e)
      map.set(e.date, list)
    }
    return map
  }, [query.data, projectId])
  const eventsOn = (day: string) => byDay.get(day) ?? []

  function shift(n: number) {
    if (n === 0) {
      setSelected(todayIso)
      return onChange({ anchor: todayIso })
    }
    if (view === 'month') {
      const d = parseIso(anchor)
      return onChange({ anchor: toIso(new Date(d.getFullYear(), d.getMonth() + n, 1)) })
    }
    const step = view === 'week' ? 7 : view === 'day' ? 1 : AGENDA_DAYS
    const next = addDays(anchor, n * step)
    if (view === 'day') setSelected(next)
    onChange({ anchor: next })
  }

  const open = (e: CalendarEvent) => navigate(eventPath(e))
  const unit = view === 'agenda' ? 'period' : view

  const dayCell = (day: string, outsideMonth: boolean) => {
    const events = eventsOn(day)
    const isToday = day === todayIso
    const shown = view === 'week' ? events : events.slice(0, 2)
    return (
      <div
        key={day}
        className={`${view === 'week' ? 'min-h-40' : 'min-h-22'} overflow-hidden border-r border-b border-bd p-1 hover:bg-acs ${
          outsideMonth ? 'bg-bg text-mu' : ''
        } ${day === selected ? 'outline-2 -outline-offset-2 outline-ac' : ''}`}
      >
        <button
          type="button"
          aria-label={`${fmtDate(day)}, ${events.length} ${events.length === 1 ? 'event' : 'events'}`}
          aria-pressed={day === selected}
          onClick={() => setSelected(day)}
          className={`inline-flex size-6 cursor-pointer items-center justify-center rounded-full text-xs font-semibold focus-visible:outline-2 focus-visible:outline-ac ${
            isToday ? 'bg-ac text-white' : ''
          }`}
        >
          {parseIso(day).getDate()}
        </button>
        {shown.map((e) => (
          <button
            key={e.id}
            type="button"
            title={eventLabel(e)}
            onClick={() => open(e)}
            style={{ background: TYPE_META[e.type].color }}
            className="mt-0.5 block w-full cursor-pointer truncate rounded-sm px-1.5 py-px text-left text-[10.5px] leading-snug text-white max-md:hidden"
          >
            {eventLabel(e)}
          </button>
        ))}
        {events.length > 0 && <span className="mt-0.5 block size-1.5 rounded-full bg-ac md:hidden" />}
        {view === 'month' && events.length > 2 && (
          <span className="block text-[10px] text-mu max-md:hidden">+{events.length - 2} more</span>
        )}
      </div>
    )
  }

  const listDays = view === 'agenda' ? Array.from({ length: AGENDA_DAYS }, (_, k) => addDays(from, k)).filter((d) => eventsOn(d).length > 0) : []
  const selectedEvents = eventsOn(view === 'day' ? anchor : selected)

  return (
    <div className={`grid grid-cols-1 items-start gap-4.5 ${view === 'month' || view === 'week' ? 'xl:grid-cols-[minmax(0,2fr)_minmax(240px,1fr)]' : ''}`}>
      <div className="min-w-0">
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-sm font-semibold" aria-live="polite">
            {full ? '' : 'Project calendar · '}
            {heading(view, anchor, from, to)}
          </h3>
          <div className="flex flex-wrap gap-1.5">
            <div role="group" aria-label="Calendar view" className="flex gap-1.5">
              {views.map((v) => (
                <Button key={v} variant={view === v ? 'primary' : 'default'} aria-pressed={view === v} onClick={() => onChange({ view: v })}>
                  {v[0].toUpperCase() + v.slice(1)}
                </Button>
              ))}
            </div>
            <Button onClick={() => shift(-1)} aria-label={`Previous ${unit}`}>‹</Button>
            <Button onClick={() => shift(0)}>Today</Button>
            <Button onClick={() => shift(1)} aria-label={`Next ${unit}`}>›</Button>
          </div>
        </div>

        {full && (
          <div className="mb-3 flex flex-wrap items-center gap-2">
            <label htmlFor="cal-project" className="text-xs font-medium text-mu">Project</label>
            <select
              id="cal-project"
              value={projectId ?? ''}
              onChange={(e) => onChange({ projectId: e.target.value || null })}
              className="rounded-lg border border-bd bg-card px-2.5 py-1.5 text-sm"
            >
              <option value="">All projects, leave and reminders</option>
              {projects.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
          </div>
        )}
        {!full && projectId && (
          <p className="mb-2 text-xs text-mu">
            Showing one project only. <Button variant="ghost" onClick={() => onChange({ projectId: null })}>Show all projects</Button>
          </p>
        )}

        {query.isError && <ErrorState onRetry={() => query.refetch()} />}
        {query.isPending && <Skeleton className="h-64" />}

        {!query.isPending && (view === 'month' || view === 'week') && (
          <div className="overflow-x-auto">
            <div className={`grid min-w-130 grid-cols-7 border-t border-l border-bd ${query.isFetching ? 'opacity-70' : ''}`} aria-busy={query.isFetching}>
              {WEEKDAYS.map((w) => (
                <div key={w} className="border-r border-b border-bd bg-bg py-1.5 text-center text-[11px] font-semibold text-mu">{w}</div>
              ))}
              {Array.from({ length: cells }, (_, k) => {
                const day = addDays(from, k)
                const outside = view === 'month' && parseIso(day).getMonth() !== parseIso(anchor).getMonth()
                return dayCell(day, outside)
              })}
            </div>
          </div>
        )}

        {!query.isPending && view === 'day' && (
          <div aria-busy={query.isFetching}>
            {selectedEvents.length === 0 && <p className="text-mu">Nothing on this day.</p>}
            {selectedEvents.map((e) => <EventRow key={e.id} event={e} onOpen={() => open(e)} />)}
            {onNewReminder && <Button className="mt-3" onClick={() => onNewReminder(anchor)}>New reminder on this day</Button>}
          </div>
        )}

        {!query.isPending && view === 'agenda' && (
          <div aria-busy={query.isFetching}>
            {!query.isFetching && listDays.length === 0 && <p className="text-mu">Nothing scheduled in the next {AGENDA_DAYS} days.</p>}
            {listDays.map((day) => (
              <section key={day} aria-label={fmtDate(day)}>
                <h4 className="mt-3 mb-1 text-xs font-semibold text-mu">{fmtDate(day)}{day === todayIso ? ' (today)' : ''}</h4>
                {eventsOn(day).map((e) => <EventRow key={e.id} event={e} onOpen={() => open(e)} />)}
              </section>
            ))}
          </div>
        )}

        <Legend
          items={[
            { color: TYPE_META.project_start.color, label: 'Start' },
            { color: TYPE_META.project_deadline.color, label: 'Deadline' },
            { color: TYPE_META.task_due.color, label: 'Action item due' },
            { color: TYPE_META.leave.color, label: 'Approved leave' },
            { color: TYPE_META.reminder.color, label: 'Reminder' },
            { color: TYPE_META.invoice_due.color, label: 'Invoice due' },
            { color: TYPE_META.renewal.color, label: 'Subscription renewal' },
          ]}
        />
        {!full && (
          <p className="mt-2 text-sm"><Link to="/calendar" className="text-ac hover:underline">Open the full calendar</Link></p>
        )}
      </div>

      {(view === 'month' || view === 'week') && (
        <div>
          <div className="mb-2 flex items-center justify-between gap-2">
            <h3 className="text-sm font-semibold">
              {fmtDate(selected)}
              {selected === todayIso ? ' (today)' : ''}
            </h3>
            {onNewReminder && <Button variant="ghost" onClick={() => onNewReminder(selected)}>New reminder</Button>}
          </div>
          {selectedEvents.length === 0 && <p className="text-mu">No start dates, deadlines, action items, leave or reminders on this day.</p>}
          {selectedEvents.map((e) => <EventRow key={e.id} event={e} onOpen={() => open(e)} />)}
        </div>
      )}
    </div>
  )
}

function EventRow({ event, onOpen }: { event: CalendarEvent; onOpen: () => void }) {
  const meta = TYPE_META[event.type]
  const action =
    event.type === 'leave' ? (event.can_open ? 'Open leave' : 'Open roster')
    : event.type === 'reminder' ? 'Open reminder'
    : event.type === 'invoice_due' ? 'Open invoice'
    : event.type === 'renewal' ? 'Open subscriptions'
    : 'Open project'
  return (
    <div className="flex items-center justify-between gap-2 border-b border-bd py-2">
      <div className="min-w-0">
        <span className="mb-0.5 inline-block rounded px-2 py-0.5 text-xs text-white" style={{ background: meta.color }}>
          {meta.label}{event.type === 'reminder' && event.time ? ` · ${event.time}` : ''}
        </span>{' '}
        <b>{event.title}</b>
        {event.type === 'reminder' && event.status && <span className="ml-1 text-xs text-mu">({event.status})</span>}
      </div>
      <Button variant="ghost" onClick={onOpen}>{action}</Button>
    </div>
  )
}

// The Dashboard's compact calendar, with its own state (phase 2 completion 18.10).
export function CalendarPanel() {
  const [state, setState] = useState<CalendarState>({ view: 'month', anchor: today(), projectId: null })
  return <CalendarView state={state} onChange={(change) => setState((s) => ({ ...s, ...change }))} />
}

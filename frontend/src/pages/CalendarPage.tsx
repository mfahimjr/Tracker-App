import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Button, Card } from '../components/ui'
import { CalendarView, type CalendarState, type CalendarViewMode } from '../features/dashboard/CalendarPanel'
import { ReminderDialog } from '../features/profile/ReminderDialog'
import { useProjects } from '../hooks/useProjects'
import { isIsoDate, today } from '../lib/format'

const VIEWS: CalendarViewMode[] = ['month', 'week', 'day', 'agenda']

// Phase 2 completion 18: view, date and project live in the URL so a reload shows the same calendar.
export default function CalendarPage() {
  const [params, setParams] = useSearchParams()
  const [reminderDate, setReminderDate] = useState<string | null>(null)
  const projects = useProjects({ per_page: 100, sort: 'name' })

  const rawView = params.get('view') as CalendarViewMode | null
  const rawDate = params.get('date')
  const state: CalendarState = {
    view: rawView && VIEWS.includes(rawView) ? rawView : 'month',
    anchor: isIsoDate(rawDate) ? rawDate : today(),
    projectId: params.get('project'),
  }

  function onChange(change: Partial<CalendarState>) {
    const next = { ...state, ...change }
    const q = new URLSearchParams()
    if (next.view !== 'month') q.set('view', next.view)
    if (next.anchor !== today()) q.set('date', next.anchor)
    if (next.projectId) q.set('project', next.projectId)
    setParams(q, { replace: true })
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
        <p className="text-sm text-mu">Project start dates, deadlines, action items, approved leave and your reminders in one place.</p>
        <Button variant="primary" onClick={() => setReminderDate(state.anchor)}>New reminder</Button>
      </div>
      <Card>
        <CalendarView
          full
          state={state}
          onChange={onChange}
          projects={(projects.data?.projects ?? []).map((p) => ({ id: p.id, name: p.name }))}
          onNewReminder={setReminderDate}
        />
      </Card>
      {reminderDate && <ReminderDialog date={reminderDate} onClose={() => setReminderDate(null)} />}
    </>
  )
}

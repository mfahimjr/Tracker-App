import type { CalendarEvent } from '../../api/dashboard'

export const TYPE_META: Record<CalendarEvent['type'], { label: string; color: string }> = {
  project_start: { label: 'Start', color: 'var(--ac)' },
  project_deadline: { label: 'Deadline', color: 'var(--s3)' },
  task_due: { label: 'Task due', color: 'var(--s1)' },
  leave: { label: 'Leave', color: 'var(--s0)' },
  reminder: { label: 'Reminder', color: 'var(--s2)' },
  invoice_due: { label: 'Invoice due', color: 'var(--s4)' },
  renewal: { label: 'Renewal', color: 'var(--s3)' },
  meeting: { label: 'Meeting', color: 'var(--s2)' },
}

// Where an event leads (phase 2 completion 18.7, 27).
export function eventPath(e: CalendarEvent): string {
  if (e.type === 'reminder') return `/profile?reminder=${e.reminder_id}`
  if (e.type === 'invoice_due') return `/billing/invoices/${e.invoice_id}`
  if (e.type === 'renewal') return '/billing?tab=subscriptions'
  if (e.type === 'meeting') return `/meetings?meeting=${e.meeting_id}`
  if (e.type === 'leave') return e.can_open ? `/leave?leave=${e.leave_id}` : `/leave?tab=daily&date=${e.date}`
  return `/projects/${e.project_id}`
}

import { LEAD_TIMES, NOTIFICATION_CATEGORIES } from '../../lib/constants'
import { useMe } from '../../store/useMe'
import { useSavePreferences } from './usePreferences'

const CATEGORY_HINTS: Record<string, string> = {
  leave: 'Requests, approvals and clarifications',
  reminders: 'Reminders set for you',
  action_items: 'Action items due today or overdue',
  project_deadlines: 'Project deadlines within a week, and overdue projects',
  announcements: 'Submissions and approval decisions',
  attendance: 'Clock-ins that need review',
  billing: 'Overdue invoices'
}

function Switch({ label, hint, checked, disabled, onChange }: { label: string; hint?: string; checked: boolean; disabled: boolean; onChange: (v: boolean) => void }) {
  return (
    <label className="flex cursor-pointer items-center justify-between gap-3 border-b border-bd py-2.5">
      <span>
        {label}
        {hint && <span className="block text-xs text-mu">{hint}</span>}
      </span>
      <input type="checkbox" role="switch" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} className="size-4.5" />
    </label>
  )
}

// The same controls on the Profile page and the Settings tab (phase 2 completion 6.6, 7.5).
export function NotificationPreferences() {
  const me = useMe()
  const { save, saving } = useSavePreferences()
  const prefs = me.preferences
  if (!prefs) return <p className="text-mu">Loading preferences…</p>

  const categories = NOTIFICATION_CATEGORIES.filter((c) => !c.managersOnly || me.isManager)

  return (
    <div aria-busy={saving}>
      <label htmlFor="lead-time" className="block text-xs font-medium text-mu">Remind me</label>
      <select
        id="lead-time"
        value={prefs.lead_time}
        disabled={saving}
        onChange={(e) => void save({ lead_time: Number(e.target.value) as typeof prefs.lead_time })}
        className="mt-1 mb-3 rounded-md border border-bd bg-card px-2.5 py-2"
      >
        {LEAD_TIMES.map((o) => (
          <option key={o.value} value={o.value}>{o.label}</option>
        ))}
      </select>

      <h4 className="mt-2 text-xs font-semibold tracking-wide text-mu uppercase">Channels</h4>
      <Switch label="In-app notifications" hint="The bell and the Notifications page" checked={prefs.channels.in_app} disabled={saving} onChange={(v) => void save({ channels: { in_app: v } })} />
      <Switch label="Email" hint="Reminders by email (demo email goes to the simulated outbox)" checked={prefs.channels.email} disabled={saving} onChange={(v) => void save({ channels: { email: v } })} />

      <h4 className="mt-4 text-xs font-semibold tracking-wide text-mu uppercase">Categories</h4>
      {categories.map((c) => (
        <Switch
          key={c.value}
          label={c.label}
          hint={CATEGORY_HINTS[c.value]}
          checked={prefs.categories[c.value]}
          disabled={saving}
          onChange={(v) => void save({ categories: { [c.value]: v } })}
        />
      ))}
    </div>
  )
}

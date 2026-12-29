import { useState, type FormEvent } from 'react'
import { ApiError } from '../../api/client'
import type { MeetingDto, MeetingInput } from '../../api/meetings'
import { Button, Modal } from '../../components/ui'
import { useProjects } from '../../hooks/useProjects'
import { useUserOptions } from '../../hooks/useUserOptions'
import { toDisplayLocal } from '../../lib/displayTime'

const CONTROL = 'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

interface Props {
  meeting?: MeetingDto
  // Throws ApiError on failure; 422 errors show beside the fields.
  onSubmit: (input: MeetingInput) => Promise<void>
  onClose: () => void
}

// Create or edit a meeting (tracker-2-phase4-ai, requirement 8.1). Times are Malaysian wall-clock time.
export function MeetingForm({ meeting, onSubmit, onClose }: Props) {
  const projects = useProjects({ per_page: 100, sort: 'name' })
  const users = useUserOptions()
  const [values, setValues] = useState({
    title: meeting?.title ?? '',
    starts_at: meeting?.starts_at ? toDisplayLocal(meeting.starts_at) : '',
    ends_at: meeting?.ends_at ? toDisplayLocal(meeting.ends_at) : '',
    location: meeting?.location ?? '',
    project_id: meeting?.project ? String(meeting.project.id) : '',
    agenda: meeting?.agenda ?? '',
    attendees: (meeting?.attendees ?? []).filter((a) => a.type === 'user').map((a) => a.id),
  })
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [busy, setBusy] = useState(false)
  const set = <K extends keyof typeof values>(key: K, value: (typeof values)[K]) => setValues((v) => ({ ...v, [key]: value }))
  const err = (key: string) => Object.entries(errors).filter(([k]) => k === key || k.startsWith(key + '.')).flatMap(([, m]) => m)[0]

  async function submit(e: FormEvent) {
    e.preventDefault()
    setErrors({})
    setBusy(true)
    try {
      await onSubmit({
        title: values.title.trim(),
        starts_at: values.starts_at,
        ends_at: values.ends_at || null,
        location: values.location.trim() || null,
        project_id: values.project_id ? Number(values.project_id) : null,
        agenda: values.agenda.trim() || null,
        attendee_user_ids: values.attendees,
      })
    } catch (e) {
      if (e instanceof ApiError) setErrors(Object.keys(e.errors).length ? e.errors : { form: [e.message] })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal title={meeting ? 'Edit meeting' : 'New meeting'} onClose={onClose} wide>
      <form onSubmit={submit} className="flex flex-col gap-3">
        <div>
          <label htmlFor="mt-title" className="text-xs font-medium text-mu">Title</label>
          <input id="mt-title" value={values.title} maxLength={200} onChange={(e) => set('title', e.target.value)} className={CONTROL} />
          {err('title') && <p role="alert" className="mt-1 text-xs text-danger">{err('title')}</p>}
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <label htmlFor="mt-start" className="text-xs font-medium text-mu">Starts (Malaysia time)</label>
            <input id="mt-start" type="datetime-local" value={values.starts_at} onChange={(e) => set('starts_at', e.target.value)} className={CONTROL} />
            {err('starts_at') && <p role="alert" className="mt-1 text-xs text-danger">{err('starts_at')}</p>}
          </div>
          <div>
            <label htmlFor="mt-end" className="text-xs font-medium text-mu">Ends (optional)</label>
            <input id="mt-end" type="datetime-local" value={values.ends_at} onChange={(e) => set('ends_at', e.target.value)} className={CONTROL} />
            {err('ends_at') && <p role="alert" className="mt-1 text-xs text-danger">{err('ends_at')}</p>}
          </div>
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <label htmlFor="mt-location" className="text-xs font-medium text-mu">Location or link</label>
            <input id="mt-location" value={values.location} maxLength={300} onChange={(e) => set('location', e.target.value)} className={CONTROL} />
          </div>
          <div>
            <label htmlFor="mt-project" className="text-xs font-medium text-mu">Project</label>
            <select id="mt-project" value={values.project_id} onChange={(e) => set('project_id', e.target.value)} className={CONTROL}>
              <option value="">No project</option>
              {(projects.data?.projects ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
            {err('project_id') && <p role="alert" className="mt-1 text-xs text-danger">{err('project_id')}</p>}
          </div>
        </div>
        <fieldset>
          <legend className="text-xs font-medium text-mu">Attendees</legend>
          <div className="mt-1 grid max-h-36 grid-cols-1 gap-1 overflow-auto rounded-lg border border-bd p-2 sm:grid-cols-2">
            {(users.data ?? []).map((u) => (
              <label key={u.id} className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={values.attendees.includes(u.id)}
                  onChange={(e) => set('attendees', e.target.checked ? [...values.attendees, u.id] : values.attendees.filter((id) => id !== u.id))}
                />
                {u.name}
              </label>
            ))}
          </div>
          {err('attendee_user_ids') && <p role="alert" className="mt-1 text-xs text-danger">{err('attendee_user_ids')}</p>}
        </fieldset>
        <div>
          <label htmlFor="mt-agenda" className="text-xs font-medium text-mu">Agenda</label>
          <textarea id="mt-agenda" rows={3} maxLength={5000} value={values.agenda} onChange={(e) => set('agenda', e.target.value)} className={CONTROL} />
        </div>
        {err('form') && <p role="alert" className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">{err('form')}</p>}
        <div className="flex justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={busy}>Save</Button>
        </div>
      </form>
    </Modal>
  )
}

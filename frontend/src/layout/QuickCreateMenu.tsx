import { Plus } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { announcementsApi } from '../api/announcements'
import { contactsApi } from '../api/contacts'
import type { Abilities } from '../api/auth'
import { FormDialog } from '../components/FormDialog'
import { ProjectDialog } from '../features/projects/ProjectDialog'
import { TaskDialog } from '../features/projects/TaskDialog'
import { ReminderDialog } from '../features/profile/ReminderDialog'
import { useFeedback } from '../feedback/useFeedback'
import { useProjects } from '../hooks/useProjects'
import { CONTACT_GROUPS } from '../lib/constants'
import { useMe } from '../store/useMe'

type Entry = 'project' | 'task' | 'leave' | 'contact' | 'reminder' | 'announcement' | 'meeting'

// An entry without an ability is open to every active user (meetings, tracker-2-phase4-ai 8.9).
const ENTRIES: { key: Entry; label: string; ability?: keyof Abilities }[] = [
  { key: 'project', label: 'Project', ability: 'create_project' },
  { key: 'task', label: 'Action item', ability: 'create_task' },
  { key: 'leave', label: 'Leave application', ability: 'apply_leave' },
  { key: 'contact', label: 'Contact', ability: 'create_contact' },
  { key: 'reminder', label: 'Reminder', ability: 'create_reminder' },
  { key: 'announcement', label: 'Announcement', ability: 'create_announcement' },
  { key: 'meeting', label: 'Meeting' },
]

// Phase 2 completion 21.3 to 21.8: only what the user may create, keyboard operable.
export function QuickCreateMenu() {
  const me = useMe()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const [form, setForm] = useState<Entry | null>(null)
  const rootRef = useRef<HTMLDivElement>(null)
  const buttonRef = useRef<HTMLButtonElement>(null)
  const entries = ENTRIES.filter((e) => !e.ability || me.abilities?.[e.ability])

  useEffect(() => {
    if (!open) return
    rootRef.current?.querySelector<HTMLButtonElement>('[role="menuitem"]')?.focus()
    const onPointer = (e: MouseEvent) => {
      if (!rootRef.current?.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', onPointer)
    return () => document.removeEventListener('mousedown', onPointer)
  }, [open])

  function onMenuKey(e: React.KeyboardEvent) {
    const items = Array.from(rootRef.current?.querySelectorAll<HTMLButtonElement>('[role="menuitem"]') ?? [])
    const current = items.indexOf(document.activeElement as HTMLButtonElement)
    if (e.key === 'Escape') {
      e.preventDefault()
      setOpen(false)
      buttonRef.current?.focus()
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      const next = e.key === 'ArrowDown' ? (current + 1) % items.length : (current - 1 + items.length) % items.length
      items[next]?.focus()
    }
  }

  function pick(entry: Entry) {
    setOpen(false)
    // Leave keeps its full form on the Leave page, which opens it from ?new=1.
    if (entry === 'leave') return navigate('/leave?new=1')
    // Meetings keep their full form on the Meetings page too.
    if (entry === 'meeting') return navigate('/meetings?new=1')
    setForm(entry)
  }

  const close = () => {
    setForm(null)
    buttonRef.current?.focus()
  }

  if (entries.length === 0) return null

  return (
    <div ref={rootRef} className="relative">
      <button
        ref={buttonRef}
        type="button"
        aria-haspopup="menu"
        aria-expanded={open}
        aria-label="New"
        onClick={() => setOpen((v) => !v)}
        className="flex h-9 items-center gap-1.5 rounded-lg bg-grad-primary px-3 text-sm font-medium text-white shadow-pop hover:brightness-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac"
      >
        <Plus className="size-4" aria-hidden="true" />
        <span className="hidden sm:inline">New</span>
      </button>
      {open && (
        <div role="menu" aria-label="Create" onKeyDown={onMenuKey} className="absolute right-0 z-30 mt-2 w-52 rounded-xl border border-bd bg-card p-1.5 shadow-pop">
          {entries.map((e) => (
            <button
              key={e.key}
              type="button"
              role="menuitem"
              onClick={() => pick(e.key)}
              className="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-acs focus-visible:bg-acs focus-visible:outline-none"
            >
              {e.label}
            </button>
          ))}
        </div>
      )}

      {form === 'project' && <ProjectDialog onClose={close} />}
      {form === 'task' && <TaskCreate onClose={close} />}
      {form === 'reminder' && <ReminderDialog onClose={close} />}
      {form === 'contact' && <ContactCreate onClose={close} />}
      {form === 'announcement' && <AnnouncementCreate onClose={close} />}
    </div>
  )
}

// An action item needs a project first: only projects the user may view, and so add items to.
function TaskCreate({ onClose }: { onClose: () => void }) {
  const projects = useProjects({ per_page: 100, sort: 'name' })
  const [projectId, setProjectId] = useState<string | null>(null)
  if (projectId) return <TaskDialog projectId={projectId} onClose={onClose} />
  const choices = (projects.data?.projects ?? []).map((p) => ({ value: p.id, label: p.name }))
  return (
    <FormDialog
      title="New action item"
      submitLabel="Continue"
      fields={[{ key: 'project', label: 'Project', type: 'select', choices }]}
      onSubmit={(v) => {
        if (!v.project) return projects.isPending ? 'Projects are still loading.' : 'Choose a project.'
        setProjectId(String(v.project))
      }}
      onClose={onClose}
    />
  )
}

function ContactCreate({ onClose }: { onClose: () => void }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const { toast } = useFeedback()
  return (
    <FormDialog
      title="New contact"
      fields={[
        { key: 'group', label: 'Group', type: 'select', options: CONTACT_GROUPS },
        { key: 'name', label: 'Name' },
        { key: 'organisation', label: 'Organisation' },
        { key: 'email', label: 'Email', type: 'email' },
        { key: 'phone', label: 'Phone' },
      ]}
      onSubmit={async (v) => {
        if (!String(v.name ?? '').trim()) return 'Enter a name.'
        const created = await contactsApi.create({
          group: v.group as (typeof CONTACT_GROUPS)[number],
          name: String(v.name).trim(),
          organisation: String(v.organisation ?? '') || null,
          email: String(v.email ?? '') || null,
          phone: String(v.phone ?? '') || null,
        })
        await qc.invalidateQueries({ queryKey: ['contacts'] })
        toast(`Contact ${created.name} added`)
        onClose()
        navigate(`/relations?contact=${created.id}`)
      }}
      onClose={onClose}
    />
  )
}

function AnnouncementCreate({ onClose }: { onClose: () => void }) {
  const qc = useQueryClient()
  const { toast } = useFeedback()
  return (
    <FormDialog
      title="New announcement"
      fields={[
        { key: 'title', label: 'Title' },
        { key: 'body', label: 'Message', type: 'area' },
      ]}
      onSubmit={async (v) => {
        const title = String(v.title ?? '').trim()
        const body = String(v.body ?? '').trim()
        if (!title || !body) return 'Enter a title and a message.'
        const created = await announcementsApi.create({ title, body, publish_at: null })
        await qc.invalidateQueries({ queryKey: ['announcements'] })
        toast(created.status === 'Pending' ? 'Your announcement will go live after an admin approves it.' : 'Announcement posted.')
        onClose()
      }}
      onClose={onClose}
    />
  )
}

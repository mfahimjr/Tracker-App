import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { ApiError } from '../../api/client'
import { assistantApi, type Proposal } from '../../api/ai'
import { Badge, Button } from '../../components/ui'
import { useProjects } from '../../hooks/useProjects'
import { useUserOptions } from '../../hooks/useUserOptions'

const LABELS: Record<string, string> = {
  text: 'What', title: 'Title', project_id: 'Project', owner_id: 'Owner', due: 'Due', priority: 'Priority',
  remind_at: 'When (Malaysia time)', recipient_id: 'For', type: 'Leave type', from: 'From', to: 'To', period: 'Period',
  reason: 'Reason', starts_at: 'Starts (Malaysia time)', ends_at: 'Ends', agenda: 'Agenda', location: 'Location',
  attendee_user_ids: 'Attendees', owner_hint: 'Suggested owner', description: 'Details',
}

// Keys refreshed after a confirmed change, so the new item shows wherever it is listed.
const AFTER_CONFIRM = ['tasks', 'project', 'projects', 'reminders', 'calendar', 'meetings', 'meeting', 'dashboard-summary']

function display(key: string, value: unknown, names: Map<number, string>, projects: Map<string, string>): string {
  if (value === null || value === undefined || value === '') return '-'
  if (key === 'project_id') return projects.get(String(value)) ?? `#${value}`
  if ((key === 'owner_id' || key === 'recipient_id') && typeof value === 'number') return names.get(value) ?? `#${value}`
  if (Array.isArray(value)) return value.map((v) => (typeof v === 'number' ? names.get(v) ?? `#${v}` : String(v))).join(', ')
  if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return value.replace('T', ' ')
  return String(value)
}

// Requirement 7.5: what would happen, Confirm and Dismiss, and the outcome. Nothing is saved before Confirm.
export function ProposalCard({ proposal, onChange }: { proposal: Proposal; onChange?: (p: Proposal) => void }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const users = useUserOptions()
  const isTask = proposal.type === 'create_action_item'
  const projects = useProjects(isTask ? { per_page: 100, sort: 'name' } : { per_page: 1 })
  const [current, setCurrent] = useState(proposal)
  const [projectId, setProjectId] = useState(String(proposal.params.project_id ?? ''))
  const [ownerId, setOwnerId] = useState(String(proposal.params.owner_id ?? ''))
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const names = new Map((users.data ?? []).map((u) => [u.id, u.name]))
  const projectNames = new Map((projects.data?.projects ?? []).map((p) => [String(p.id), p.name]))
  const open = current.status === 'open'

  function update(next: Proposal) {
    setCurrent(next)
    onChange?.(next)
  }

  async function confirm() {
    setBusy(true)
    setError(null)
    try {
      const overrides = isTask ? { project_id: projectId ? Number(projectId) : null, owner_id: ownerId ? Number(ownerId) : null } : undefined
      const res = await assistantApi.confirm(current.id, overrides)
      update(res.data)
      await Promise.all(AFTER_CONFIRM.map((k) => qc.invalidateQueries({ queryKey: [k] })))
      // A leave draft is never submitted: it opens the normal form, filled in.
      if (res.result.kind === 'leave_draft') {
        const prefill = (res.result.prefill ?? {}) as Record<string, string>
        navigate(`/leave?new=1&${new URLSearchParams(prefill).toString()}`)
      }
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'Could not do that. Try again.')
    } finally {
      setBusy(false)
    }
  }

  async function dismiss() {
    setBusy(true)
    try {
      update(await assistantApi.dismiss(current.id))
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Could not dismiss it.')
    } finally {
      setBusy(false)
    }
  }

  const shown = Object.entries(current.params).filter(([k]) => !(isTask && open && (k === 'project_id' || k === 'owner_id')))

  return (
    <div className="rounded-lg border border-ac/40 bg-acs/40 p-2.5 text-sm" data-testid="proposal-card">
      <div className="mb-1 flex items-center justify-between gap-2">
        <span className="font-semibold">{current.label}</span>
        {current.status === 'open' && <Badge tone="info">Needs your OK</Badge>}
        {current.status === 'confirmed' && <Badge tone="success">Done</Badge>}
        {current.status === 'dismissed' && <Badge>Dismissed</Badge>}
        {current.status === 'expired' && <Badge tone="warning">Expired</Badge>}
      </div>
      <dl className="grid grid-cols-[auto_1fr] gap-x-2 gap-y-0.5">
        {shown.map(([k, v]) => (
          <div key={k} className="contents">
            <dt className="text-mu">{LABELS[k] ?? k}</dt>
            <dd className="break-words">{display(k, v, names, projectNames)}</dd>
          </div>
        ))}
      </dl>
      {isTask && open && (
        <div className="mt-2 grid gap-1.5 sm:grid-cols-2">
          <label className="text-xs text-mu">
            Project
            <select value={projectId} onChange={(e) => setProjectId(e.target.value)} className="mt-0.5 w-full rounded-md border border-bd bg-card px-2 py-1 text-sm text-tx">
              <option value="">Choose a project</option>
              {(projects.data?.projects ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
          </label>
          <label className="text-xs text-mu">
            Owner
            <select value={ownerId} onChange={(e) => setOwnerId(e.target.value)} className="mt-0.5 w-full rounded-md border border-bd bg-card px-2 py-1 text-sm text-tx">
              <option value="">No owner</option>
              {(users.data ?? []).map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
          </label>
        </div>
      )}
      {error && <p role="alert" className="mt-1.5 text-xs text-danger">{error}</p>}
      {open && (
        <div className="mt-2 flex justify-end gap-1.5">
          <Button disabled={busy} onClick={() => void dismiss()}>Dismiss</Button>
          <Button variant="primary" disabled={busy || (isTask && !projectId)} onClick={() => void confirm()}>
            {current.type === 'draft_leave' ? 'Open the form' : 'Confirm'}
          </Button>
        </div>
      )}
      {current.status === 'expired' && <p className="mt-1 text-xs text-mu">This suggestion expired. Ask again to get a new one.</p>}
    </div>
  )
}

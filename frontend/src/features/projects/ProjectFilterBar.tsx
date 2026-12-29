import { useEffect, useState } from 'react'
import type { ProjectParams } from '../../api/projects'
import { STAGES } from '../../config/lifecycle'
import { useUserOptions } from '../../hooks/useUserOptions'

// Values match the backend status filter (ProjectController::applyStatus).
const STATUS_FILTERS = [
  { value: '', label: 'All statuses' },
  { value: 'ongoing', label: 'Ongoing' },
  { value: 'overdue', label: 'Overdue' },
  { value: 'on_hold', label: 'On hold' },
  { value: 'upcoming', label: 'Upcoming' },
  { value: 'completed', label: 'Completed' },
]

// Keys of ProjectController::SORTS.
const SORTS = [
  { value: '', label: 'Default order' },
  { value: 'name', label: 'Name' },
  { value: 'client', label: 'Client' },
  { value: 'deadline', label: 'Deadline' },
  { value: 'start', label: 'Start date' },
  { value: 'created_at', label: 'Created' },
]

export const FIELD = 'rounded-lg border border-bd bg-card px-3 py-2 text-sm text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

interface Props {
  params: ProjectParams
  onChange: (change: Partial<ProjectParams>) => void
}

// Every control writes to the URL through onChange, so reload and shared links restore it (spec 2.3).
// Text boxes wait 300 ms before they reach the URL and the API.
export function ProjectFilterBar({ params, onChange }: Props) {
  const owners = useUserOptions()
  return (
    <div className="mb-4 flex flex-wrap gap-2">
      <DebouncedInput label="Search projects" type="search" placeholder="Search by project or client" value={params.search ?? ''} onCommit={(v) => onChange({ search: v || undefined })} className={`${FIELD} min-w-56 flex-1`} />
      <select aria-label="Filter by status" value={params.status ?? ''} onChange={(e) => onChange({ status: e.target.value || undefined })} className={FIELD}>
        {STATUS_FILTERS.map((s) => (
          <option key={s.value} value={s.value}>{s.label}</option>
        ))}
      </select>
      <select aria-label="Filter by stage" value={params.stage ?? ''} onChange={(e) => onChange({ stage: e.target.value === '' ? undefined : Number(e.target.value) })} className={FIELD}>
        <option value="">All stages</option>
        {STAGES.map((s, i) => (
          <option key={s} value={i}>{s}</option>
        ))}
      </select>
      <select aria-label="Filter by owner" value={params.owner ?? ''} onChange={(e) => onChange({ owner: e.target.value === '' ? undefined : Number(e.target.value) })} className={FIELD}>
        <option value="">All owners</option>
        {(owners.data ?? []).map((o) => (
          <option key={o.id} value={o.id}>{o.name}</option>
        ))}
      </select>
      <DebouncedInput label="Filter by client" type="text" placeholder="Client" value={params.client ?? ''} onCommit={(v) => onChange({ client: v || undefined })} className={`${FIELD} w-36`} />
      <label className="flex items-center gap-1.5 text-sm text-mu">
        Deadline from
        <input type="date" value={params.deadline_from ?? ''} onChange={(e) => onChange({ deadline_from: e.target.value || undefined })} className={FIELD} />
      </label>
      <label className="flex items-center gap-1.5 text-sm text-mu">
        to
        <input type="date" value={params.deadline_to ?? ''} onChange={(e) => onChange({ deadline_to: e.target.value || undefined })} className={FIELD} />
      </label>
      <select aria-label="Sort by" value={params.sort ?? ''} onChange={(e) => onChange({ sort: e.target.value || undefined, direction: e.target.value ? params.direction : undefined })} className={FIELD}>
        {SORTS.map((s) => (
          <option key={s.value} value={s.value}>{s.label}</option>
        ))}
      </select>
      <select aria-label="Sort direction" value={params.direction ?? 'asc'} disabled={!params.sort} onChange={(e) => onChange({ direction: e.target.value as 'asc' | 'desc' })} className={FIELD}>
        <option value="asc">Ascending</option>
        <option value="desc">Descending</option>
      </select>
    </div>
  )
}

function DebouncedInput({ label, value, onCommit, ...rest }: { label: string; value: string; onCommit: (v: string) => void } & Omit<React.InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'>) {
  const [text, setText] = useState(value)
  // A change from outside (saved view applied, filters cleared) replaces the text.
  useEffect(() => setText(value), [value])
  useEffect(() => {
    if (text === value) return
    const timer = setTimeout(() => onCommit(text), 300)
    return () => clearTimeout(timer)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [text])
  return <input aria-label={label} value={text} onChange={(e) => setText(e.target.value)} {...rest} />
}
import { useState, type FormEvent } from 'react'
import { ApiError } from '../../api/client'
import type { ProjectParams } from '../../api/projects'
import type { SavedViewFilters } from '../../api/projectViews'
import { Button } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { useDeleteView, useRenameView, useSaveView, useSavedViews } from '../../hooks/useProjectViews'
import { FIELD } from './ProjectFilterBar'
import type { ProjectViewKey } from './views/useProjectView'

// URL params <-> stored filter values. The API names the owner filter owner_id, the URL says owner.
export function toSavedFilters(params: ProjectParams, view: ProjectViewKey): SavedViewFilters {
  const f: SavedViewFilters = { view }
  if (params.search) f.search = params.search
  if (params.status) f.status = params.status
  if (params.stage !== undefined) f.stage = params.stage
  if (params.owner !== undefined) f.owner_id = params.owner
  if (params.client) f.client = params.client
  if (params.deadline_from) f.deadline_from = params.deadline_from
  if (params.deadline_to) f.deadline_to = params.deadline_to
  if (params.sort) f.sort = params.sort
  if (params.direction) f.direction = params.direction
  return f
}

export function fromSavedFilters(f: SavedViewFilters): { params: ProjectParams; view: ProjectViewKey | undefined } {
  const params: ProjectParams = {}
  if (f.search) params.search = f.search
  if (f.status) params.status = f.status
  if (f.stage !== undefined && f.stage !== null) params.stage = f.stage
  if (f.owner_id !== undefined && f.owner_id !== null) params.owner = f.owner_id
  if (f.client) params.client = f.client
  if (f.deadline_from) params.deadline_from = f.deadline_from
  if (f.deadline_to) params.deadline_to = f.deadline_to
  if (f.sort) params.sort = f.sort
  if (f.direction) params.direction = f.direction
  return { params, view: f.view }
}

interface Props {
  params: ProjectParams
  view: ProjectViewKey
  onApply: (params: ProjectParams, view: ProjectViewKey | undefined) => void
}

export function SavedViewsMenu({ params, view, onApply }: Props) {
  const [open, setOpen] = useState(false)
  const [name, setName] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [renaming, setRenaming] = useState<{ id: number; name: string } | null>(null)
  const views = useSavedViews()
  const save = useSaveView()
  const rename = useRenameView()
  const del = useDeleteView()
  const { confirm } = useFeedback()

  const fieldError = (e: unknown) => {
    if (e instanceof ApiError && e.status === 422) return e.errors.name?.[0] ?? e.errors.filters?.[0] ?? e.message
    return null
  }

  async function submit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      await save.mutateAsync({ name: name.trim(), filters: toSavedFilters(params, view) })
      setName('')
    } catch (err) {
      setError(fieldError(err))
    }
  }

  async function submitRename(e: FormEvent) {
    e.preventDefault()
    if (!renaming) return
    setError(null)
    try {
      await rename.mutateAsync({ id: renaming.id, name: renaming.name.trim() })
      setRenaming(null)
    } catch (err) {
      setError(fieldError(err))
    }
  }

  return (
    <div className="relative">
      <Button aria-expanded={open} aria-controls="saved-views-panel" onClick={() => setOpen((o) => !o)}>
        Saved views{views.data ? ` (${views.data.length})` : ''}
      </Button>
      {open && (
        <div
          id="saved-views-panel"
          role="region"
          aria-label="Saved views"
          onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}
          className="absolute right-0 z-30 mt-1 w-80 rounded-xl border border-bd bg-card p-3 shadow-pop"
        >
          {views.isPending && <p className="text-sm text-mu">Loading…</p>}
          {views.isError && <p role="alert" className="text-sm text-danger">Could not load saved views.</p>}
          {views.data && views.data.length === 0 && <p className="mb-2 text-sm text-mu">No saved views yet.</p>}
          <ul className="mb-3 flex flex-col gap-1">
            {(views.data ?? []).map((v) =>
              renaming?.id === v.id ? (
                <li key={v.id}>
                  <form onSubmit={(e) => void submitRename(e)} className="flex gap-1">
                    <input aria-label="New name" value={renaming.name} maxLength={60} onChange={(e) => setRenaming({ id: v.id, name: e.target.value })} className={`${FIELD} min-w-0 flex-1`} />
                    <Button type="submit" variant="primary">Save</Button>
                    <Button onClick={() => setRenaming(null)}>Cancel</Button>
                  </form>
                </li>
              ) : (
                <li key={v.id} className="flex items-center justify-between gap-1">
                  <Button variant="ghost" className="min-w-0 flex-1 truncate !text-left" onClick={() => { const r = fromSavedFilters(v.filters); onApply(r.params, r.view); setOpen(false) }}>
                    {v.name}
                  </Button>
                  <Button variant="ghost" aria-label={`Rename ${v.name}`} onClick={() => { setError(null); setRenaming({ id: v.id, name: v.name }) }}>Rename</Button>
                  <Button variant="danger" aria-label={`Delete ${v.name}`} onClick={async () => { if (await confirm(`Delete the saved view "${v.name}"?`)) del.mutate(v.id) }}>Delete</Button>
                </li>
              ),
            )}
          </ul>
          <form onSubmit={(e) => void submit(e)} className="flex flex-col gap-1.5 border-t border-bd pt-2">
            <label className="text-xs text-mu" htmlFor="saved-view-name">Save the current filters as</label>
            <div className="flex gap-1">
              <input id="saved-view-name" value={name} maxLength={60} onChange={(e) => setName(e.target.value)} placeholder="View name" aria-invalid={error ? true : undefined} className={`${FIELD} min-w-0 flex-1`} />
              <Button type="submit" variant="primary" disabled={!name.trim() || save.isPending}>Save</Button>
            </div>
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
          </form>
        </div>
      )}
    </div>
  )
}
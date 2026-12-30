import { useState } from 'react'
import type { TaskDto } from '../../../api/tasks'
import { Avatar } from '../../../components/Avatar'
import { Button, Card } from '../../../components/ui'
import { useAddMember, useRemoveMember } from '../../../hooks/useTaskDetails'
import { useUserOptions } from '../../../hooks/useUserOptions'
import type { Project } from '../../../store/types'
import { FIELD } from '../ProjectFilterBar'

// Spec 3.6: owner and members with Avatar, project role and open action item count.
// The owner and Managers add or remove members; the API only accepts active users.
export function TeamTab({ project: p, tasks, canManageMembers }: { project: Project; tasks: TaskDto[]; canManageMembers: boolean }) {
  const users = useUserOptions()
  const add = useAddMember()
  const remove = useRemoveMember()
  const [pick, setPick] = useState('')
  const name = (id: number) => users.data?.find((u) => u.id === id)?.name ?? 'Unavailable'
  const open = (id: number) => tasks.filter((t) => !t.done && t.owner?.id === id).length
  const people = [
    ...(p.ownerId ? [{ id: p.ownerId, name: p.ownerName || name(p.ownerId), role: 'Owner' }] : []),
    ...(p.memberIds ?? []).filter((id) => id !== p.ownerId).map((id) => ({ id, name: name(id), role: 'Member' })),
  ]
  const candidates = (users.data ?? []).filter((u) => u.id !== p.ownerId && !(p.memberIds ?? []).includes(u.id))
  return (
    <Card>
      <ul className="flex flex-col">
        {people.length === 0 && <li className="text-sm text-mu">No owner or members yet.</li>}
        {people.map((m) => (
          <li key={m.id} className="flex flex-wrap items-center gap-3 border-b border-bd py-2 last:border-b-0">
            <Avatar name={m.name} />
            <span className="min-w-0 flex-1">
              <span className="block font-medium">{m.name}</span>
              <span className="block text-xs text-mu">{m.role} · {open(m.id)} open action {open(m.id) === 1 ? 'item' : 'items'}</span>
            </span>
            {canManageMembers && m.role === 'Member' && (
              <Button variant="danger" aria-label={`Remove ${m.name}`} disabled={remove.isPending} onClick={() => remove.mutate({ projectId: Number(p.id), userId: m.id })}>Remove</Button>
            )}
          </li>
        ))}
      </ul>
      {canManageMembers && (
        <form
          className="mt-3 flex flex-wrap gap-2 border-t border-bd pt-3"
          onSubmit={(e) => {
            e.preventDefault()
            if (!pick) return
            add.mutate({ projectId: Number(p.id), userId: Number(pick) }, { onSuccess: () => setPick('') })
          }}
        >
          <select aria-label="Add member" value={pick} onChange={(e) => setPick(e.target.value)} className={FIELD}>
            <option value="">Add a member…</option>
            {candidates.map((u) => (
              <option key={u.id} value={u.id}>{u.name}</option>
            ))}
          </select>
          <Button type="submit" variant="primary" disabled={!pick || add.isPending}>Add</Button>
        </form>
      )}
    </Card>
  )
}
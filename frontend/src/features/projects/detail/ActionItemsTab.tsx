import { useState } from 'react'
import type { TaskDto } from '../../../api/tasks'
import { useAuth } from '../../../auth/useAuth'
import { Button, Card, ErrorState, Skeleton, TableScroll, Tag, td, th } from '../../../components/ui'
import { useFeedback } from '../../../feedback/useFeedback'
import { useDeleteTask, useUpdateTask } from '../../../hooks/useTasks'
import { fmtDate } from '../../../lib/format'
import { taskOverdueText } from '../deadline'
import { FIELD } from '../ProjectFilterBar'
import type { UseQueryResult } from '@tanstack/react-query'

export function taskStatus(t: TaskDto): { text: string; color: string; key: 'done' | 'overdue' | 'open' } {
  if (t.done) return { text: 'Done', color: 'var(--s0)', key: 'done' }
  const overdue = taskOverdueText(t)
  if (overdue) return { text: overdue, color: 'var(--s2)', key: 'overdue' }
  return { text: 'Open', color: 'var(--s3)', key: 'open' }
}

interface Props {
  tasks: UseQueryResult<TaskDto[]>
  onOpen: (id: number) => void
  onEdit: (t: TaskDto) => void
}

// Spec 3.5: the project's action items with owner, status and priority filters. Selecting one opens the drawer.
export function ActionItemsTab({ tasks, onOpen, onEdit }: Props) {
  const { user } = useAuth()
  const canManage = user?.role !== 'Staff'
  const { confirm } = useFeedback()
  const updateTask = useUpdateTask()
  const deleteTask = useDeleteTask()
  const [owner, setOwner] = useState('')
  const [status, setStatus] = useState('')
  const [priority, setPriority] = useState('')

  const all = tasks.data ?? []
  const owners = [...new Map(all.filter((t) => t.owner).map((t) => [t.owner!.id, t.owner!.name])).entries()]
  const list = all.filter(
    (t) =>
      (!owner || (owner === 'none' ? !t.owner : String(t.owner?.id) === owner)) &&
      (!status || taskStatus(t).key === status) &&
      (!priority || t.priority === priority),
  )
  // Staff may change only their own tasks (spec 9.5) and may not delete any.
  const canEdit = (t: TaskDto) => canManage || t.owner?.id === user?.id

  async function remove(t: TaskDto) {
    if (!(await confirm(`Delete the action item "${t.text}"?`))) return
    await deleteTask.mutateAsync(String(t.id)).catch(() => undefined)
  }

  return (
    <Card>
      <div className="mb-3 flex flex-wrap gap-2">
        <select aria-label="Filter by owner" value={owner} onChange={(e) => setOwner(e.target.value)} className={FIELD}>
          <option value="">All owners</option>
          <option value="none">Unassigned</option>
          {owners.map(([id, name]) => (
            <option key={id} value={id}>{name}</option>
          ))}
        </select>
        <select aria-label="Filter by status" value={status} onChange={(e) => setStatus(e.target.value)} className={FIELD}>
          <option value="">All statuses</option>
          <option value="open">Open</option>
          <option value="overdue">Overdue</option>
          <option value="done">Done</option>
        </select>
        <select aria-label="Filter by priority" value={priority} onChange={(e) => setPriority(e.target.value)} className={FIELD}>
          <option value="">All priorities</option>
          {['High', 'Medium', 'Low'].map((p) => (
            <option key={p} value={p}>{p}</option>
          ))}
        </select>
      </div>
      {tasks.isPending && <Skeleton className="h-32" />}
      {tasks.isError && <ErrorState title="Could not load action items" onRetry={() => void tasks.refetch()} />}
      {tasks.isSuccess && (
        <TableScroll>
          <table className="w-full min-w-160 border-collapse">
            <thead>
              <tr>
                {['', 'Action item', 'Owner', 'Due', 'Priority', 'Status', ''].map((h, i) => (
                  <th key={i} className={th}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {list.length === 0 && (
                <tr><td colSpan={7} className="py-3 text-mu">{all.length === 0 ? 'No action items yet. Add the first one.' : 'No action items match these filters.'}</td></tr>
              )}
              {list.map((t) => {
                const s = taskStatus(t)
                return (
                  <tr key={t.id}>
                    <td className={td}>
                      <input
                        type="checkbox"
                        aria-label={`Mark "${t.text}" done`}
                        checked={t.done}
                        disabled={!canEdit(t) || updateTask.isPending}
                        className="size-4.5"
                        onChange={(e) => updateTask.mutate({ id: String(t.id), input: { done: e.target.checked } })}
                      />
                    </td>
                    <td className={td}>
                      <button type="button" className="cursor-pointer text-left font-medium hover:underline" onClick={() => onOpen(t.id)}>{t.text}</button>
                    </td>
                    <td className={td}>{t.owner?.name ?? '-'}</td>
                    <td className={td}>{fmtDate(t.due)}</td>
                    <td className={td}>{t.priority}</td>
                    <td className={td}><Tag color={s.color}>{s.text}</Tag></td>
                    <td className={td + ' whitespace-nowrap'}>
                      {canEdit(t) && <Button variant="ghost" onClick={() => onEdit(t)}>Edit</Button>}
                      {canManage && <Button variant="danger" onClick={() => void remove(t)}>Delete</Button>}
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </TableScroll>
      )}
    </Card>
  )
}
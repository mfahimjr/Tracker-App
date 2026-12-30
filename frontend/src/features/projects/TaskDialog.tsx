import { useMemo } from 'react'
import { FormDialog, type FieldDef, type FormValues } from '../../components/FormDialog'
import type { TaskDto, TaskPriority } from '../../api/tasks'
import { useCreateTask, useUpdateTask } from '../../hooks/useTasks'
import { useUserOptions } from '../../hooks/useUserOptions'

const PRIORITIES: readonly TaskPriority[] = ['Low', 'Medium', 'High']

// Create or edit an action item through the API. Backend field errors show next to each field.
export function TaskDialog({ projectId, task, onClose }: { projectId: string; task?: TaskDto; onClose: () => void }) {
  const users = useUserOptions()
  const create = useCreateTask()
  const update = useUpdateTask()

  const fields = useMemo<FieldDef[]>(
    () => [
      { key: 'text', label: 'Action item' },
      {
        key: 'owner_id',
        label: 'Owner',
        type: 'select',
        choices: [{ value: '', label: 'Unassigned' }, ...(users.data ?? []).map((u) => ({ value: String(u.id), label: u.name }))],
      },
      { key: 'due', label: 'Due date', type: 'date' },
      { key: 'priority', label: 'Priority', type: 'select', options: PRIORITIES },
      { key: 'done', label: 'Completed', type: 'check' },
    ],
    [users.data],
  )

  if (users.isPending) return null

  async function save(values: FormValues) {
    const input = {
      text: String(values.text).trim(),
      owner_id: values.owner_id ? Number(values.owner_id) : null,
      due: String(values.due) || null,
      priority: values.priority as TaskPriority,
      done: Boolean(values.done),
    }
    if (task) await update.mutateAsync({ id: String(task.id), input })
    else await create.mutateAsync({ projectId, input })
    onClose()
  }

  return (
    <FormDialog
      title={task ? 'Edit action item' : 'New action item'}
      fields={fields}
      initial={
        task
          ? { text: task.text, owner_id: task.owner ? String(task.owner.id) : '', due: task.due ?? '', priority: task.priority, done: task.done }
          : { owner_id: '', due: '', priority: 'Medium', done: false }
      }
      onSubmit={save}
      onClose={onClose}
    />
  )
}

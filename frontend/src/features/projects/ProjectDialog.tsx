import { useMemo } from 'react'
import { useAuth } from '../../auth/useAuth'
import { FormDialog, type FieldDef, type FormValues } from '../../components/FormDialog'
import { STAGES, STAGE_STATUSES } from '../../config/lifecycle'
import { useCreateProject, useUpdateProject } from '../../hooks/useProjects'
import { useUserOptions } from '../../hooks/useUserOptions'
import { today } from '../../lib/format'
import type { Project } from '../../store/types'

// Create or edit a project through the API. Validation messages come back from the backend
// (ApiError.errors) and FormDialog shows them next to each field (spec 10.9).
export function ProjectDialog({ project, onClose }: { project?: Project; onClose: () => void }) {
  const { user } = useAuth()
  const users = useUserOptions()
  const create = useCreateProject()
  const update = useUpdateProject()

  const fields = useMemo<FieldDef[]>(
    () => [
      { key: 'name', label: 'Project name' },
      { key: 'client', label: 'Client / organisation' },
      { key: 'description', label: 'Description', type: 'area' },
      {
        key: 'owner_id',
        label: 'Owner',
        type: 'select',
        choices: [{ value: '', label: 'No owner' }, ...(users.data ?? []).map((u) => ({ value: String(u.id), label: u.name }))],
      },
      { key: 'start', label: 'Start date', type: 'date' },
      { key: 'deadline', label: 'Deadline', type: 'date' },
      { key: 'stages', label: 'Lifecycle status per stage', type: 'stages', options: STAGE_STATUSES, stageOptions: STAGES },
    ],
    [users.data],
  )

  // Wait for the owner list so the select starts on the right value.
  if (users.isPending) return null

  async function save(values: FormValues) {
    const input = {
      name: String(values.name).trim(),
      client: String(values.client).trim(),
      description: String(values.description).trim() || null,
      owner_id: values.owner_id ? Number(values.owner_id) : null,
      start: String(values.start) || null,
      deadline: String(values.deadline) || null,
      stages: values.stages as number[],
    }
    // Rejections (422) propagate to FormDialog, which maps them to fields and keeps the dialog open.
    if (project) await update.mutateAsync({ id: project.id, input })
    else await create.mutateAsync(input)
    onClose()
  }

  return (
    <FormDialog
      title={project ? 'Edit project' : 'New project'}
      fields={fields}
      initial={
        project
          ? {
              name: project.name,
              client: project.client,
              description: project.description ?? '',
              owner_id: project.ownerId ? String(project.ownerId) : '',
              start: project.start ?? '',
              deadline: project.deadline ?? '',
              stages: project.stages,
            }
          : { start: today(), owner_id: user ? String(user.id) : '' }
      }
      onSubmit={save}
      onClose={onClose}
    />
  )
}

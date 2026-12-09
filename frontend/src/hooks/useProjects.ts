import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError } from '../api/client'
import { projectsApi, type ProjectInput, type ProjectParams } from '../api/projects'
import type { StageStatus } from '../config/lifecycle'
import { useFeedback } from '../feedback/useFeedback'

export const projectKeys = {
  list: (params: ProjectParams) => ['projects', params] as const,
  detail: (id: string) => ['project', id] as const,
}

// Queries that depend on project or task data. Invalidated after every write.
export function useInvalidateProjectData() {
  const qc = useQueryClient()
  return () =>
    Promise.all(
      ['projects', 'project', 'tasks', 'dashboard-summary', 'calendar'].map((k) => qc.invalidateQueries({ queryKey: [k] })),
    )
}

export function errorMessage(e: unknown): string {
  if (e instanceof ApiError) return e.status === 403 ? 'You do not have permission.' : e.message
  return 'Something went wrong. Try again.'
}

export function useProjects(params: ProjectParams = {}) {
  return useQuery({ queryKey: projectKeys.list(params), queryFn: () => projectsApi.list(params) })
}

export function useProject(id: string | undefined) {
  return useQuery({ queryKey: projectKeys.detail(id ?? ''), queryFn: () => projectsApi.get(id!), enabled: !!id })
}

// Wraps a mutation with invalidation and success/failure toasts. 422 errors are left to the caller's form.
function useProjectMutation<V, R>(fn: (v: V) => Promise<R>, success: string) {
  const invalidate = useInvalidateProjectData()
  const { toast } = useFeedback()
  return useMutation({
    mutationFn: fn,
    onSuccess: async () => {
      await invalidate()
      toast(success)
    },
    onError: (e) => {
      if (!(e instanceof ApiError && e.status === 422)) toast(errorMessage(e))
    },
  })
}

export const useCreateProject = () =>
  useProjectMutation((input: ProjectInput) => projectsApi.create(input), 'Project created')

export const useUpdateProject = () =>
  useProjectMutation(
    ({ id, input }: { id: string; input: Partial<ProjectInput> }) => projectsApi.update(id, input),
    'Project updated',
  )

export const useDeleteProject = () => useProjectMutation((id: string) => projectsApi.remove(id), 'Project deleted')

export const useSetStage = () =>
  useProjectMutation(
    ({ id, stage, status }: { id: string; stage: number; status: StageStatus }) =>
      projectsApi.setStage(id, stage, status),
    'Stage updated',
  )

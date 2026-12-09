import { useMutation, useQuery } from '@tanstack/react-query'
import { ApiError } from '../api/client'
import { tasksApi, type TaskInput } from '../api/tasks'
import { useFeedback } from '../feedback/useFeedback'
import { errorMessage, useInvalidateProjectData } from './useProjects'

export function useTasks(projectId: string | undefined) {
  return useQuery({
    queryKey: ['tasks', projectId ?? ''],
    queryFn: () => tasksApi.list(projectId!),
    enabled: !!projectId,
  })
}

// Task writes change project task counts, the dashboard and the calendar, so they share project invalidation.
function useTaskMutation<V, R>(fn: (v: V) => Promise<R>, success: string) {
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

export const useCreateTask = () =>
  useTaskMutation(
    ({ projectId, input }: { projectId: string; input: TaskInput }) => tasksApi.create(projectId, input),
    'Task added',
  )

export const useUpdateTask = () =>
  useTaskMutation(({ id, input }: { id: string; input: Partial<TaskInput> }) => tasksApi.update(id, input), 'Task updated')

export const useDeleteTask = () => useTaskMutation((id: string) => tasksApi.remove(id), 'Task deleted')

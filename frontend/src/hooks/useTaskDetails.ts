import { useQuery } from '@tanstack/react-query'
import { projectMembersApi, taskDetailsApi } from '../api/taskDetails'
import { useApiMutation } from './useApiMutation'

export const useSubtasks = (taskId: number | undefined) =>
  useQuery({ queryKey: ['subtasks', taskId], queryFn: () => taskDetailsApi.subtasks(taskId!), enabled: taskId !== undefined })

export const useComments = (taskId: number | undefined) =>
  useQuery({ queryKey: ['comments', taskId], queryFn: () => taskDetailsApi.comments(taskId!), enabled: taskId !== undefined })

export const useTaskHistory = (projectId: number | undefined, taskId: number | undefined) =>
  useQuery({
    queryKey: ['project-activity', projectId, 'task', taskId],
    queryFn: () => taskDetailsApi.history(projectId!, taskId!),
    enabled: projectId !== undefined && taskId !== undefined,
  })

export const useProjectActivity = (projectId: number | undefined, page: number, perPage = 25) =>
  useQuery({
    queryKey: ['project-activity', projectId, 'all', page, perPage],
    queryFn: () => taskDetailsApi.projectActivity(projectId!, page, perPage),
    enabled: projectId !== undefined,
  })

// Subtask and comment writes also change the history, so it is refetched too.
const SUBTASK_KEYS = ['subtasks', 'project-activity']
const COMMENT_KEYS = ['comments', 'project-activity']

export const useAddSubtask = () =>
  useApiMutation(({ taskId, text }: { taskId: number; text: string }) => taskDetailsApi.addSubtask(taskId, text), {
    invalidate: SUBTASK_KEYS,
    form: true,
  })
export const useUpdateSubtask = () =>
  useApiMutation(
    ({ taskId, id, input }: { taskId: number; id: number; input: { text?: string; done?: boolean } }) =>
      taskDetailsApi.updateSubtask(taskId, id, input),
    { invalidate: SUBTASK_KEYS },
  )
export const useRemoveSubtask = () =>
  useApiMutation(({ taskId, id }: { taskId: number; id: number }) => taskDetailsApi.removeSubtask(taskId, id), {
    invalidate: SUBTASK_KEYS,
  })

export const useAddComment = () =>
  useApiMutation(({ taskId, body }: { taskId: number; body: string }) => taskDetailsApi.addComment(taskId, body), {
    invalidate: COMMENT_KEYS,
    form: true,
  })
export const useUpdateComment = () =>
  useApiMutation(
    ({ taskId, id, body }: { taskId: number; id: number; body: string }) => taskDetailsApi.updateComment(taskId, id, body),
    { invalidate: COMMENT_KEYS, form: true },
  )
export const useRemoveComment = () =>
  useApiMutation(({ taskId, id }: { taskId: number; id: number }) => taskDetailsApi.removeComment(taskId, id), {
    invalidate: COMMENT_KEYS,
  })

export const useAddMember = () =>
  useApiMutation(({ projectId, userId }: { projectId: number; userId: number }) => projectMembersApi.add(projectId, userId), {
    invalidate: ['project', 'projects', 'project-activity', 'dashboard-summary'],
    success: 'Member added',
  })
export const useRemoveMember = () =>
  useApiMutation(({ projectId, userId }: { projectId: number; userId: number }) => projectMembersApi.remove(projectId, userId), {
    invalidate: ['project', 'projects', 'project-activity', 'dashboard-summary'],
    success: 'Member removed',
  })
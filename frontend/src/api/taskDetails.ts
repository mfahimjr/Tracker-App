import { api } from './client'

export interface SubtaskDto {
  id: number
  task_id: number
  text: string
  done: boolean
  position: number
}

export interface CommentDto {
  id: number
  task_id: number
  body: string
  author: { id: number; name: string } | null
  created_at: string
  updated_at: string
  can_edit: boolean
  can_delete: boolean
}

export interface ActivityChange {
  field: string
  old: string | null
  new: string | null
}

export interface ActivityDto {
  id: number
  event: string
  actor: { id: number; name: string } | null
  subject: { type: 'project' | 'stage' | 'task'; id: number | null; label: string }
  text: string
  changes: ActivityChange[]
  created_at: string
}

export interface ActivityPage {
  data: ActivityDto[]
  meta?: { current_page: number; last_page: number; per_page: number; total: number }
}

export const taskDetailsApi = {
  subtasks: async (taskId: number) => (await api.get<{ data: SubtaskDto[] }>(`/v1/tasks/${taskId}/subtasks`)).data,
  addSubtask: async (taskId: number, text: string) =>
    (await api.post<{ data: SubtaskDto }>(`/v1/tasks/${taskId}/subtasks`, { text })).data,
  updateSubtask: async (taskId: number, id: number, input: { text?: string; done?: boolean }) =>
    (await api.patch<{ data: SubtaskDto }>(`/v1/tasks/${taskId}/subtasks/${id}`, input)).data,
  removeSubtask: (taskId: number, id: number) => api.delete(`/v1/tasks/${taskId}/subtasks/${id}`),
  comments: async (taskId: number) => (await api.get<{ data: CommentDto[] }>(`/v1/tasks/${taskId}/comments`)).data,
  addComment: async (taskId: number, body: string) =>
    (await api.post<{ data: CommentDto }>(`/v1/tasks/${taskId}/comments`, { body })).data,
  updateComment: async (taskId: number, id: number, body: string) =>
    (await api.patch<{ data: CommentDto }>(`/v1/tasks/${taskId}/comments/${id}`, { body })).data,
  removeComment: (taskId: number, id: number) => api.delete(`/v1/tasks/${taskId}/comments/${id}`),
  // History of one action item, read from the project activity log (spec 5.9).
  history: (projectId: number, taskId: number) =>
    api.get<ActivityPage>(`/v1/projects/${projectId}/activity?task_id=${taskId}&per_page=50`),
  projectActivity: (projectId: number, page = 1, perPage = 25) =>
    api.get<ActivityPage>(`/v1/projects/${projectId}/activity?page=${page}&per_page=${perPage}`),
}

export const projectMembersApi = {
  add: async (projectId: number, userId: number) =>
    (await api.post<{ data: { id: number; name: string }[] }>(`/v1/projects/${projectId}/members`, { user_id: userId })).data,
  remove: (projectId: number, userId: number) => api.delete(`/v1/projects/${projectId}/members/${userId}`),
}
import { api } from './client'

export type TaskPriority = 'Low' | 'Medium' | 'High'

export interface TaskDto {
  id: number
  project_id: number
  text: string
  description: string | null
  owner: { id: number; name: string } | null
  due: string | null
  priority: TaskPriority
  done: boolean
  completed_at: string | null
}

export interface TaskInput {
  text: string
  description?: string | null
  owner_id?: number | null
  due?: string | null
  priority?: TaskPriority
  done?: boolean
}

export const tasksApi = {
  list: async (projectId: string | number) =>
    (await api.get<{ data: TaskDto[] }>(`/v1/projects/${projectId}/tasks`)).data,
  create: async (projectId: string | number, input: TaskInput) =>
    (await api.post<{ data: TaskDto }>(`/v1/projects/${projectId}/tasks`, input)).data,
  update: async (id: string | number, input: Partial<TaskInput>) =>
    (await api.patch<{ data: TaskDto }>(`/v1/tasks/${id}`, input)).data,
  remove: (id: string | number) => api.delete(`/v1/tasks/${id}`),
}

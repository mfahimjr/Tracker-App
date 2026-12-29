import { api } from './client'

// Filter values a Saved_View may hold. Never project data (spec 2.7). Keys match the backend allow-list.
export interface SavedViewFilters {
  view?: 'list' | 'board' | 'timeline'
  search?: string
  status?: string
  stage?: number
  owner_id?: number
  client?: string
  deadline_from?: string
  deadline_to?: string
  sort?: string
  direction?: 'asc' | 'desc'
}

export interface SavedViewDto {
  id: number
  name: string
  filters: SavedViewFilters
  created_at: string
}

type One = { data: SavedViewDto }

export const projectViewsApi = {
  list: async () => (await api.get<{ data: SavedViewDto[] }>('/v1/project-views')).data,
  create: async (name: string, filters: SavedViewFilters) =>
    (await api.post<One>('/v1/project-views', { name, filters })).data,
  rename: async (id: number, name: string) => (await api.patch<One>(`/v1/project-views/${id}`, { name })).data,
  remove: (id: number) => api.delete(`/v1/project-views/${id}`),
}
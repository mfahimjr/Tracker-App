import { api, queryString } from './client'
import type { Paginated } from './projects'

export type AnnouncementStatus = 'Pending' | 'Approved' | 'Rejected'

// Matches backend AnnouncementResource.
export interface AnnouncementDto {
  id: number
  title: string
  body: string
  author: { id: number; name: string } | null
  status: AnnouncementStatus
  pinned: boolean
  publish_at: string | null
  created_at: string | null
  can: { update: boolean; moderate: boolean }
}

export interface AnnouncementParams {
  search?: string
  status?: AnnouncementStatus
  page?: number
  per_page?: number
}

export interface AnnouncementInput {
  title: string
  body: string
  publish_at?: string | null
  pinned?: boolean
}

type One = { data: AnnouncementDto }

export const announcementsApi = {
  list: (params: AnnouncementParams = {}) => api.get<Paginated<AnnouncementDto>>(`/v1/announcements${queryString(params)}`),
  create: async (input: AnnouncementInput) => (await api.post<One>('/v1/announcements', input)).data,
  update: async (id: number, input: Partial<AnnouncementInput>) => (await api.patch<One>(`/v1/announcements/${id}`, input)).data,
  approve: async (id: number) => (await api.post<One>(`/v1/announcements/${id}/approve`)).data,
  reject: async (id: number) => (await api.post<One>(`/v1/announcements/${id}/reject`)).data,
  remove: (id: number) => api.delete(`/v1/announcements/${id}`),
}

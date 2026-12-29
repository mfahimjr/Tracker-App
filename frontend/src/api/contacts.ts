import type { CONTACT_GROUPS } from '../lib/constants'
import { api, queryString } from './client'
import type { Paginated } from './projects'

export type ContactGroup = (typeof CONTACT_GROUPS)[number]

// Matches backend ContactResource.
export interface ContactDto {
  id: number
  group: ContactGroup
  name: string
  designation: string | null
  department: string | null
  phone: string | null
  email: string | null
  organisation: string | null
  website: string | null
  address: string | null
  photo_url: string | null
  tags: string[]
  notes: string | null
  manager: { id: number; name: string } | null
  projects?: { id: number; name: string }[]
  last_interaction_at: string | null
  archived: boolean
  can_delete: boolean
}

export interface ContactParams {
  group?: ContactGroup
  search?: string
  archived?: boolean
  page?: number
  per_page?: number
}

export interface ContactInput {
  group: ContactGroup
  name: string
  designation?: string | null
  department?: string | null
  phone?: string | null
  email?: string | null
  organisation?: string | null
  website?: string | null
  address?: string | null
  tags?: string[]
  notes?: string | null
  manager_id?: number | null
  project_ids?: number[]
  archived?: boolean
}

type One = { data: ContactDto }

export const contactsApi = {
  list: (params: ContactParams = {}) => api.get<Paginated<ContactDto>>(`/v1/contacts${queryString(params)}`),
  create: async (input: ContactInput) => (await api.post<One>('/v1/contacts', input)).data,
  update: async (id: number, input: ContactInput) => (await api.put<One>(`/v1/contacts/${id}`, input)).data,
  remove: (id: number) => api.delete(`/v1/contacts/${id}`),
  uploadPhoto: async (id: number, file: File) => {
    const form = new FormData()
    form.append('photo', file)
    return (await api.post<One>(`/v1/contacts/${id}/photo`, form)).data
  },
  removePhoto: async (id: number) => (await api.delete<One>(`/v1/contacts/${id}/photo`)).data,
  exportUrl: (params: ContactParams) => `/api/v1/contacts/export${queryString({ ...params, page: undefined })}`,
}

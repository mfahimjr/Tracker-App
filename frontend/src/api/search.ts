import { api } from './client'

export interface SearchResult {
  type: 'project' | 'task' | 'contact' | 'reminder' | 'meeting'
  id: number
  title: string
  subtitle: string
  project_id?: number
}

export interface SearchResults {
  projects: SearchResult[]
  tasks: SearchResult[]
  contacts: SearchResult[]
  reminders: SearchResult[]
  meetings?: SearchResult[]
}

// Phase 2 completion, Requirement 19.
export const searchApi = {
  search: async (q: string) => (await api.get<{ data: SearchResults }>(`/v1/search?q=${encodeURIComponent(q)}`)).data,
}

export function resultPath(r: SearchResult): string {
  switch (r.type) {
    case 'project':
      return `/projects/${r.id}`
    case 'task':
      return `/projects/${r.project_id}?tab=action-items&task=${r.id}`
    case 'contact':
      return `/relations?contact=${r.id}`
    case 'reminder':
      return `/profile?reminder=${r.id}`
    case 'meeting':
      return `/meetings?meeting=${r.id}`
  }
}

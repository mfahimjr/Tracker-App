import { STAGES, STAGE_STATUSES, type StageStatus } from '../config/lifecycle'
import type { DerivedStatus, Project } from '../store/types'
import { api } from './client'
import type { TaskDto } from './tasks'

export interface ProjectStageDto {
  index: number
  name: string
  status: StageStatus
}

export interface ProjectDto {
  id: number
  code: string
  name: string
  client: string
  description: string | null
  owner: { id: number; name: string } | null
  members?: { id: number; name: string }[]
  start: string | null
  deadline: string | null
  stages: ProjectStageDto[]
  derived_status: DerivedStatus
  task_counts: { total: number; done: number }
  tasks?: TaskDto[]
}

export interface Paginated<T> {
  data: T[]
  meta?: { current_page: number; last_page: number; per_page: number; total: number }
}

// Filter and paging state of the Projects list. Also the query-string shape (spec 10.5).
export interface ProjectParams {
  search?: string
  status?: string
  stage?: number
  owner?: number
  client?: string
  deadline_from?: string
  deadline_to?: string
  sort?: string
  direction?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

// Payload for create and update. Stages are the frontend number[] form.
export interface ProjectInput {
  name: string
  client: string
  description?: string | null
  owner_id?: number | null
  member_ids?: number[]
  start: string | null
  deadline: string | null
  stages?: number[]
}

// API stages -> number[] of indexes into STAGE_STATUSES, so existing helpers keep working.
export function toProject(dto: ProjectDto): Project {
  const byIndex = new Map(dto.stages.map((s) => [s.index, s.status]))
  const stages = STAGES.map((_, i) => {
    const k = STAGE_STATUSES.indexOf(byIndex.get(i) ?? 'Not set')
    return k < 0 ? STAGE_STATUSES.length - 1 : k
  })
  return {
    id: String(dto.id),
    code: dto.code,
    name: dto.name,
    client: dto.client,
    description: dto.description,
    ownerId: dto.owner?.id ?? null,
    ownerName: dto.owner?.name ?? '',
    memberIds: (dto.members ?? []).map((m) => m.id),
    start: dto.start,
    deadline: dto.deadline,
    stages,
    derivedStatus: dto.derived_status,
    taskCounts: dto.task_counts,
    tasks: (dto.tasks ?? []).map((t) => ({
      id: String(t.id),
      text: t.text,
      owner: t.owner?.name ?? '',
      due: t.due,
      done: t.done,
    })),
  }
}

// number[] stages -> API stage statuses in order (inverse of toProject for the stage part).
export function fromStages(stages: number[]): StageStatus[] {
  return STAGES.map((_, i) => STAGE_STATUSES[stages[i]] ?? 'Not set')
}

export function fromProject(input: ProjectInput): Record<string, unknown> {
  const { stages, ...rest } = input
  return stages ? { ...rest, stages: fromStages(stages) } : rest
}

// Serialise filter state to a query string. Empty values are omitted.
export function serializeParams(p: ProjectParams): string {
  const q = new URLSearchParams()
  for (const [k, v] of Object.entries(p)) {
    if (v === undefined || v === null || v === '') continue
    q.set(k, String(v))
  }
  return q.toString()
}

const num = (v: string | null) => {
  if (v === null || v.trim() === '') return undefined
  const n = Number(v)
  return Number.isInteger(n) ? n : undefined
}

// Parse a query string (or URLSearchParams) back into filter state.
export function parseParams(input: string | URLSearchParams): ProjectParams {
  const q = typeof input === 'string' ? new URLSearchParams(input) : input
  const out: ProjectParams = {}
  const text = (k: string) => q.get(k) || undefined
  const search = text('search')
  const status = text('status')
  const sort = text('sort')
  const client = text('client')
  const deadlineFrom = text('deadline_from')
  const deadlineTo = text('deadline_to')
  const direction = q.get('direction')
  const stage = num(q.get('stage'))
  const owner = num(q.get('owner'))
  const page = num(q.get('page'))
  const perPage = num(q.get('per_page'))
  if (search) out.search = search
  if (status) out.status = status
  if (stage !== undefined) out.stage = stage
  if (owner !== undefined) out.owner = owner
  if (client) out.client = client
  if (deadlineFrom) out.deadline_from = deadlineFrom
  if (deadlineTo) out.deadline_to = deadlineTo
  if (sort) out.sort = sort
  if (direction === 'asc' || direction === 'desc') out.direction = direction
  if (page !== undefined) out.page = page
  if (perPage !== undefined) out.per_page = perPage
  return out
}

const path = (p: ProjectParams) => {
  const qs = serializeParams(p)
  return `/v1/projects${qs ? `?${qs}` : ''}`
}

export const projectsApi = {
  list: async (params: ProjectParams = {}) => {
    const res = await api.get<Paginated<ProjectDto>>(path(params))
    return { projects: res.data.map(toProject), meta: res.meta }
  },
  get: async (id: string | number) => toProject((await api.get<{ data: ProjectDto }>(`/v1/projects/${id}`)).data),
  create: async (input: ProjectInput) =>
    toProject((await api.post<{ data: ProjectDto }>('/v1/projects', fromProject(input))).data),
  update: async (id: string | number, input: Partial<ProjectInput>) =>
    toProject((await api.patch<{ data: ProjectDto }>(`/v1/projects/${id}`, fromProject(input as ProjectInput))).data),
  remove: (id: string | number) => api.delete(`/v1/projects/${id}`),
  setStage: async (id: string | number, stage: number, status: StageStatus) =>
    toProject((await api.patch<{ data: ProjectDto }>(`/v1/projects/${id}/stages/${stage}`, { status })).data),
}

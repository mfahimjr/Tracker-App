import { useEffect, useState } from 'react'
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { parseParams, serializeParams, type ProjectParams } from '../api/projects'
import type { TaskDto } from '../api/tasks'
import { useAuth } from '../auth/useAuth'
import { Button, Card, EmptyState, ErrorState, Skeleton, Tag, TableScroll, td, th } from '../components/ui'
import { STAGES, STAGE_STATUSES, type StageStatus } from '../config/lifecycle'
import { ProgressBar } from '../features/projects/ProgressBar'
import { ProjectDialog } from '../features/projects/ProjectDialog'
import { TaskDialog } from '../features/projects/TaskDialog'
import {
  currentStageIndex,
  deadlineInfo,
  lifecycleProgress,
  stageName,
  stageStatusName,
  taskOverdueText,
  taskProgress,
} from '../features/projects/deadline'
import { useFeedback } from '../feedback/useFeedback'
import { useDeleteProject, useProject, useProjects, useSetStage } from '../hooks/useProjects'
import { useDeleteTask, useTasks, useUpdateTask } from '../hooks/useTasks'
import { fmtDate } from '../lib/format'
import type { Project } from '../store/types'

const STATUS_COLOR = ['var(--s0)', 'var(--s1)', 'var(--s2)', 'var(--s3)', 'var(--s4)']

// Values match the backend status filter (ProjectController::applyStatus).
const STATUS_FILTERS = [
  { value: '', label: 'All statuses' },
  { value: 'ongoing', label: 'Ongoing' },
  { value: 'overdue', label: 'Overdue' },
  { value: 'on_hold', label: 'On hold' },
  { value: 'upcoming', label: 'Upcoming' },
  { value: 'completed', label: 'Completed' },
]

const SELECT = 'rounded-lg border border-bd bg-card px-3 py-2 text-sm text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

export default function ProjectsPage() {
  // The dashboard calendar links here with the project to open (see CalendarPanel).
  const location = useLocation()
  // Filters live in the URL so dashboard links such as ?status=overdue work (spec 10.5).
  // ?open=<project id> opens that project's detail view (calendar events, spec 12.7).
  const [searchParams, setSearchParams] = useSearchParams()
  const [openId, setOpenId] = useState<string | null>(
    searchParams.get('open') ?? (location.state as { openProjectId?: string } | null)?.openProjectId ?? null,
  )
  const [editing, setEditing] = useState<Project | 'new' | null>(null)
  const { user } = useAuth()
  const canManage = user?.role !== 'Staff'
  const { confirm } = useFeedback()
  const del = useDeleteProject()

  const params = parseParams(searchParams)
  const [searchText, setSearchText] = useState(params.search ?? '')

  function setFilters(change: Partial<ProjectParams>, keepPage = false) {
    const next = { ...parseParams(searchParams), ...change }
    if (!keepPage) delete next.page
    setSearchParams(serializeParams(next), { replace: true })
  }

  // Debounce the search box by 300 ms before it reaches the URL and the API.
  useEffect(() => {
    if (searchText === (params.search ?? '')) return
    const timer = setTimeout(() => setFilters({ search: searchText || undefined }), 300)
    return () => clearTimeout(timer)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchText])

  const query = useProjects(params)

  if (openId) return <ProjectDetail id={openId} onBack={() => setOpenId(null)} onEdit={setEditing} editing={editing} onCloseEdit={() => setEditing(null)} />

  const projects = query.data?.projects ?? []
  const meta = query.data?.meta
  const filtered = Boolean(params.search || params.status || params.stage !== undefined)

  async function remove(p: Project) {
    if (!(await confirm(`Delete the project "${p.name}" and all its action items?`))) return
    await del.mutateAsync(p.id).catch(() => undefined)
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <p className="text-mu">
          Track what needs doing for every project. Start dates, deadlines and action item due dates appear on the calendar.
        </p>
        {canManage && (
          <Button variant="primary" onClick={() => setEditing('new')}>
            + New project
          </Button>
        )}
      </div>

      <div className="mb-4 flex flex-wrap gap-2">
        <input
          type="search"
          aria-label="Search projects"
          placeholder="Search by project or client"
          value={searchText}
          onChange={(e) => setSearchText(e.target.value)}
          className={`${SELECT} min-w-56 flex-1`}
        />
        <select aria-label="Filter by status" value={params.status ?? ''} onChange={(e) => setFilters({ status: e.target.value || undefined })} className={SELECT}>
          {STATUS_FILTERS.map((s) => (
            <option key={s.value} value={s.value}>{s.label}</option>
          ))}
        </select>
        <select
          aria-label="Filter by stage"
          value={params.stage ?? ''}
          onChange={(e) => setFilters({ stage: e.target.value === '' ? undefined : Number(e.target.value) })}
          className={SELECT}
        >
          <option value="">All stages</option>
          {STAGES.map((s, i) => (
            <option key={s} value={i}>{s}</option>
          ))}
        </select>
      </div>

      {query.isPending && (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3" aria-busy="true">
          {[0, 1, 2, 3, 4, 5].map((i) => (
            <Skeleton key={i} className="h-48" />
          ))}
        </div>
      )}

      {query.isError && <ErrorState title="Could not load projects" message="Check your connection and try again." onRetry={() => void query.refetch()} />}

      {query.isSuccess && projects.length === 0 && (
        <EmptyState
          title={filtered ? 'No projects match these filters' : 'No projects yet'}
          message={filtered ? 'Try a different search or clear the filters.' : undefined}
          action={
            filtered ? (
              <Button onClick={() => { setSearchText(''); setSearchParams({}, { replace: true }) }}>Clear filters</Button>
            ) : canManage ? (
              <Button variant="primary" onClick={() => setEditing('new')}>+ New project</Button>
            ) : undefined
          }
        />
      )}

      {query.isSuccess && projects.length > 0 && (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {projects.map((p) => (
            <ProjectCard key={p.id} project={p} canManage={canManage} onOpen={() => setOpenId(p.id)} onEdit={() => setEditing(p)} onDelete={() => void remove(p)} />
          ))}
        </div>
      )}

      {meta && meta.last_page > 1 && (
        <div className="mt-4 flex items-center justify-center gap-3 text-sm">
          <Button disabled={meta.current_page <= 1} onClick={() => setFilters({ page: meta.current_page - 1 }, true)}>Previous</Button>
          <span className="text-mu">Page {meta.current_page} of {meta.last_page}</span>
          <Button disabled={meta.current_page >= meta.last_page} onClick={() => setFilters({ page: meta.current_page + 1 }, true)}>Next</Button>
        </div>
      )}

      {editing && <ProjectDialog project={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function ProjectCard({
  project: p,
  canManage,
  onOpen,
  onEdit,
  onDelete,
}: {
  project: Project
  canManage: boolean
  onOpen: () => void
  onEdit: () => void
  onDelete: () => void
}) {
  const navigate = useNavigate()
  const k = currentStageIndex(p)
  const dl = deadlineInfo(p)
  const counts = p.taskCounts ?? { total: 0, done: 0 }
  const completeStages = p.stages.filter((s) => s === 0).length
  return (
    <Card className="!mb-0 flex flex-col gap-3">
      <div className="flex items-start justify-between gap-2">
        <div>
          <h3 className="font-semibold">{p.name}</h3>
          <p className="text-xs text-mu">{[p.code, p.client, p.ownerName].filter(Boolean).join(' · ')}</p>
        </div>
        <Tag color={dl.color}>{dl.text}</Tag>
      </div>
      <p className="text-sm">
        <span className="text-mu">Now at </span>
        {stageName(k)} <Tag color={STATUS_COLOR[p.stages[k]]}>{stageStatusName(p.stages[k])}</Tag>
      </p>
      <p className="text-xs text-mu">
        {fmtDate(p.start)} to {fmtDate(p.deadline)}
        {p.derivedStatus && <> · {p.derivedStatus}</>}
      </p>
      <ProgressBar label="Lifecycle" value={lifecycleProgress(p.stages)} detail={`${completeStages}/${STAGES.length} stages complete`} tone="primary" />
      <ProgressBar label="Action items" value={taskProgress(counts.done, counts.total)} detail={`${counts.done}/${counts.total} done`} tone="success" />
      <div className="mt-auto flex flex-wrap gap-1">
        <Button variant="ghost" onClick={onOpen}>Open</Button>
        {canManage && <Button variant="ghost" onClick={onEdit}>Edit</Button>}
        <Button variant="ghost" onClick={() => navigate(`/calendar?project=${p.id}`)}>Calendar</Button>
        {canManage && <Button variant="danger" onClick={onDelete}>Delete</Button>}
      </div>
    </Card>
  )
}

function ProjectDetail({
  id,
  onBack,
  onEdit,
  editing,
  onCloseEdit,
}: {
  id: string
  onBack: () => void
  onEdit: (p: Project) => void
  editing: Project | 'new' | null
  onCloseEdit: () => void
}) {
  const { user } = useAuth()
  const canManage = user?.role !== 'Staff'
  const { confirm } = useFeedback()
  const project = useProject(id)
  const tasks = useTasks(id)
  const setStage = useSetStage()
  const updateTask = useUpdateTask()
  const deleteTask = useDeleteTask()
  const [taskDialog, setTaskDialog] = useState<{ task?: TaskDto } | null>(null)

  if (project.isPending) return <Skeleton className="h-64" />
  if (project.isError || !project.data) {
    return (
      <>
        <Button variant="ghost" onClick={onBack}>← Projects</Button>
        <ErrorState title="Could not load this project" onRetry={() => void project.refetch()} />
      </>
    )
  }

  const p = project.data
  const list = tasks.data ?? []
  const done = list.filter((t) => t.done).length

  async function remove(t: TaskDto) {
    if (!(await confirm(`Delete the action item "${t.text}"?`))) return
    await deleteTask.mutateAsync(String(t.id)).catch(() => undefined)
  }

  // Staff may change only their own tasks (spec 9.5) and may not delete any.
  const canEdit = (t: TaskDto) => canManage || t.owner?.id === user?.id

  return (
    <>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
          <Button variant="ghost" onClick={onBack}>← Projects</Button> <b>{p.name}</b>{' '}
          <span className="text-mu">· {p.client}</span>
        </div>
        <div className="flex gap-2">
          {canManage && <Button onClick={() => onEdit(p)}>Edit project</Button>}
          <Button variant="primary" onClick={() => setTaskDialog({})}>+ Action item</Button>
        </div>
      </div>

      <Card className="grid gap-4 md:grid-cols-2">
        <ProgressBar label="Lifecycle" value={lifecycleProgress(p.stages)} detail={`${p.stages.filter((s) => s === 0).length}/${STAGES.length} stages complete`} tone="primary" />
        <ProgressBar label="Action items" value={taskProgress(done, list.length)} detail={`${done}/${list.length} done`} tone="success" />
      </Card>

      <Card>
        <h3 className="mb-2 font-semibold">Lifecycle stages</h3>
        <ol className="grid gap-2 sm:grid-cols-2">
          {STAGES.map((name, i) => (
            <li key={name} className="flex items-center justify-between gap-2 rounded-lg border border-bd px-3 py-2 text-sm">
              <span>{i + 1}. {name}</span>
              {canManage ? (
                <select
                  aria-label={`Status of ${name}`}
                  value={STAGE_STATUSES[p.stages[i]]}
                  disabled={setStage.isPending}
                  onChange={(e) => setStage.mutate({ id: p.id, stage: i, status: e.target.value as StageStatus })}
                  className={SELECT}
                >
                  {STAGE_STATUSES.map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              ) : (
                <Tag color={STATUS_COLOR[p.stages[i]]}>{stageStatusName(p.stages[i])}</Tag>
              )}
            </li>
          ))}
        </ol>
      </Card>

      <Card>
        {tasks.isPending && <Skeleton className="h-32" />}
        {tasks.isError && <ErrorState title="Could not load action items" onRetry={() => void tasks.refetch()} />}
        {tasks.isSuccess && (
          <TableScroll>
            <table className="w-full min-w-160 border-collapse">
              <thead>
                <tr>
                  {['', 'Action item', 'Owner', 'Due', 'Status', ''].map((h, i) => (
                    <th key={i} className={th}>{h}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {list.length === 0 && (
                  <tr><td colSpan={6} className="py-3 text-mu">No action items yet. Add the first one.</td></tr>
                )}
                {list.map((t) => {
                  const overdue = taskOverdueText(t)
                  const status = t.done
                    ? { text: 'Done', color: 'var(--s0)' }
                    : overdue
                      ? { text: overdue, color: 'var(--s2)' }
                      : { text: 'Open', color: 'var(--s3)' }
                  return (
                    <tr key={t.id}>
                      <td className={td}>
                        <input
                          type="checkbox"
                          aria-label="Mark done"
                          checked={t.done}
                          disabled={!canEdit(t) || updateTask.isPending}
                          className="size-4.5"
                          onChange={(e) => updateTask.mutate({ id: String(t.id), input: { done: e.target.checked } })}
                        />
                      </td>
                      <td className={td}>{t.text}</td>
                      <td className={td}>{t.owner?.name ?? '-'}</td>
                      <td className={td}>{fmtDate(t.due)}</td>
                      <td className={td}><Tag color={status.color}>{status.text}</Tag></td>
                      <td className={td + ' whitespace-nowrap'}>
                        {canEdit(t) && <Button variant="ghost" onClick={() => setTaskDialog({ task: t })}>Edit</Button>}
                        {canManage && <Button variant="danger" onClick={() => void remove(t)}>Delete</Button>}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </TableScroll>
        )}
      </Card>

      {taskDialog && <TaskDialog projectId={id} task={taskDialog.task} onClose={() => setTaskDialog(null)} />}
      {editing && editing !== 'new' && <ProjectDialog project={editing} onClose={onCloseEdit} />}
    </>
  )
}

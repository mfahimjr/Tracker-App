import { useState } from 'react'
import { Navigate, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { parseParams, serializeParams, type ProjectParams } from '../api/projects'
import { useAuth } from '../auth/useAuth'
import { TabPanel, TabSwitcher } from '../components/TabSwitcher'
import { Button, EmptyState, ErrorState, Skeleton } from '../components/ui'
import { ProjectDialog } from '../features/projects/ProjectDialog'
import { ProjectFilterBar } from '../features/projects/ProjectFilterBar'
import { SavedViewsMenu } from '../features/projects/SavedViewsMenu'
import { BoardView } from '../features/projects/views/BoardView'
import { ListView } from '../features/projects/views/ListView'
import { TimelineView } from '../features/projects/views/TimelineView'
import { PROJECT_VIEWS, useProjectView, type ProjectViewKey } from '../features/projects/views/useProjectView'
import { useFeedback } from '../feedback/useFeedback'
import { useDeleteProject, useProjects } from '../hooks/useProjects'
import type { Project } from '../store/types'

const VIEW_TABS = PROJECT_VIEWS.map((key) => ({ key, label: key[0].toUpperCase() + key.slice(1) }))

// Board and Timeline show every project on one page, within the API page limit.
const WIDE_PAGE = 100

export default function ProjectsPage() {
  const location = useLocation()
  const navigate = useNavigate()
  // Filters live in the URL so dashboard links such as ?status=overdue work (spec 10.5, phase 2 extras 2.3).
  const [searchParams, setSearchParams] = useSearchParams()
  const [editing, setEditing] = useState<Project | 'new' | null>(null)
  const { user } = useAuth()
  const canManage = user?.role !== 'Staff'
  const { confirm } = useFeedback()
  const del = useDeleteProject()
  const [view, setView] = useProjectView()

  const params = parseParams(searchParams)
  const apiParams: ProjectParams = view === 'list' ? params : { ...params, page: undefined, per_page: WIDE_PAGE }
  const query = useProjects(apiParams)

  // Old links: ?open=<id> and the router state used by earlier calendar links (spec 3.1).
  const legacyId = searchParams.get('open') ?? (location.state as { openProjectId?: string } | null)?.openProjectId
  if (legacyId) return <Navigate to={`/projects/${encodeURIComponent(legacyId)}`} replace />

  // Writes the filters to the URL and keeps ?view=.
  function replaceParams(next: ProjectParams, nextView: ProjectViewKey = view) {
    const q = new URLSearchParams(serializeParams(next))
    q.set('view', nextView)
    setSearchParams(q, { replace: true })
  }

  function setFilters(change: Partial<ProjectParams>, keepPage = false) {
    const next = { ...parseParams(searchParams), ...change }
    if (!keepPage) delete next.page
    replaceParams(next)
  }

  const projects = query.data?.projects ?? []
  const meta = query.data?.meta
  const filtered = Boolean(
    params.search || params.status || params.stage !== undefined || params.owner !== undefined || params.client || params.deadline_from || params.deadline_to,
  )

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

      <TabSwitcher
        id="projects-views"
        label="Project views"
        tabs={VIEW_TABS}
        selected={view}
        onSelect={(v) => setView(v)}
        actions={<SavedViewsMenu params={params} view={view} onApply={(p, v) => replaceParams(p, v)} />}
      />

      <ProjectFilterBar params={params} onChange={(change) => setFilters(change)} />

      <TabPanel tabsId="projects-views" tabKey={view}>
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
                <Button onClick={() => replaceParams({})}>Clear filters</Button>
              ) : canManage ? (
                <Button variant="primary" onClick={() => setEditing('new')}>+ New project</Button>
              ) : undefined
            }
          />
        )}

        {query.isSuccess && projects.length > 0 && view === 'list' && (
          <ListView projects={projects} canManage={canManage} onOpen={(p) => navigate(`/projects/${p.id}`)} onEdit={setEditing} onDelete={(p) => void remove(p)} />
        )}
        {query.isSuccess && projects.length > 0 && view === 'board' && <BoardView projects={projects} />}
        {query.isSuccess && projects.length > 0 && view === 'timeline' && <TimelineView projects={projects} />}

        {view === 'list' && meta && meta.last_page > 1 && (
          <div className="mt-4 flex items-center justify-center gap-3 text-sm">
            <Button disabled={meta.current_page <= 1} onClick={() => setFilters({ page: meta.current_page - 1 }, true)}>Previous</Button>
            <span className="text-mu">Page {meta.current_page} of {meta.last_page}</span>
            <Button disabled={meta.current_page >= meta.last_page} onClick={() => setFilters({ page: meta.current_page + 1 }, true)}>Next</Button>
          </div>
        )}
        {view !== 'list' && meta && meta.last_page > 1 && (
          <p className="mt-3 text-center text-sm text-mu">Showing the first {WIDE_PAGE} of {meta.total} projects. Narrow the filters to see the rest.</p>
        )}
      </TabPanel>

      {editing && <ProjectDialog project={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
    </>
  )
}
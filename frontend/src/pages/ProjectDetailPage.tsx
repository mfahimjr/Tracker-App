import { useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { ApiError } from '../api/client'
import type { TaskDto } from '../api/tasks'
import { useAuth } from '../auth/useAuth'
import { TabPanel, TabSwitcher } from '../components/TabSwitcher'
import { Button, EmptyState, ErrorState, Skeleton, Tag } from '../components/ui'
import { ActionItemDrawer } from '../features/projects/detail/ActionItemDrawer'
import { ActionItemsTab } from '../features/projects/detail/ActionItemsTab'
import { ActivityTab } from '../features/projects/detail/ActivityTab'
import { BillingTab } from '../features/projects/detail/BillingTab'
import { FilesTab } from '../features/projects/detail/FilesTab'
import { OverviewTab } from '../features/projects/detail/OverviewTab'
import { StagesTab } from '../features/projects/detail/StagesTab'
import { TeamTab } from '../features/projects/detail/TeamTab'
import { deadlineInfo } from '../features/projects/deadline'
import { ProjectDialog } from '../features/projects/ProjectDialog'
import { TaskDialog } from '../features/projects/TaskDialog'
import { useTabParam } from '../hooks/useTabParam'
import { useProject } from '../hooks/useProjects'
import { useTasks } from '../hooks/useTasks'
import { fmtDate } from '../lib/format'

const BASE_TABS = [
  { key: 'overview', label: 'Overview' },
  { key: 'stages', label: 'Stages' },
  { key: 'action-items', label: 'Action items' },
  { key: 'team', label: 'Team' },
  { key: 'activity', label: 'Activity' },
  { key: 'files', label: 'Files' },
] as const
const BILLING_TAB = { key: 'billing', label: 'Billing' } as const
const ALL_KEYS = [...BASE_TABS.map((t) => t.key), BILLING_TAB.key] as const
type TabKey = (typeof ALL_KEYS)[number]

// Spec 3.1 to 3.11: one project with tabs in the URL (?tab=) and the open action item in ?task=.
export default function ProjectDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { user } = useAuth()
  const isManager = user?.role !== 'Staff'
  const project = useProject(id)
  const tasks = useTasks(id)
  const [tab, setTab] = useTabParam<TabKey>(ALL_KEYS, 'overview')
  const [searchParams, setSearchParams] = useSearchParams()
  const [editing, setEditing] = useState(false)
  const [taskDialog, setTaskDialog] = useState<TaskDto | 'new' | null>(null)

  const p = project.data
  // Billing is for Managers only (spec 3.9). A Staff URL with ?tab=billing falls back to Overview.
  const tabs = isManager ? [...BASE_TABS, BILLING_TAB] : BASE_TABS
  const active: TabKey = tab === 'billing' && !isManager ? 'overview' : tab
  const openTaskId = Number(searchParams.get('task')) || null
  const openTask = tasks.data?.find((t) => t.id === openTaskId) ?? null
  const canManageMembers = isManager || (p?.ownerId != null && p.ownerId === user?.id)

  function setOpenTask(taskId: number | null) {
    setSearchParams(
      (prev) => {
        const q = new URLSearchParams(prev)
        if (taskId === null) q.delete('task')
        else {
          q.set('task', String(taskId))
          q.set('tab', 'action-items')
        }
        return q
      },
      { replace: true },
    )
  }

  if (project.isPending) {
    return <Skeleton className="h-64" />
  }
  if (project.isError) {
    const missing = project.error instanceof ApiError && project.error.status === 404
    return missing ? (
      <EmptyState
        title="Project not found"
        message="It may have been deleted, or you may not have access to it."
        action={<Button variant="primary" onClick={() => navigate('/projects')}>Back to projects</Button>}
      />
    ) : (
      <ErrorState title="Could not load the project" message="Check your connection and try again." onRetry={() => void project.refetch()} />
    )
  }
  const d = deadlineInfo(project.data)

  return (
    <>
      <nav aria-label="Breadcrumb" className="mb-2 text-sm">
        <Link to="/projects" className="text-ac hover:underline">Projects</Link>
        <span className="text-mu"> / {project.data.name}</span>
      </nav>
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">{project.data.name}</h2>
          <p className="mt-1 flex flex-wrap items-center gap-2 text-sm text-mu">
            {project.data.code && <span>{project.data.code}</span>}
            <span>{project.data.client}</span>
            <span>Deadline {fmtDate(project.data.deadline)}</span>
            <Tag color={d.color}>{d.text}</Tag>
          </p>
        </div>
        <div className="flex gap-2">
          {isManager && <Button onClick={() => setEditing(true)}>Edit project</Button>}
          {active === 'action-items' && <Button variant="primary" onClick={() => setTaskDialog('new')}>+ New action item</Button>}
        </div>
      </div>
      <TabSwitcher id="project-tabs" label="Project sections" tabs={tabs} selected={active} onSelect={setTab} />
      <TabPanel tabsId="project-tabs" tabKey={active}>
        {active === 'overview' && <OverviewTab project={project.data} tasks={tasks.data ?? []} onOpenTask={setOpenTask} />}
        {active === 'stages' && <StagesTab project={project.data} canManage={isManager} />}
        {active === 'action-items' && <ActionItemsTab tasks={tasks} onOpen={setOpenTask} onEdit={setTaskDialog} />}
        {active === 'team' && <TeamTab project={project.data} tasks={tasks.data ?? []} canManageMembers={canManageMembers} />}
        {active === 'activity' && <ActivityTab projectId={Number(project.data.id)} />}
        {active === 'files' && <FilesTab projectId={Number(project.data.id)} />}
        {active === 'billing' && <BillingTab projectId={Number(project.data.id)} />}
      </TabPanel>
      {openTask && <ActionItemDrawer task={openTask} projectOwnerId={project.data.ownerId} onClose={() => setOpenTask(null)} />}
      {editing && <ProjectDialog project={project.data} onClose={() => setEditing(false)} />}
      {taskDialog && (
        <TaskDialog projectId={project.data.id} task={taskDialog === 'new' ? undefined : taskDialog} onClose={() => setTaskDialog(null)} />
      )}
    </>
  )
}

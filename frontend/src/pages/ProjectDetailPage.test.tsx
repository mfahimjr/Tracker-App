// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router-dom'
import { renderWithProviders } from '../test/renderWithProviders'
import type { TaskDto } from '../api/tasks'
import type { Project } from '../store/types'
import ProjectDetailPage from './ProjectDetailPage'

const state = vi.hoisted(() => ({ projectError: null as unknown, tasks: [] as unknown[], projectOwnerId: 3 }))

const project = (): Project => ({
  id: '7', code: 'P-7', name: 'Alpha portal', client: 'Acme', start: '2026-01-01', deadline: '2026-12-31',
  stages: [0, 1, 3, 3, 3, 3, 3, 3, 3, 3], tasks: [], ownerId: state.projectOwnerId, ownerName: 'Owner', memberIds: [],
})
const task = (over: Partial<TaskDto> = {}): TaskDto => ({
  id: 11, project_id: 7, text: 'Write spec', description: 'Initial notes', owner: { id: 2, name: 'Other' },
  due: '2026-12-20', priority: 'Medium', done: false, completed_at: null, ...over,
})
const idle = { mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }
const list = (data: unknown) => ({ data, isPending: false, isError: false, isSuccess: true, refetch: vi.fn() })

vi.mock('../hooks/useProjects', () => ({
  useProject: () => state.projectError
    ? { isPending: false, isError: true, error: state.projectError, refetch: vi.fn() }
    : { data: project(), isPending: false, isError: false, isSuccess: true, refetch: vi.fn() },
  useSetStage: () => idle,
  useCreateProject: () => idle,
  useUpdateProject: () => idle,
  errorMessage: () => 'error',
}))
vi.mock('../hooks/useTasks', () => ({
  useTasks: () => list(state.tasks),
  useUpdateTask: () => idle,
  useDeleteTask: () => idle,
  useCreateTask: () => idle,
}))
vi.mock('../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [], isPending: false }) }))
vi.mock('../hooks/useTaskDetails', () => ({
  useProjectActivity: () => list({ data: [] }),
  useTaskHistory: () => list({ data: [] }),
  useSubtasks: () => list([]),
  useComments: () => list([
    { id: 1, task_id: 11, body: '<b>bold</b> <img src=x onerror=alert(1)>', author: { id: 2, name: 'Other' }, created_at: '2026-12-01T02:00:00Z', updated_at: '2026-12-01T02:00:00Z', can_edit: false, can_delete: false },
  ]),
  useAddSubtask: () => idle,
  useUpdateSubtask: () => idle,
  useRemoveSubtask: () => idle,
  useAddComment: () => idle,
  useUpdateComment: () => idle,
  useRemoveComment: () => idle,
  useAddMember: () => idle,
  useRemoveMember: () => idle,
}))

function renderPage(url: string, role: 'Admin' | 'Staff' = 'Admin') {
  return renderWithProviders(
    <Routes>
      <Route path="/projects/:id" element={<ProjectDetailPage />} />
    </Routes>,
    { initialEntries: [url], role },
  )
}

describe('ProjectDetailPage', () => {
  beforeEach(() => {
    state.projectError = null
    state.tasks = [task()]
    state.projectOwnerId = 3
  })

  it('shows the seven tabs to a Manager, with Overview selected by default', () => {
    renderPage('/projects/7')
    const names = screen.getAllByRole('tab').map((t) => t.textContent)
    expect(names).toEqual(['Overview', 'Stages', 'Action items', 'Team', 'Activity', 'Files', 'Billing'])
    expect(screen.getByRole('tab', { name: 'Overview' }).getAttribute('aria-selected')).toBe('true')
  })

  it('hides the Billing tab from Staff and falls back to Overview for ?tab=billing', () => {
    renderPage('/projects/7?tab=billing', 'Staff')
    expect(screen.queryByRole('tab', { name: 'Billing' })).toBeNull()
    expect(screen.getByRole('tab', { name: 'Overview' }).getAttribute('aria-selected')).toBe('true')
  })

  it('reads the selected tab from the URL and switches on click', async () => {
    renderPage('/projects/7?tab=stages')
    expect(screen.getByRole('tab', { name: 'Stages' }).getAttribute('aria-selected')).toBe('true')
    await userEvent.click(screen.getByRole('tab', { name: 'Team' }))
    expect(screen.getByRole('tab', { name: 'Team' }).getAttribute('aria-selected')).toBe('true')
  })

  it('shows a not-found state when the API returns 404', async () => {
    const { ApiError } = await import('../api/client')
    state.projectError = new ApiError(404, 'Not found', {})
    renderPage('/projects/999')
    expect(screen.getByText('Project not found')).toBeTruthy()
  })

  it('lets Staff who do not own the item read the description but not edit it', () => {
    renderPage('/projects/7?tab=action-items&task=11', 'Staff')
    expect(screen.getByRole('dialog', { name: /Write spec/ })).toBeTruthy()
    expect(screen.queryByRole('textbox', { name: 'Description' })).toBeNull()
    expect(screen.getByText('Initial notes')).toBeTruthy()
  })

  it('lets a Manager edit the description', () => {
    renderPage('/projects/7?tab=action-items&task=11')
    expect(screen.getByRole('textbox', { name: 'Description' })).toBeTruthy()
  })

  it('renders comment bodies as text, never as HTML', () => {
    renderPage('/projects/7?tab=action-items&task=11')
    const dialog = screen.getByRole('dialog', { name: /Write spec/ })
    expect(dialog.querySelector('b')).toBeNull()
    expect(dialog.querySelector('img')).toBeNull()
    expect(screen.getByText(/<b>bold<\/b>/)).toBeTruthy()
  })
})
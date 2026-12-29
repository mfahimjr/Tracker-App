// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../../test/renderWithProviders'
import type { Project } from '../../../store/types'
import { BoardView } from './BoardView'
import { ListView } from './ListView'
import { TimelineView } from './TimelineView'

const make = (id: string, name: string, stages: number[], deadline: string | null): Project => ({
  id, name, client: 'Acme', start: '2026-01-01', deadline, stages, tasks: [], ownerId: 1, ownerName: 'Test User',
})
const projects = [
  make('1', 'Alpha', [0, 1, 3, 3, 3, 3, 3, 3, 3, 3], '2099-12-31'),
  make('2', 'Beta', [0, 0, 0, 0, 0, 0, 0, 0, 0, 0], '2020-01-01'),
  make('3', 'Gamma', [3, 3, 3, 3, 3, 3, 3, 3, 3, 3], null),
]

describe('project views', () => {
  it('Board puts each project in one stage column and Completed, as links', () => {
    renderWithProviders(<BoardView projects={projects} />)
    const completed = screen.getByRole('region', { name: /Completed/ })
    expect(within(completed).getByRole('link', { name: /Beta/ }).getAttribute('href')).toBe('/projects/2')
    expect(screen.getAllByRole('link', { name: /Alpha/ })).toHaveLength(1)
    expect(screen.getAllByRole('link')).toHaveLength(3)
  })

  it('Timeline lists projects without a deadline apart, with a text indicator', () => {
    renderWithProviders(<TimelineView projects={projects} />)
    const none = screen.getByRole('region', { name: /No deadline/ })
    expect(within(none).getByRole('link', { name: /Gamma/ })).toBeTruthy()
    const bars = screen.getByRole('list', { name: 'Project timeline' })
    expect(within(bars).getAllByRole('link')).toHaveLength(2)
  })

  it('List keeps the project cards and calls onOpen', async () => {
    const onOpen = vi.fn()
    renderWithProviders(<ListView projects={projects} canManage={false} onOpen={onOpen} onEdit={vi.fn()} onDelete={vi.fn()} />)
    expect(screen.getByText('Alpha')).toBeTruthy()
    expect(screen.getByText('Beta')).toBeTruthy()
    await userEvent.click(screen.getAllByRole('button', { name: 'Open' })[0])
    expect(onOpen).toHaveBeenCalled()
  })
})
// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import type { AnalyticsRange, DashboardAnalytics } from '../../api/analytics'
import AnalyticsSection from './AnalyticsSection'

const state = vi.hoisted(() => ({ ranges: [] as string[], mode: 'data' as 'data' | 'pending' | 'error' }))

vi.mock('recharts', () => {
  const Stub = ({ children }: { children?: React.ReactNode }) => <div>{children}</div>
  return { Bar: Stub, BarChart: Stub, CartesianGrid: Stub, ResponsiveContainer: Stub, Tooltip: Stub, XAxis: Stub, YAxis: Stub }
})
vi.mock('../../hooks/useAnalytics', () => ({
  useDashboardAnalytics: (range: AnalyticsRange) => {
    state.ranges.push(range)
    if (state.mode === 'pending') return { isPending: true, isError: false }
    if (state.mode === 'error') return { isPending: false, isError: true, refetch: vi.fn() }
    const data: DashboardAnalytics = {
      range,
      projects_completed: [{ month: '2026-11', count: 2 }, { month: '2026-12', count: 1 }],
      tasks_completed: [{ week_start: '2026-12-07', count: 5 }],
      stage_bottlenecks: [{ stage: 'POC Agreement', count: 3 }],
      workload: [{ user_id: 1, name: 'Aisha', open: 4, overdue: 1 }],
      on_time_rate: range === '12m' ? null : 66.7,
    }
    return { isPending: false, isError: false, data, refetch: vi.fn() }
  },
}))

describe('AnalyticsSection', () => {
  beforeEach(() => {
    state.ranges = []
    state.mode = 'data'
  })

  it('gives each chart a text summary and a data table alternative', () => {
    renderWithProviders(<AnalyticsSection />)
    expect(screen.getByText('3 projects completed in this range.')).toBeTruthy()
    const table = screen.getByRole('table', { name: 'Projects completed per month' })
    expect(within(table).getByRole('row', { name: /Nov 2026\s*2/ })).toBeTruthy()
    expect(screen.getByText('4 open action items, 1 overdue.')).toBeTruthy()
    expect(screen.getByRole('table', { name: 'Open action items per owner' })).toBeTruthy()
    expect(screen.getByRole('progressbar', { name: 'On-time rate' }).getAttribute('aria-valuenow')).toBe('66.7')
  })

  it('requests the chosen range when the switch is used', async () => {
    renderWithProviders(<AnalyticsSection />)
    expect(screen.getByRole('button', { name: '90 days' }).getAttribute('aria-pressed')).toBe('true')
    await userEvent.click(screen.getByRole('button', { name: '12 months' }))
    expect(state.ranges.at(-1)).toBe('12m')
    expect(screen.getByRole('button', { name: '12 months' }).getAttribute('aria-pressed')).toBe('true')
    expect(screen.getByText('No completed projects in this range')).toBeTruthy()
  })

  it('shows a loading state and an error state with retry', () => {
    state.mode = 'pending'
    const first = renderWithProviders(<AnalyticsSection />)
    expect(first.container.querySelector('[aria-busy="true"]')).toBeTruthy()
    first.unmount()
    state.mode = 'error'
    renderWithProviders(<AnalyticsSection />)
    expect(screen.getByText('Could not load analytics')).toBeTruthy()
  })
})
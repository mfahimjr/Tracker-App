// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import { renderWithProviders } from '../test/renderWithProviders'
import type { DashboardSummary } from '../api/dashboard'
import DashboardPage from './DashboardPage'

type SummaryState = { data?: DashboardSummary; isPending: boolean; isError: boolean; refetch: () => void }

const state = vi.hoisted(() => ({ current: null as unknown }))

vi.mock('../hooks/useDashboard', () => ({
  useDashboardSummary: () => state.current,
}))

vi.mock('../hooks/useAttendance', () => ({
  useAttendanceSummary: () => ({
    isPending: false,
    data: { active: null, today_seconds: 0, team: { active_staff: 30, on_leave: 2, present: 25, clocked_in_now: 20, attendance_rate: 89.3, needs_review: 3 } },
  }),
}))

// No layout in jsdom, so stub the calendar, the announcements panel (own API) and the recharts primitives.
vi.mock('../features/dashboard/CalendarPanel', () => ({ CalendarPanel: () => <div>calendar</div> }))
vi.mock('../features/dashboard/AnnouncementsPanel', () => ({ AnnouncementsPanel: () => <h3>Announcements</h3> }))
vi.mock('recharts', () => {
  const Stub = ({ children }: { children?: React.ReactNode }) => <div>{children}</div>
  return {
    Bar: Stub,
    BarChart: Stub,
    CartesianGrid: Stub,
    Cell: Stub,
    Legend: Stub,
    Pie: Stub,
    PieChart: Stub,
    ResponsiveContainer: Stub,
    Tooltip: Stub,
    XAxis: Stub,
    YAxis: Stub,
  }
})

const summary: DashboardSummary = {
  projects: { total: 3, active: 2, completed: 1, overdue: 0, on_hold: 0 },
  tasks: { pending: 1, completed: 2, overdue: 0 },
  upcoming_deadlines: [],
  status_distribution: [{ status: 'Ongoing', count: 2 }],
  matrix: [],
  generated_at: '2025-01-01T00:00:00Z',
}

function setState(next: Partial<SummaryState>) {
  state.current = { data: undefined, isPending: false, isError: false, refetch: () => {}, ...next }
}

function cardHeadings() {
  return ['Invoices', 'Subscriptions', 'Attendance'].map((name) => screen.getByRole('heading', { name: new RegExp(`^${name}`) }))
}

function follows(a: Node, b: Node) {
  return Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING)
}

describe('DashboardPage', () => {
  beforeEach(() => setState({ data: summary }))

  it('renders Announcements before Summary_Cards, and both before the Active projects KPI', () => {
    renderWithProviders(<DashboardPage />)
    const announcements = screen.getByRole('heading', { name: /^Announcements/ })
    const kpi = screen.getByRole('link', { name: /^Active projects/ })

    for (const card of cardHeadings()) {
      expect(follows(announcements, card)).toBe(true)
      expect(follows(card, kpi)).toBe(true)
    }
  })

  it('renders Summary_Cards and Announcements while the summary request is pending', () => {
    setState({ isPending: true })
    renderWithProviders(<DashboardPage />)
    expect(cardHeadings()).toHaveLength(3)
    expect(screen.getByRole('heading', { name: /^Announcements/ })).toBeTruthy()
    expect(screen.queryByRole('link', { name: /^Active projects/ })).toBeNull()
  })

  it('renders Summary_Cards and Announcements when the summary request has failed', () => {
    setState({ isError: true })
    renderWithProviders(<DashboardPage />)
    expect(cardHeadings()).toHaveLength(3)
    expect(screen.getByRole('heading', { name: /^Announcements/ })).toBeTruthy()
    expect(screen.getByText('Could not load the dashboard')).toBeTruthy()
  })
})

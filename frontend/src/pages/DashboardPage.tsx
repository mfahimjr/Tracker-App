import { lazy, Suspense, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { Bar, BarChart, CartesianGrid, Cell, Legend as ChartLegend, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { AlertTriangle, CalendarClock, CheckCircle2, ClipboardList, FolderKanban, Minus, Pause, Play, Circle, type LucideIcon } from 'lucide-react'
import { Card, EmptyState, ErrorState, Legend, Skeleton, TableScroll, td, th } from '../components/ui'
import { AlertsCard } from '../features/alerts/AlertsCard'
import { AnnouncementsPanel } from '../features/dashboard/AnnouncementsPanel'
import { CalendarPanel } from '../features/dashboard/CalendarPanel'
import { STAGES, STAGE_STATUSES } from '../config/lifecycle'
import { useAuth } from '../auth/useAuth'
import { useDashboardSummary } from '../hooks/useDashboard'
import { fmtDate, money } from '../lib/format'
import { useQuery } from '@tanstack/react-query'
import { subscriptionsApi } from '../api/financeExtras'
import { useAttendanceSummary } from '../hooks/useAttendance'
import { useFinanceOverview } from '../hooks/useFinance'

// Analytics load after the first paint, below the existing charts (phase 2 extras 6.8).
const AnalyticsSection = lazy(() => import('../features/dashboard/AnalyticsSection'))
const STATUS_COLOR = ['var(--s0)', 'var(--s1)', 'var(--s2)', 'var(--s3)', 'var(--s4)']

// Icon per stage status, so the matrix never relies on colour alone (spec 12.8).
const STATUS_ICON: LucideIcon[] = [CheckCircle2, Play, Pause, Circle, Minus]
const STATUS_LETTER = ['C', 'P', 'H', 'N', '-']

const PIE_COLORS = ['#4f46e5', '#16a34a', '#d97706', '#e11d48', '#0ea5e9', '#94a3b8']

function Kpi({ label, value, to, Icon, accent }: { label: string; value: number; to: string; Icon: LucideIcon; accent: string }) {
  return (
    <Link
      to={to}
      aria-label={`${label}: ${value}. View projects`}
      className="relative block overflow-hidden rounded-2xl border border-bd bg-card p-5 shadow-card transition hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-ac"
    >
      <span className="absolute inset-x-0 top-0 h-1" style={{ background: accent }} />
      <div className="flex items-center justify-between text-xs font-medium tracking-wide text-mu uppercase">
        {label}
        <Icon className="size-4" style={{ color: accent }} aria-hidden="true" />
      </div>
      <div className="mt-1.5 text-3xl font-bold tracking-tight">{value}</div>
    </Link>
  )
}

function ChartCard({ title, children, summary }: { title: string; children: ReactNode; summary: string }) {
  return (
    <Card className="!mb-0">
      <h3 className="mb-2 text-sm font-semibold">{title}</h3>
      <div role="img" aria-label={summary} className="h-64">{children}</div>
      <p className="sr-only">{summary}</p>
    </Card>
  )
}

export default function DashboardPage() {
  const { user } = useAuth()
  const summary = useDashboardSummary()
  const attendance = useAttendanceSummary()
  const s = summary.data
  const team = attendance.data?.team ?? null

  // Finance is CEO and Admin only; Staff never request it.
  const isManager = user?.role !== 'Staff'
  const finance = useFinanceOverview(undefined, undefined, isManager)
  const subs = useQuery({ queryKey: ['subscriptions', 'summary'], queryFn: subscriptionsApi.summary, enabled: isManager })

  const firstName = (user?.name ?? '').split(' ')[0]
  const [todayText] = useState(() =>
    new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
  )

  const projects = s?.projects ?? { total: 0, active: 0, completed: 0, overdue: 0, on_hold: 0 }
  const tasks = s?.tasks ?? { pending: 0, completed: 0, overdue: 0 }
  const deadlines = s?.upcoming_deadlines ?? []
  const distribution = (s?.status_distribution ?? []).filter((d) => d.count > 0)
  const matrix = s?.matrix ?? []

  const taskBars = [
    { name: 'Completed', count: tasks.completed },
    { name: 'Pending', count: tasks.pending },
    { name: 'Overdue', count: tasks.overdue },
  ]
  const distributionText = distribution.length
    ? 'Project status distribution: ' + distribution.map((d) => `${d.status} ${d.count}`).join(', ') + '.'
    : 'No projects yet.'
  const taskText = `Action items: ${tasks.completed} completed, ${tasks.pending} pending, ${tasks.overdue} overdue.`

  const loading = summary.isPending

  return (
    <>
      <div className="relative mb-4 overflow-hidden rounded-2xl bg-linear-to-br from-indigo-600 via-violet-600 to-fuchsia-600 p-6 text-white shadow-pop">
        <div className="absolute -top-16 -right-10 size-56 rounded-full bg-white/10 blur-2xl" />
        <h2 className="relative text-2xl font-semibold tracking-tight">
          {firstName ? `Welcome back, ${firstName}` : 'Welcome back'}
        </h2>
        <p className="relative mt-1.5 text-white/85">
          {todayText}
          {s && <> · {projects.overdue + tasks.overdue} overdue items ({projects.overdue} projects, {tasks.overdue} action items)</>}
        </p>
      </div>

      <AnnouncementsPanel />
      <AlertsCard />

      <div className="mb-4 grid gap-3.5 md:grid-cols-3">
        {isManager && (
          <Link to="/billing" className="block rounded-2xl border border-bd bg-card p-5 shadow-card transition hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-ac">
            <h3 className="mb-1 text-sm font-semibold">Invoices</h3>
            {finance.isPending ? (
              <Skeleton className="h-7 w-28" />
            ) : finance.data ? (
              <>
                <div className="text-lg font-semibold">{money(finance.data.outstanding_sen)} outstanding</div>
                <p className="text-xs text-mu">
                  {finance.data.outstanding_count} open invoices
                  {finance.data.overdue_count > 0 && <> · <span className="font-medium text-danger">{finance.data.overdue_count} overdue ({money(finance.data.overdue_sen)})</span></>}
                  {' '}· {money(finance.data.collected_sen)} collected this year
                </p>
              </>
            ) : (
              <p className="text-xs text-mu">Could not load invoices.</p>
            )}
          </Link>
        )}
        {isManager && (
          <Link to="/billing?tab=subscriptions" className="block rounded-2xl border border-bd bg-card p-5 shadow-card transition hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-ac">
            <h3 className="mb-1 text-sm font-semibold">Subscriptions</h3>
            {subs.isPending ? (
              <Skeleton className="h-7 w-28" />
            ) : subs.data ? (
              <>
                <div className="text-lg font-semibold">{money(subs.data.monthly_myr_sen)} a month</div>
                <p className="text-xs text-mu">{subs.data.active_count} active · {subs.data.upcoming.length} renewing in the next 30 days</p>
              </>
            ) : (
              <p className="text-xs text-mu">Could not load subscriptions.</p>
            )}
          </Link>
        )}
        <Card className="!mb-0">
          <h3 className="mb-1 flex items-center gap-2 text-sm font-semibold">Attendance</h3>
          {attendance.isPending ? (
            <Skeleton className="h-7 w-28" />
          ) : team ? (
            <>
              <div className="text-lg font-semibold">{team.attendance_rate ?? '-'}% present today</div>
              <p className="text-xs text-mu">
                {team.present} present · {team.clocked_in_now} clocked in now · {team.on_leave} on leave
                {team.needs_review > 0 && <> · <Link to="/attendance">{team.needs_review} to review</Link></>}
              </p>
            </>
          ) : (
            <>
              <div className="text-lg font-semibold">{attendance.data?.active ? 'Clocked in' : 'Clocked out'}</div>
              <p className="text-xs text-mu"><Link to="/attendance">Open e-Attendance</Link></p>
            </>
          )}
        </Card>
      </div>

      {summary.isError ? (
        <ErrorState title="Could not load the dashboard" message="The project figures failed to load." onRetry={() => summary.refetch()} />
      ) : (
        <>
          <div className="mb-4 grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3.5">
            {loading ? (
              Array.from({ length: 4 }, (_, i) => <Skeleton key={i} className="h-24" />)
            ) : (
              <>
                <Kpi label="Active projects" value={projects.active} to="/projects?status=ongoing" Icon={FolderKanban} accent="#4f46e5" />
                <Kpi label="Overdue projects" value={projects.overdue} to="/projects?status=overdue" Icon={AlertTriangle} accent="#e11d48" />
                <Kpi label="Pending action items" value={tasks.pending} to="/projects?status=ongoing" Icon={ClipboardList} accent="#d97706" />
                <Kpi label="Upcoming deadlines" value={deadlines.length} to="/projects?status=ongoing" Icon={CalendarClock} accent="#16a34a" />
              </>
            )}
          </div>

          <div className="mb-4 grid gap-3.5 lg:grid-cols-2">
            {loading ? (
              <>
                <Skeleton className="h-80" />
                <Skeleton className="h-80" />
              </>
            ) : (
              <>
                <ChartCard title="Project status" summary={distributionText}>
                  {distribution.length === 0 ? (
                    <p className="pt-20 text-center text-mu">No projects yet.</p>
                  ) : (
                    <ResponsiveContainer width="100%" height="100%">
                      <PieChart>
                        <Pie data={distribution} dataKey="count" nameKey="status" innerRadius={50} outerRadius={85} label>
                          {distribution.map((d, i) => (
                            <Cell key={d.status} fill={PIE_COLORS[i % PIE_COLORS.length]} />
                          ))}
                        </Pie>
                        <Tooltip />
                        <ChartLegend />
                      </PieChart>
                    </ResponsiveContainer>
                  )}
                </ChartCard>
                <ChartCard title="Task completion" summary={taskText}>
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={taskBars}>
                      <CartesianGrid strokeDasharray="3 3" vertical={false} />
                      <XAxis dataKey="name" />
                      <YAxis allowDecimals={false} />
                      <Tooltip />
                      <Bar dataKey="count" name="Action items" radius={[6, 6, 0, 0]}>
                        <Cell fill="#16a34a" />
                        <Cell fill="#d97706" />
                        <Cell fill="#e11d48" />
                      </Bar>
                    </BarChart>
                  </ResponsiveContainer>
                </ChartCard>
              </>
            )}
          </div>
        </>
      )}

      {!summary.isError && (
        <Suspense fallback={<Skeleton className="mb-4 h-72" />}>
          <AnalyticsSection />
        </Suspense>
      )}
      {!summary.isError && deadlines.length > 0 && (
        <Card>
          <h3 className="mb-2 text-sm font-semibold">Upcoming deadlines</h3>
          <ul className="grid gap-1.5 text-sm">
            {deadlines.map((d) => (
              <li key={d.project_id} className="flex flex-wrap justify-between gap-2">
                <Link to={`/projects/${d.project_id}`} className="font-medium text-ac hover:underline">{d.name}</Link>
                <span className="text-mu">{fmtDate(d.deadline)} · {d.days_left === 0 ? 'due today' : `${d.days_left} days left`}</span>
              </li>
            ))}
          </ul>
        </Card>
      )}

      <Card>
        <CalendarPanel />
      </Card>

      <Card>
        <h3 className="text-sm font-semibold">Project lifecycle</h3>
        <p className="mb-2 text-mu">Each row is a project, each column a stage of the POC pipeline.</p>
        {loading ? (
          <Skeleton className="h-32" />
        ) : summary.isError ? null : matrix.length === 0 ? (
          <EmptyState title="No projects yet" message="Projects will appear here once they are created." />
        ) : (
          <>
            <TableScroll>
              <table className="w-full min-w-170 border-collapse text-center">
                <thead>
                  <tr>
                    <th className={th + ' text-left'}>Project</th>
                    {STAGES.map((st) => (
                      <th key={st} className={th + ' text-[10px] normal-case'}>{st}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {matrix.map((p) => (
                    <tr key={p.project_id}>
                      <td className={td + ' text-left'}>
                        <Link to={`/projects/${p.project_id}`} className="font-semibold hover:underline">{p.name}</Link>
                      </td>
                      {p.stages.map((st, i) => {
                        const Icon = STATUS_ICON[st] ?? Minus
                        const label = `${STAGES[i]}: ${STAGE_STATUSES[st] ?? 'Not set'}`
                        return (
                          <td key={i} className={td}>
                            <span
                              title={label}
                              aria-label={label}
                              role="img"
                              className="inline-flex h-6 w-9 items-center justify-center gap-0.5 rounded text-[10px] font-bold text-white"
                              style={{ background: STATUS_COLOR[st] ?? STATUS_COLOR[4] }}
                            >
                              <Icon className="size-3" aria-hidden="true" />
                              <span aria-hidden="true">{STATUS_LETTER[st]}</span>
                            </span>
                          </td>
                        )
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableScroll>
            <Legend items={STAGE_STATUSES.map((l, i) => ({ color: STATUS_COLOR[i], label: `${STATUS_LETTER[i]} ${l}` }))} />
          </>
        )}
      </Card>
    </>
  )
}

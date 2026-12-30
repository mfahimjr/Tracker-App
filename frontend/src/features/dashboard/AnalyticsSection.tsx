import { useState, type ReactNode } from 'react'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { ANALYTICS_RANGES, type AnalyticsRange } from '../../api/analytics'
import { Button, Card, EmptyState, ErrorState, Skeleton } from '../../components/ui'
import { useDashboardAnalytics } from '../../hooks/useAnalytics'

interface Row {
  label: string
  value: number
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
// 'YYYY-MM' to 'Mar 2026', 'YYYY-MM-DD' to '2 Mar'.
const monthLabel = (m: string) => `${MONTHS[Number(m.slice(5, 7)) - 1] ?? m} ${m.slice(0, 4)}`
const dayLabel = (d: string) => `${Number(d.slice(8, 10))} ${MONTHS[Number(d.slice(5, 7)) - 1] ?? ''}`

// One chart with a text summary and a data table alternative (spec 6.6). The table is visually
// hidden, so screen readers get the numbers and the chart itself is hidden from them.
function SeriesCard({ title, summary, rows, unit, children }: { title: string; summary: string; rows: Row[]; unit: string; children?: ReactNode }) {
  const empty = rows.length === 0 || rows.every((r) => r.value === 0)
  return (
    <Card className="!mb-0">
      <h3 className="mb-1 text-sm font-semibold">{title}</h3>
      <p className="mb-2 text-xs text-mu">{summary}</p>
      {empty ? (
        <p className="py-8 text-center text-sm text-mu">No data in this range.</p>
      ) : (
        <div aria-hidden="true" className="h-56">
          {children ?? (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={rows}>
                <CartesianGrid strokeDasharray="3 3" />
                <XAxis dataKey="label" fontSize={11} />
                <YAxis allowDecimals={false} fontSize={11} />
                <Tooltip />
                <Bar dataKey="value" name={unit} fill="#4f46e5" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          )}
        </div>
      )}
      <table className="sr-only">
        <caption>{title}</caption>
        <thead>
          <tr>
            <th scope="col">Item</th>
            <th scope="col">{unit}</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((r) => (
            <tr key={r.label}>
              <th scope="row">{r.label}</th>
              <td>{r.value}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </Card>
  )
}

const total = (rows: Row[]) => rows.reduce((n, r) => n + r.value, 0)

// Spec 6.6 to 6.8. Loaded lazily from the Dashboard, below the existing charts.
export default function AnalyticsSection() {
  const [range, setRange] = useState<AnalyticsRange>('90d')
  const q = useDashboardAnalytics(range)
  const a = q.data

  const completed: Row[] = (a?.projects_completed ?? []).map((r) => ({ label: monthLabel(r.month), value: r.count }))
  const weekly: Row[] = (a?.tasks_completed ?? []).map((r) => ({ label: `Week of ${dayLabel(r.week_start)}`, value: r.count }))
  const bottlenecks: Row[] = (a?.stage_bottlenecks ?? []).map((r) => ({ label: r.stage, value: r.count }))
  const workload: Row[] = (a?.workload ?? []).map((r) => ({ label: r.name, value: r.open }))
  const overdueTotal = (a?.workload ?? []).reduce((n, r) => n + r.overdue, 0)
  const rate = a?.on_time_rate ?? null

  return (
    <section aria-labelledby="analytics-heading" className="mb-4">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 id="analytics-heading" className="text-lg font-semibold tracking-tight">Analytics</h2>
        <div role="group" aria-label="Analytics range" className="flex gap-1.5">
          {ANALYTICS_RANGES.map((r) => (
            <Button key={r.value} variant={r.value === range ? 'primary' : 'default'} aria-pressed={r.value === range} onClick={() => setRange(r.value)}>
              {r.label}
            </Button>
          ))}
        </div>
      </div>
      {q.isPending && (
        <div className="grid gap-3.5 lg:grid-cols-2" aria-busy="true">
          {[0, 1, 2, 3].map((i) => (
            <Skeleton key={i} className="h-72" />
          ))}
        </div>
      )}
      {q.isError && <ErrorState title="Could not load analytics" message="The other dashboard panels are not affected." onRetry={() => void q.refetch()} />}
      {a && (
        <div className="grid gap-3.5 lg:grid-cols-2">
          <SeriesCard
            title="Projects completed per month"
            unit="Projects"
            rows={completed}
            summary={`${total(completed)} projects completed in this range.`}
          />
          <SeriesCard
            title="Action items completed per week"
            unit="Action items"
            rows={weekly}
            summary={`${total(weekly)} action items completed in this range.`}
          />
          <SeriesCard
            title="Projects per lifecycle stage"
            unit="Projects"
            rows={bottlenecks.filter((r) => r.value > 0)}
            summary={
              bottlenecks.some((r) => r.value > 0)
                ? 'Current projects at each stage: ' + bottlenecks.filter((r) => r.value > 0).map((r) => `${r.label} ${r.value}`).join(', ') + '.'
                : 'No current projects.'
            }
          />
          <SeriesCard
            title="Open action items per owner"
            unit="Open"
            rows={workload}
            summary={`${total(workload)} open action items, ${overdueTotal} overdue.`}
          />
          <Card className="!mb-0 lg:col-span-2">
            <h3 className="mb-1 text-sm font-semibold">On-time rate</h3>
            {rate === null ? (
              <EmptyState title="No completed projects in this range" />
            ) : (
              <>
                <p className="text-3xl font-bold tracking-tight">{rate}%</p>
                <p className="text-xs text-mu">Share of projects completed on or before their deadline.</p>
                <div role="progressbar" aria-label="On-time rate" aria-valuemin={0} aria-valuemax={100} aria-valuenow={rate} className="mt-2 h-2 overflow-hidden rounded-full bg-acs">
                  <div className="h-full bg-ac" style={{ width: `${rate}%` }} />
                </div>
              </>
            )}
          </Card>
        </div>
      )}
    </section>
  )
}

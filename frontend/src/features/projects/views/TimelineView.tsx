import { Link } from 'react-router-dom'
import { Tag } from '../../../components/ui'
import { today } from '../../../lib/format'
import type { Project } from '../../../store/types'
import { deadlineInfo } from '../deadline'
import { timelineLayout } from './timeline'

// Read-only bars from start to deadline on a month scale (spec 1.5, 1.6). The deadline indicator is
// text beside each bar as well as the bar colour. Each row is a link, so it is keyboard reachable.
export function TimelineView({ projects }: { projects: Project[] }) {
  const layout = timelineLayout(projects, today())
  return (
    <div>
      <div className="overflow-x-auto">
        <div className="min-w-176">
          <div className="relative ml-48 h-6 border-b border-bd text-[11px] text-mu" aria-hidden="true">
            {layout.months.map((m) => (
              <span key={m.label + m.left} className="absolute top-0 truncate border-l border-bd pl-1" style={{ left: `${m.left}%`, width: `${m.width}%` }}>
                {m.label}
              </span>
            ))}
          </div>
          <ul aria-label="Project timeline" className="relative">
            {layout.todayAt !== null && (
              <li aria-hidden="true" className="pointer-events-none absolute inset-y-0 right-0 left-48 z-10 list-none">
                <span className="absolute inset-y-0 w-0.5 bg-danger" style={{ left: `${layout.todayAt}%` }} title="Today" />
                <span className="absolute -top-0.5 -translate-x-1/2 rounded bg-danger px-1 text-[10px] text-white" style={{ left: `${layout.todayAt}%` }}>Today</span>
              </li>
            )}
            {layout.bars.map(({ project: p, left, width }) => {
              const dl = deadlineInfo(p)
              return (
                <li key={p.id} className="flex items-center border-b border-bd py-1.5">
                  <Link
                    to={`/projects/${p.id}`}
                    aria-label={`${p.name}, ${p.client || 'no client'}, ${p.start ?? 'no start date'} to ${p.deadline}, ${dl.text}`}
                    className="flex w-full items-center focus-visible:outline-2 focus-visible:outline-ac"
                  >
                    <span className="w-48 shrink-0 truncate pr-2 text-sm font-medium">{p.name}</span>
                    <span className="relative h-7 flex-1">
                      <span className="absolute top-1 flex h-5 items-center rounded px-1.5 text-[11px] font-medium whitespace-nowrap text-white" style={{ left: `${left}%`, width: `${width}%`, background: dl.color, minWidth: '0.5rem' }} />
                      <span className="absolute top-1 text-xs" style={{ left: `calc(${left + width}% + 6px)` }}>{dl.text}</span>
                    </span>
                  </Link>
                </li>
              )
            })}
          </ul>
        </div>
      </div>
      {layout.noDeadline.length > 0 && (
        <section className="mt-4" aria-labelledby="timeline-no-deadline">
          <h3 id="timeline-no-deadline" className="mb-1.5 text-sm font-semibold">No deadline ({layout.noDeadline.length})</h3>
          <ul className="flex flex-wrap gap-2">
            {layout.noDeadline.map((p) => (
              <li key={p.id}>
                <Link to={`/projects/${p.id}`} className="inline-flex items-center gap-2 rounded-lg border border-bd bg-card px-2.5 py-1 text-sm hover:border-ac">
                  {p.name} <Tag color="var(--s3)">No deadline</Tag>
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  )
}
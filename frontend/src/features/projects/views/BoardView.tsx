import { Link } from 'react-router-dom'
import { Avatar } from '../../../components/Avatar'
import { Tag } from '../../../components/ui'
import type { Project } from '../../../store/types'
import { deadlineInfo } from '../deadline'
import { boardColumns } from './board'

// One column per stage plus Completed. Cards are links, so Tab and Enter work and a screen reader
// hears the project as one labelled item (spec 1.7, 1.8). Cards are not draggable: stage status is
// edited on the Stages tab.
export function BoardView({ projects }: { projects: Project[] }) {
  const columns = boardColumns(projects)
  return (
    <div className="flex gap-3 overflow-x-auto pb-3" role="group" aria-label="Projects by stage">
      {columns.map((col) => (
        <section key={col.key} aria-labelledby={`board-col-${col.key}`} className="w-64 shrink-0 rounded-xl border border-bd bg-bg/60 p-2">
          <h3 id={`board-col-${col.key}`} className="mb-2 flex items-center justify-between gap-2 px-1 text-sm font-semibold">
            <span>{col.title}</span>
            <span className="rounded-full bg-acs px-2 text-xs" aria-label={`${col.projects.length} ${col.projects.length === 1 ? 'project' : 'projects'}`}>
              {col.projects.length}
            </span>
          </h3>
          <ul className="flex flex-col gap-2">
            {col.projects.map((p) => {
              const dl = deadlineInfo(p)
              return (
                <li key={p.id}>
                  <Link
                    to={`/projects/${p.id}`}
                    aria-label={`${p.name}, ${p.client || 'no client'}, ${dl.text}${p.ownerName ? `, owner ${p.ownerName}` : ''}`}
                    className="block rounded-lg border border-bd bg-card p-2.5 shadow-card hover:border-ac focus-visible:outline-2 focus-visible:outline-ac"
                  >
                    <span className="block text-sm font-semibold">{p.name}</span>
                    <span className="block truncate text-xs text-mu">{p.client}</span>
                    <span className="mt-2 flex items-center justify-between gap-2">
                      <Tag color={dl.color}>{dl.text}</Tag>
                      {p.ownerName && <Avatar name={p.ownerName} size="size-6 text-[10px]" />}
                    </span>
                  </Link>
                </li>
              )
            })}
            {col.projects.length === 0 && <li className="px-1 py-2 text-xs text-mu">No projects</li>}
          </ul>
        </section>
      ))}
    </div>
  )
}
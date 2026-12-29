import { Link } from 'react-router-dom'
import type { TaskDto } from '../../../api/tasks'
import { Card, ErrorState, Skeleton, Tag } from '../../../components/ui'
import { STAGES } from '../../../config/lifecycle'
import { useProjectActivity } from '../../../hooks/useTaskDetails'
import { fmtDate } from '../../../lib/format'
import type { Project } from '../../../store/types'
import { currentStageIndex, lifecycleProgress, stageName, stageStatusName, taskProgress } from '../deadline'
import { ProgressBar } from '../ProgressBar'
import { ActivityList } from './ActivityList'
import { STATUS_COLOR } from '../views/ListView'

// Spec 3.3: progress, "Now at", the next three due action items and the latest five activity entries.
export function OverviewTab({ project: p, tasks, onOpenTask }: { project: Project; tasks: TaskDto[]; onOpenTask: (id: number) => void }) {
  const k = currentStageIndex(p)
  const done = tasks.filter((t) => t.done).length
  const next = tasks
    .filter((t) => !t.done && t.due)
    .sort((a, b) => a.due!.localeCompare(b.due!))
    .slice(0, 3)
  const activity = useProjectActivity(Number(p.id), 1, 5)
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card className="!mb-0 flex flex-col gap-3">
        <ProgressBar label="Lifecycle" value={lifecycleProgress(p.stages)} detail={`${p.stages.filter((s) => s === 0).length}/${STAGES.length} stages complete`} tone="primary" />
        <ProgressBar label="Action items" value={taskProgress(done, tasks.length)} detail={`${done}/${tasks.length} done`} tone="success" />
        <p className="text-sm">
          <span className="text-mu">Now at </span>
          {stageName(k)} <Tag color={STATUS_COLOR[p.stages[k]]}>{stageStatusName(p.stages[k])}</Tag>
        </p>
        {p.description && <p className="text-sm whitespace-pre-wrap">{p.description}</p>}
      </Card>
      <Card className="!mb-0">
        <h3 className="mb-2 text-sm font-semibold">Next due action items</h3>
        {next.length === 0 ? (
          <p className="text-sm text-mu">Nothing is due.</p>
        ) : (
          <ul className="flex flex-col gap-1 text-sm">
            {next.map((t) => (
              <li key={t.id} className="flex justify-between gap-2">
                <button type="button" className="cursor-pointer text-left text-ac hover:underline" onClick={() => onOpenTask(t.id)}>{t.text}</button>
                <span className="text-mu">{fmtDate(t.due)}</span>
              </li>
            ))}
          </ul>
        )}
      </Card>
      <Card className="!mb-0 lg:col-span-2">
        <h3 className="mb-2 flex justify-between text-sm font-semibold">
          Latest activity
          <Link to="?tab=activity" className="text-xs font-medium text-ac hover:underline">See all</Link>
        </h3>
        {activity.isPending && <Skeleton className="h-16" />}
        {activity.isError && <ErrorState title="Could not load activity" onRetry={() => void activity.refetch()} />}
        {activity.data && <ActivityList entries={activity.data.data} />}
      </Card>
    </div>
  )
}
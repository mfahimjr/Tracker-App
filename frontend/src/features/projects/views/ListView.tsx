import { useNavigate } from 'react-router-dom'
import { Avatar } from '../../../components/Avatar'
import { Button, Card, Tag } from '../../../components/ui'
import { STAGES } from '../../../config/lifecycle'
import { fmtDate } from '../../../lib/format'
import type { Project } from '../../../store/types'
import { currentStageIndex, deadlineInfo, lifecycleProgress, stageName, stageStatusName, taskProgress } from '../deadline'
import { ProgressBar } from '../ProgressBar'

export const STATUS_COLOR = ['var(--s0)', 'var(--s1)', 'var(--s2)', 'var(--s3)', 'var(--s4)']

interface Props {
  projects: Project[]
  canManage: boolean
  onOpen: (p: Project) => void
  onEdit: (p: Project) => void
  onDelete: (p: Project) => void
}

// The existing project cards, unchanged in content and actions (spec 1.3).
export function ListView({ projects, canManage, onOpen, onEdit, onDelete }: Props) {
  return (
    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      {projects.map((p) => (
        <ProjectCard key={p.id} project={p} canManage={canManage} onOpen={() => onOpen(p)} onEdit={() => onEdit(p)} onDelete={() => onDelete(p)} />
      ))}
    </div>
  )
}

function ProjectCard({
  project: p,
  canManage,
  onOpen,
  onEdit,
  onDelete,
}: {
  project: Project
  canManage: boolean
  onOpen: () => void
  onEdit: () => void
  onDelete: () => void
}) {
  const navigate = useNavigate()
  const k = currentStageIndex(p)
  const dl = deadlineInfo(p)
  const counts = p.taskCounts ?? { total: 0, done: 0 }
  const completeStages = p.stages.filter((s) => s === 0).length
  return (
    <Card className="!mb-0 flex flex-col gap-3">
      <div className="flex items-start justify-between gap-2">
        <div className="flex items-start gap-2">
          {p.ownerName && <Avatar name={p.ownerName} />}
          <div>
            <h3 className="font-semibold">{p.name}</h3>
            <p className="text-xs text-mu">{[p.code, p.client, p.ownerName].filter(Boolean).join(' · ')}</p>
          </div>
        </div>
        <Tag color={dl.color}>{dl.text}</Tag>
      </div>
      <p className="text-sm">
        <span className="text-mu">Now at </span>
        {stageName(k)} <Tag color={STATUS_COLOR[p.stages[k]]}>{stageStatusName(p.stages[k])}</Tag>
      </p>
      <p className="text-xs text-mu">
        {fmtDate(p.start)} to {fmtDate(p.deadline)}
        {p.derivedStatus && <> · {p.derivedStatus}</>}
      </p>
      <ProgressBar label="Lifecycle" value={lifecycleProgress(p.stages)} detail={`${completeStages}/${STAGES.length} stages complete`} tone="primary" />
      <ProgressBar label="Action items" value={taskProgress(counts.done, counts.total)} detail={`${counts.done}/${counts.total} done`} tone="success" />
      <div className="mt-auto flex flex-wrap gap-1">
        <Button variant="ghost" onClick={onOpen}>Open</Button>
        {canManage && <Button variant="ghost" onClick={onEdit}>Edit</Button>}
        <Button variant="ghost" onClick={() => navigate(`/calendar?project=${p.id}`)}>Calendar</Button>
        {canManage && <Button variant="danger" onClick={onDelete}>Delete</Button>}
      </div>
    </Card>
  )
}
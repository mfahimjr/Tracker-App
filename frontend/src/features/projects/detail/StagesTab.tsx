import { Card, Tag } from '../../../components/ui'
import { STAGES, STAGE_STATUSES, type StageStatus } from '../../../config/lifecycle'
import { useSetStage } from '../../../hooks/useProjects'
import type { Project } from '../../../store/types'
import { stageStatusName } from '../deadline'
import { STATUS_COLOR } from '../views/ListView'
import { FIELD } from '../ProjectFilterBar'

// The ten stages in lifecycle order. Managers change a status here, as the old detail view allowed.
export function StagesTab({ project: p, canManage }: { project: Project; canManage: boolean }) {
  const setStage = useSetStage()
  return (
    <Card>
      <h3 className="mb-2 font-semibold">Lifecycle stages</h3>
      <ol className="grid gap-2 sm:grid-cols-2">
        {STAGES.map((name, i) => (
          <li key={name} className="flex items-center justify-between gap-2 rounded-lg border border-bd px-3 py-2 text-sm">
            <span>{i + 1}. {name}</span>
            {canManage ? (
              <select
                aria-label={`Status of ${name}`}
                value={STAGE_STATUSES[p.stages[i]]}
                disabled={setStage.isPending}
                onChange={(e) => setStage.mutate({ id: p.id, stage: i, status: e.target.value as StageStatus })}
                className={FIELD}
              >
                {STAGE_STATUSES.map((s) => (
                  <option key={s} value={s}>{s}</option>
                ))}
              </select>
            ) : (
              <Tag color={STATUS_COLOR[p.stages[i]]}>{stageStatusName(p.stages[i])}</Tag>
            )}
          </li>
        ))}
      </ol>
    </Card>
  )
}
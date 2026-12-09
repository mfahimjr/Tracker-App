import { STAGES, STAGE_STATUSES } from '../../config/lifecycle'
import { daysTo, today as todayIso } from '../../lib/format'
import type { DerivedStatus, Project } from '../../store/types'

// A project is complete when every stage is Complete (status index 0).
export const isProjectDone = (p: Project) => p.stages.every((s) => s === 0)

const dayText = (n: number) => n + (n === 1 ? ' day' : ' days')

// Share of Complete stages, 0 to 1 (spec 10.6). Independent of task progress.
export function lifecycleProgress(stages: number[]): number {
  return stages.filter((s) => s === 0).length / STAGES.length
}

// Done tasks over total, 0 when there are no tasks (spec 10.6). Independent of lifecycle progress.
export const taskProgress = (done: number, total: number) => (total > 0 ? done / total : 0)

// "N days overdue" for an open task past its due date, otherwise null (spec 11.3).
export function taskOverdueText(t: { due: string | null; done: boolean }, today: string = todayIso()): string | null {
  if (t.done || !t.due) return null
  const n = daysTo(t.due, today)
  return n < 0 ? dayText(-n) + ' overdue' : null
}

// Same precedence as the backend ProjectResource. Computed on read and never stored (spec 11.4).
export function derivedStatus(p: Pick<Project, 'stages' | 'deadline'>, today: string = todayIso()): DerivedStatus {
  const { stages } = p
  if (stages.every((s) => s === 0)) return 'Completed'
  if (stages.some((s) => s === 2)) return 'On hold'
  if (p.deadline && p.deadline < today) return 'Overdue'
  if (stages.every((s) => s === 3 || s === 4)) return 'Upcoming'
  return 'Ongoing'
}

// Deadline indicator text and colour, as in the prototype's dlInfo().
export function deadlineInfo(p: Project, today: string = todayIso()): { text: string; color: string } {
  if (isProjectDone(p)) return { text: 'Completed', color: 'var(--s0)' }
  if (!p.deadline) return { text: 'No deadline', color: 'var(--s3)' }
  const n = daysTo(p.deadline, today)
  const abs = Math.abs(n)
  const unit = abs === 1 ? ' day' : ' days'
  if (n < 0) return { text: abs + unit + ' overdue', color: 'var(--s2)' }
  if (n === 0) return { text: 'Due today', color: 'var(--s1)' }
  return { text: n + unit + ' left', color: n <= 7 ? 'var(--s1)' : 'var(--s3)' }
}

// The stage the project is "now at": the first In progress or On hold stage, otherwise the first
// stage not yet started, otherwise the last stage.
export function currentStageIndex(p: Project) {
  let k = p.stages.findIndex((s) => s === 1 || s === 2)
  if (k < 0) k = p.stages.findIndex((s) => s >= 3)
  if (k < 0) k = STAGES.length - 1
  return k
}

export const stageStatusName = (s: number) => STAGE_STATUSES[s]
export const stageName = (i: number) => STAGES[i]

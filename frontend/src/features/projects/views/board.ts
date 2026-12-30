import { STAGES } from '../../../config/lifecycle'
import type { Project } from '../../../store/types'
import { currentStageIndex, isProjectDone } from '../deadline'

export const COMPLETED_COLUMN = 'completed'

export interface BoardColumn {
  key: string
  title: string
  projects: Project[]
}

// One column per lifecycle stage plus Completed (spec 1.4). A project sits in the column of its
// "Now at" stage, or in Completed when every stage is complete, so it is in exactly one column.
export function boardColumns(projects: Project[]): BoardColumn[] {
  const columns: BoardColumn[] = [
    ...STAGES.map((title, i) => ({ key: String(i), title, projects: [] as Project[] })),
    { key: COMPLETED_COLUMN, title: 'Completed', projects: [] },
  ]
  for (const p of projects) {
    const index = isProjectDone(p) ? STAGES.length : currentStageIndex(p)
    columns[index].projects.push(p)
  }
  return columns
}
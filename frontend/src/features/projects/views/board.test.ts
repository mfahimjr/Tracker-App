import { describe, expect, it } from 'vitest'
import fc from 'fast-check'
import { STAGES } from '../../../config/lifecycle'
import type { Project } from '../../../store/types'
import { currentStageIndex, isProjectDone } from '../deadline'
import { boardColumns, COMPLETED_COLUMN } from './board'

const stagesArb = fc.array(fc.integer({ min: 0, max: 4 }), { minLength: STAGES.length, maxLength: STAGES.length })
const projectsArb = fc.array(stagesArb, { maxLength: 30 }).map((all) =>
  all.map((stages, i): Project => ({ id: String(i + 1), name: `P${i}`, client: 'C', start: null, deadline: null, stages, tasks: [] })),
)

describe('boardColumns', () => {
  // Feature: tracker-2-phase2-extras, Property 3: Board grouping places each project in exactly one column
  // **Validates: Requirements 1.4**
  it('Feature: tracker-2-phase2-extras, Property 3: Board grouping places each project in exactly one column', () => {
    fc.assert(
      fc.property(projectsArb, (projects) => {
        const columns = boardColumns(projects)
        expect(columns).toHaveLength(STAGES.length + 1)
        for (const p of projects) {
          const holding = columns.filter((c) => c.projects.some((x) => x.id === p.id))
          expect(holding).toHaveLength(1)
          expect(holding[0].key).toBe(isProjectDone(p) ? COMPLETED_COLUMN : String(currentStageIndex(p)))
        }
        expect(columns.reduce((n, c) => n + c.projects.length, 0)).toBe(projects.length)
      }),
      { numRuns: 100 },
    )
  })
})
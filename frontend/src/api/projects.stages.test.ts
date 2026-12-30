import fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { STAGES, STAGE_STATUSES } from '../config/lifecycle'
import { fromProject, toProject, type ProjectDto } from './projects'

describe('project stage adapter', () => {
  // Feature: tracker-2-foundation, Property 14: Stage adapter round trip
  // Validates: Requirements 10.12
  it('Feature: tracker-2-foundation, Property 14: Stage adapter round trip', () => {
    fc.assert(
      fc.property(
        fc.array(fc.constantFrom(...STAGE_STATUSES), { minLength: STAGES.length, maxLength: STAGES.length }),
        (statuses) => {
          const dto: ProjectDto = {
            id: 1,
            code: 'P-1',
            name: 'n',
            client: 'c',
            description: null,
            owner: null,
            start: null,
            deadline: null,
            stages: statuses.map((status, index) => ({ index, name: STAGES[index], status })),
            derived_status: 'Ongoing',
            task_counts: { total: 0, done: 0 },
          }
          const project = toProject(dto)
          const payload = fromProject({
            name: project.name,
            client: project.client,
            start: project.start,
            deadline: project.deadline,
            stages: project.stages,
          })
          expect(payload.stages).toEqual(statuses)
        },
      ),
      { numRuns: 100 },
    )
  })
})

import { describe, it, expect } from 'vitest'
import fc from 'fast-check'
import { STAGES } from '../../config/lifecycle'
import { lifecycleProgress, taskProgress } from './deadline'

const stagesArb = fc.array(fc.integer({ min: 0, max: 4 }), { minLength: STAGES.length, maxLength: STAGES.length })
const countsArb = fc
  .tuple(fc.nat(1000), fc.nat(1000))
  .map(([a, b]) => ({ done: Math.min(a, b), total: Math.max(a, b) }))

describe('deadline progress', () => {
  // Feature: tracker-2-foundation, Property 13: Lifecycle progress and task progress are independent
  // **Validates: Requirements 10.6**
  it('Feature: tracker-2-foundation, Property 13: Lifecycle progress and task progress are independent', () => {
    fc.assert(
      fc.property(stagesArb, stagesArb, countsArb, countsArb, (s1, s2, c1, c2) => {
        const complete = s1.filter((s) => s === 0).length
        expect(lifecycleProgress(s1)).toBe(complete / 10)
        expect(taskProgress(c1.done, c1.total)).toBe(c1.total === 0 ? 0 : c1.done / c1.total)

        // Changing one input never changes the other output.
        const lifeBefore = lifecycleProgress(s1)
        const taskBefore = taskProgress(c1.done, c1.total)
        taskProgress(c2.done, c2.total)
        lifecycleProgress(s2)
        expect(lifecycleProgress(s1)).toBe(lifeBefore)
        expect(taskProgress(c1.done, c1.total)).toBe(taskBefore)
      }),
      { numRuns: 100 },
    )
  })
})

import { describe, expect, it } from 'vitest'
import fc from 'fast-check'
import { deadlineInfo, derivedStatus, isProjectDone } from './deadline'
import { toIso } from '../../lib/format'
import type { Project } from '../../store/types'

// Feature: tracker-2-foundation, Property 16: Passing time does not change project state
// **Validates: Requirements 11.4**

const isoAt = (offset: number) => toIso(new Date(2020, 0, 1 + offset))

const dayArb = fc.integer({ min: 0, max: 3650 })
const stagesArb = fc.array(fc.integer({ min: 0, max: 4 }), { minLength: 10, maxLength: 10 })
const deadlineArb = fc.option(dayArb.map(isoAt), { nil: null })

const mk = (stages: number[], deadline: string | null) => ({ stages, deadline }) as unknown as Project

describe('Property 16: Passing time does not change project state', () => {
  it('Feature: tracker-2-foundation, Property 16: Passing time does not change project state', () => {
    fc.assert(
      fc.property(stagesArb, deadlineArb, dayArb, dayArb, (stages, deadline, t1, t2) => {
        const p = mk([...stages], deadline)
        const before = JSON.stringify(p)
        const a = derivedStatus(p, isoAt(t1))
        const b = derivedStatus(p, isoAt(t2))
        const ia = deadlineInfo(p, isoAt(t1))
        const ib = deadlineInfo(p, isoAt(t2))

        // Evaluating at different times never mutates stage statuses or deadline.
        expect(JSON.stringify(p)).toBe(before)
        expect(p.stages).toEqual(stages)
        expect(isProjectDone(p)).toBe(stages.every((s) => s === 0))

        // Completed state does not depend on today.
        expect(a === 'Completed').toBe(b === 'Completed')
        expect(ia.text === 'Completed').toBe(b === 'Completed')
        expect(ib.text === 'Completed').toBe(b === 'Completed')

        // Statuses may differ only through the overdue flag.
        if (a !== b) {
          expect([a, b]).toContain('Overdue')
          const other = a === 'Overdue' ? b : a
          expect(['Ongoing', 'Upcoming']).toContain(other)
        }
        // On hold wins over time.
        if (stages.some((s) => s === 2) && !stages.every((s) => s === 0)) {
          expect(a).toBe('On hold')
          expect(b).toBe('On hold')
        }
      }),
      { numRuns: 100 },
    )
  })

  it('a project with no deadline never becomes overdue', () => {
    fc.assert(
      fc.property(stagesArb, dayArb, (stages, t) => {
        expect(derivedStatus(mk(stages, null), isoAt(t))).not.toBe('Overdue')
      }),
      { numRuns: 100 },
    )
  })
})

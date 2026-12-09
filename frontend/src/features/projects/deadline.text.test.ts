import { describe, expect, it } from 'vitest'
import fc from 'fast-check'
import { deadlineInfo, taskOverdueText } from './deadline'
import { toIso } from '../../lib/format'
import type { Project } from '../../store/types'

// Feature: tracker-2-foundation, Property 15: Deadline text reflects the day difference
// **Validates: Requirements 11.1, 11.2, 11.3, 11.5**

const isoAt = (offset: number) => toIso(new Date(2020, 0, 1 + offset))

const dateArb = fc.integer({ min: 0, max: 3650 })
const diffArb = fc.integer({ min: -400, max: 400 })

// At least one stage is not Complete (status index 0), so the project is not done.
const openStagesArb = fc
  .array(fc.integer({ min: 0, max: 4 }), { minLength: 10, maxLength: 10 })
  .filter((s) => s.some((x) => x !== 0))

const mk = (stages: number[], deadline: string | null) => ({ stages, deadline }) as unknown as Project

describe('Property 15: Deadline text reflects the day difference', () => {
  it('Feature: tracker-2-foundation, Property 15: Deadline text reflects the day difference', () => {
    fc.assert(
      fc.property(dateArb, diffArb, openStagesArb, (t, diff, stages) => {
        const today = isoAt(t)
        const deadline = isoAt(t + diff)
        const { text } = deadlineInfo(mk(stages, deadline), today)
        const abs = Math.abs(diff)
        const unit = abs === 1 ? 'day' : 'days'
        expect(text.length).toBeGreaterThan(0)
        if (diff === 0) expect(text).toBe('Due today')
        else if (diff > 0) expect(text).toBe(`${abs} ${unit} left`)
        else expect(text).toBe(`${abs} ${unit} overdue`)
      }),
      { numRuns: 100 },
    )
  })

  it('returns "Completed" when every stage is Complete, regardless of deadline', () => {
    fc.assert(
      fc.property(dateArb, diffArb, (t, diff) => {
        const stages = Array(10).fill(0)
        expect(deadlineInfo(mk(stages, isoAt(t + diff)), isoAt(t)).text).toBe('Completed')
      }),
      { numRuns: 100 },
    )
  })

  it('taskOverdueText states the overdue day count for open tasks past due, else null', () => {
    fc.assert(
      fc.property(dateArb, diffArb, fc.boolean(), (t, diff, done) => {
        const r = taskOverdueText({ due: isoAt(t + diff), done }, isoAt(t))
        if (done || diff >= 0) expect(r).toBeNull()
        else expect(r).toBe(`${-diff} ${-diff === 1 ? 'day' : 'days'} overdue`)
      }),
      { numRuns: 100 },
    )
    expect(taskOverdueText({ due: null, done: false }, '2024-01-01')).toBeNull()
  })
})

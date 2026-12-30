import fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { parseParams, serializeParams, type ProjectParams } from './projects'

// Each key is optional; strings are non-empty because empty values are omitted by design.
const paramsArb: fc.Arbitrary<ProjectParams> = fc.record(
  {
    search: fc.string({ minLength: 1 }),
    status: fc.string({ minLength: 1 }),
    stage: fc.integer({ min: 0, max: 9 }),
    owner: fc.integer({ min: 1, max: 1_000_000 }),
    sort: fc.string({ minLength: 1 }),
    direction: fc.constantFrom('asc' as const, 'desc' as const),
    page: fc.integer({ min: 1, max: 10_000 }),
    per_page: fc.integer({ min: 1, max: 100 }),
  },
  { requiredKeys: [] },
)

describe('project filter params', () => {
  // Feature: tracker-2-foundation, Property 12: Filter state round trip
  // Validates: Requirements 10.5
  it('Feature: tracker-2-foundation, Property 12: Filter state round trip', () => {
    fc.assert(
      fc.property(paramsArb, (params) => {
        expect(parseParams(serializeParams(params))).toEqual(params)
      }),
      { numRuns: 100 },
    )
  })
})

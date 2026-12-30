import fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { resolveTheme } from './resolve'

// Feature: tracker-2-foundation, Property 1: Theme resolution
// **Validates: Requirements 3.4, 3.5, 3.6**
describe('Feature: tracker-2-foundation, Property 1: Theme resolution', () => {
  const stored = fc.oneof(
    fc.constantFrom<string | null>('light', 'dark', 'system', null),
    fc.string(),
  )

  it('explicit dark/light win, otherwise follows the system flag', () => {
    fc.assert(
      fc.property(stored, fc.boolean(), (value, systemDark) => {
        const result = resolveTheme(value, systemDark)
        if (value === 'dark') expect(result).toBe('dark')
        else if (value === 'light') expect(result).toBe('light')
        else expect(result === 'dark').toBe(systemDark)
      }),
      { numRuns: 100 },
    )
  })
})

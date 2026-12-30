import { describe, expect, it } from 'vitest'
import fc from 'fast-check'
import { INVITATION_STATUSES, LEAD_TIMES, NOTIFICATION_CATEGORIES, THEMES } from './constants'
import { fromDisplayLocal, toDisplayLocal } from './displayTime'

// Phase 2 completion 32.12. These arrays mirror backend/tests/Unit/Phase2EnumParityTest.php,
// so a change to an enum or a constant on either side fails a test.
const BACKEND_ENUMS = {
  Theme: ['light', 'dark', 'system'],
  LeadTime: [0, 60, 1440],
  NotificationCategory: ['leave', 'reminders', 'action_items', 'project_deadlines', 'announcements', 'attendance', 'billing', 'alerts'],
  InvitationStatus: ['Pending', 'Expired', 'Accepted', 'Revoked'],
}

describe('phase 2 constants match the backend enums', () => {
  it('match by value and position', () => {
    expect([...THEMES]).toEqual(BACKEND_ENUMS.Theme)
    expect(LEAD_TIMES.map((l) => l.value)).toEqual(BACKEND_ENUMS.LeadTime)
    expect(NOTIFICATION_CATEGORIES.map((c) => c.value)).toEqual(BACKEND_ENUMS.NotificationCategory)
    expect([...INVITATION_STATUSES]).toEqual(BACKEND_ENUMS.InvitationStatus)
  })
})

// Phase 2 completion 8.7: Malaysian wall-clock time and back gives the same instant, in any browser timezone.
describe('display time round trip', () => {
  it('converts a known instant', () => {
    expect(toDisplayLocal('2026-12-10T01:30:00Z')).toBe('2026-12-10T09:30')
    expect(fromDisplayLocal('2026-12-11T00:30')).toBe('2026-12-10T16:30:00Z')
  })

  it('round-trips every minute-precision instant', () => {
    const minute = 60_000
    fc.assert(
      fc.property(fc.integer({ min: 0, max: Math.floor(4102444800000 / minute) }), (m) => {
        const iso = new Date(m * minute).toISOString().replace('.000Z', 'Z')
        expect(fromDisplayLocal(toDisplayLocal(iso))).toBe(iso)
      }),
    )
  })
})

import { describe, expect, it } from 'vitest'
import { LEAVE_ACTIONS, LEAVE_PERIODS, LEAVE_STATUSES, LEAVE_TYPES } from './constants'

// Feature: tracker-2-leave, Property 19: Frontend leave constants match the backend enums
// **Validates: Requirements 1.3, 16.10**

// The frontend cannot import PHP, so these arrays are the oracle. They mirror the case
// values (in declaration order) of App\Enums\LeaveType, LeavePeriod, LeaveStatus and
// LeaveAction. backend/tests/Unit/LeaveEnumParityTest.php asserts the same arrays
// against the enums, so drift on either side fails a test.
const BACKEND_ENUMS = {
  LeaveType: ['Annual', 'Medical', 'Unpaid', 'Replacement'],
  LeavePeriod: ['Full', 'AM', 'PM'],
  LeaveStatus: ['Pending', 'Approved', 'Rejected', 'Cancelled'],
  LeaveAction: ['Submitted', 'Updated', 'Approved', 'Rejected', 'Cancelled', 'Clarification requested'],
} as const

const PAIRS: [string, readonly string[], readonly string[]][] = [
  ['LEAVE_TYPES', LEAVE_TYPES, BACKEND_ENUMS.LeaveType],
  ['LEAVE_PERIODS', LEAVE_PERIODS, BACKEND_ENUMS.LeavePeriod],
  ['LEAVE_STATUSES', LEAVE_STATUSES, BACKEND_ENUMS.LeaveStatus],
  ['LEAVE_ACTIONS', LEAVE_ACTIONS, BACKEND_ENUMS.LeaveAction],
]

describe('Property 19: Frontend leave constants match the backend enums', () => {
  it.each(PAIRS)('%s matches the backend enum by value and position', (name, actual, expected) => {
    expect(actual.length, `${name} length`).toBe(expected.length)
    expected.forEach((value, i) => {
      expect(actual[i], `${name}[${i}] should be '${value}'`).toBe(value)
    })
  })
})

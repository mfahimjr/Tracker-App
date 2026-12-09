import type { EntitledLeaveType } from '../../api/leaves'
import { LEAVE_TYPES } from '../../lib/constants'

// Unpaid has no cap and so no Entitlement (spec 8.10).
export const ENTITLED_TYPES = LEAVE_TYPES.filter((t): t is EntitledLeaveType => t !== 'Unpaid')
export const MAX_ENTITLEMENT = 365

// Mirrors StoreLeaveEntitlementRequest: 0 or a multiple of 0.5 up to 365 (spec 8.9). The
// "not below used + pending" rule needs the database, so only the server checks it (spec 8.7).
export function entitlementError(raw: string): string | null {
  if (raw.trim() === '') return 'Enter the number of days.'
  const n = Number(raw)
  if (!Number.isFinite(n) || n < 0 || n > MAX_ENTITLEMENT) return `Enter a number from 0 to ${MAX_ENTITLEMENT}.`
  if (!Number.isInteger(n * 2)) return 'Use whole or half days (a multiple of 0.5).'
  return null
}

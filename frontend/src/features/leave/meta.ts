import type { LeavePeriod, MaskedLeaveType } from '../../api/leaves'
import { addDays, fmtDate, parseIso, toIso } from '../../lib/format'

// Roster, calendar and summary mask Medical as "Away" for viewers who may not see details (spec 11.8).
export const TYPE_COLOR: Record<MaskedLeaveType, string> = {
  Annual: 'var(--ac)',
  Medical: 'var(--s2)',
  Unpaid: 'var(--s3)',
  Replacement: 'var(--s1)',
  Away: 'var(--mu)',
}

export const PERIOD_LABEL: Record<LeavePeriod, string> = { Full: 'Full day', AM: 'AM', PM: 'PM' }

export const dateRange = (from: string, to: string) => (from === to ? fmtDate(from) : `${fmtDate(from)} – ${fmtDate(to)}`)

// Monday-first grid of whole weeks covering the month of `iso`. At most 42 days, inside the
// API's 93-day range limit for calendar and availability.
export function monthGrid(iso: string) {
  const d = parseIso(iso)
  const first = new Date(d.getFullYear(), d.getMonth(), 1)
  const leading = (first.getDay() + 6) % 7
  const cells = Math.ceil((leading + new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()) / 7) * 7
  const from = toIso(new Date(first.getFullYear(), first.getMonth(), 1 - leading))
  return { from, to: addDays(from, cells - 1), cells, month: d.getMonth(), year: d.getFullYear() }
}

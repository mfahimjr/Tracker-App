import type { LeaveDto } from '../../api/leaves'
import { today } from '../../lib/format'

// `can.update` and `can.cancel` come from LeaveRequestPolicy, which only answers "who"
// (Applicant, or a Manager for cancel). The status rules live in LeaveRequestController
// (409 otherwise), so the same conditions are mirrored here to hide actions the API refuses.

// Spec 14.13, 3.3: only the Applicant's Pending applications are editable.
export const canEditLeave = (l: LeaveDto) => l.can.update && l.status === 'Pending'

// Spec 14.13, 4.1-4.3, 4.6: Pending, or Approved leave whose end date is today or later.
export const canCancelLeave = (l: LeaveDto, on = today()) =>
  l.can.cancel && (l.status === 'Pending' || (l.status === 'Approved' && l.to >= on))
// Spec 14.14, 5.8, 5.9: Managers decide Pending applications. `can.decide` comes from
// LeaveRequestPolicy::decide, which already refuses Staff and the Manager's own application.
export const showDecisionPanel = (l: LeaveDto, isManager: boolean) => isManager && l.status === 'Pending' && l.can.decide

<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;

// Master prompt section 9. Status rules (only Pending can be decided, and so on) are checked
// in LeaveRequestController so the client gets a 422 with a reason instead of a bare 403.
class LeaveRequestPolicy
{
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, LeaveRequest $leave): bool
    {
        return $this->isManager($user) || $leave->user_id === $user->id;
    }

    /**
     * Reason, notes, Attachment and the Medical type are Restricted_Data, readable only by the
     * Applicant and Managers (spec 11.4, 11.5, 11.8). Everyone else sees Medical as "Away".
     */
    public function canSeeDetails(User $user, LeaveRequest $leave): bool
    {
        return $leave->user_id === $user->id || $this->isManager($user);
    }

    /** Downloading the Attachment follows the same rule as the other Restricted_Data (spec 11.6). */
    public function viewAttachment(User $user, LeaveRequest $leave): bool
    {
        return $this->canSeeDetails($user, $leave);
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Applying on behalf of someone else. */
    public function createFor(User $user, User $employee): bool
    {
        return $employee->id === $user->id || $this->isManager($user);
    }

    public function update(User $user, LeaveRequest $leave): bool
    {
        return $leave->user_id === $user->id;
    }

    /** Approve, reject or ask for clarification. Nobody decides their own leave. */
    public function decide(User $user, LeaveRequest $leave): bool
    {
        return $this->isManager($user) && $leave->user_id !== $user->id;
    }

    public function cancel(User $user, LeaveRequest $leave): bool
    {
        return $leave->user_id === $user->id || $this->isManager($user);
    }

    /** View and edit the per-user yearly Entitlements. */
    public function manageEntitlements(User $user): bool
    {
        return $this->isManager($user);
    }

    /** Staffing availability and conflict view (spec 9.4, 9.5). */
    public function viewAvailability(User $user): bool
    {
        return $this->isManager($user);
    }

    /** Balances of other people. */
    public function viewBalancesOf(User $user, User $employee): bool
    {
        return $employee->id === $user->id || $this->isManager($user);
    }
}

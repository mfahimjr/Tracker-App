<?php

namespace App\Enums;

// Derived from accepted_at, revoked_at and expires_at. Keep in sync with INVITATION_STATUSES in the frontend.
enum InvitationStatus: string
{
    case Pending = 'Pending';
    case Expired = 'Expired';
    case Accepted = 'Accepted';
    case Revoked = 'Revoked';
}

<?php

namespace App\Support\Scope;

/** Alasan penolakan. Hanya untuk audit/log; respons ke pengguna tetap generik (PRD J.1). */
enum DenialReason: string
{
    case NoSession = 'no_session';
    case AccountInactive = 'account_inactive';
    case MfaRequired = 'mfa_required';
    case NoPermission = 'no_permission';
    case OutOfScope = 'out_of_scope';
    case FieldForbidden = 'field_forbidden';
    case StatusNotAllowed = 'status_not_allowed';
    case SelfApproval = 'self_approval';
    case FeatureDisabled = 'feature_disabled';

    /** Objek di luar scope: 404 agar tidak bisa dienumerasi; selain itu 403. */
    public function httpStatus(): int
    {
        return $this === self::OutOfScope ? 404 : 403;
    }
}

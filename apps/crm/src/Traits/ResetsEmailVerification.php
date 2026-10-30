<?php
// src/Traits/ResetsEmailVerification.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

/**
 * Voids a stored email verification when the address changes.
 *
 * A verification stamp belongs to one address. Editing the address,
 * including a plus tag or a typo correction, means the new one has
 * never been confirmed, so the stamp and any outstanding token have
 * to go with it. The auto-send path then sees an unverified contact
 * and issues a fresh verification.
 *
 * Requires email, email_verified_at, email_verify_token, and
 * email_verify_expires on the model. Call from setAutoFields().
 */
trait ResetsEmailVerification
{
    /**
     * Skips on first save (no original) so a newly created record is
     * never treated as having changed its address.
     */
    protected function resetVerificationIfEmailChanged(): void
    {
        $current  = $this->attributes['email'] ?? null;
        $original = $this->original['email']   ?? null;

        if ($original !== null && $current !== $original) {
            $this->email_verified_at    = null;
            $this->email_verify_token   = null;
            $this->email_verify_expires = null;
        }
    }
}

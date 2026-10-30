<?php
// src/Traits/HasMarketingConsent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Service\ConsentRegion;

/**
 * Marketing-consent participation for a record.
 *
 * A record that can be subscribed or unsubscribed needs two
 * things: a durable public_token that addresses the opt-in and
 * unsubscribe pages, and a marketing_optin default applied on
 * insert. Both clients (residential individuals) and contacts
 * (people under a commercial client) carry these, so the logic
 * lives here instead of being duplicated.
 *
 * generatePublicToken() comes from AbstractModel.
 */
trait HasMarketingConsent
{
    protected function ensurePublicToken(): void
    {
        if (empty($this->public_token)) {
            $this->public_token = $this->generatePublicToken();
        }
    }

    /**
     * Apply the marketing consent mode's default on new records:
     * subscribed in US mode, unsubscribed in either GDPR mode.
     * Respects an explicit value and only fills when genuinely
     * absent. Insert only.
     */
    protected function ensureMarketingOptinDefault(): void
    {
        if ($this->id) {
            return;
        }

        if (isset($this->marketing_optin)
            && $this->marketing_optin !== null
            && $this->marketing_optin !== ''
        ) {
            return;
        }

        $this->marketing_optin = ConsentRegion::marketingOptinDefault();
    }
}

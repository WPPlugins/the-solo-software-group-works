<?php
// src/Providers/CrmRecipient.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Providers;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\Recipient;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Data\SmsConsentTier;

/**
 * A client's reachable channels and consent, for Books to show
 * beside a balance or a statement, never to send by: a Books
 * notifier is internal only (review gate rule 12). The address,
 * the number and the consent come through the client's own
 * cascade accessors, the cascade RecipientResolver and every
 * notifier use, so a commercial client answers with its primary
 * contact wherever that contact supplies the channel. Reached
 * through Apps::provider(Recipient::class).
 */
final class CrmRecipient implements Recipient
{
    public function resolve(int $partyId): ?array
    {
        $client = AbstractClient::resolveById($partyId);

        // A draft is no client yet, as CrmParty::find() answers it: no
        // address or consent state of one is handed over by id
        // (security pass 5, R7 C9).
        if (!$client || $client->isDeleted() || $client->isDraft()) {
            return null;
        }

        $tier = $client->recipientSmsConsentTier();

        return [
            'name'    => trim((string) ($client->title ?? '')),
            'email'   => $client->recipientEmail(),
            'phone'   => $client->recipientPhone(),
            'consent' => [
                'sms'            => $tier !== SmsConsentTier::NONE,
                'sms_marketing'  => $tier === SmsConsentTier::WRITTEN,
                'marketing'      => $client->recipientMarketingOptin(),
                'email_verified' => $client->recipientEmailVerified(),
            ],
        ];
    }
}

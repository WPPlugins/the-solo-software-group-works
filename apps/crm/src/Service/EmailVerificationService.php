<?php
// src/Service/EmailVerificationService.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Data\MergeTags;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Notifications\SentNotifierLog;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Crm\Repository\CommercialClientRepository;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Service\NotificationService;

/**
 * Email verification service.
 *
 * Generates secure tokens, stores them with expiry on the record,
 * builds the public verification URL, and dispatches the verification
 * email through NotificationService.
 *
 * Works for both client-level and contact-level verification.
 * Token lookup at verification time searches both tables via repos.
 *
 * Verification emails deliver to the record's own address (direct
 * recipient), never routed through the primary contact -- the link
 * proves that specific address is live. Name tags are likewise
 * overridden to the record's own identity so the greeting matches
 * the inbox the mail lands in.
 *
 * Token lifecycle:
 *   1. generateAndSend() creates token + expiry, saves on record
 *   2. Email sent with {verify_link} containing the token
 *   3. Public page receives token, calls verify()
 *   4. verify() checks expiry, stamps verified_at, clears token
 *
 * generateLink() mints (or reuses a pending) token without sending,
 * for callers that embed the link in another email such as the
 * welcome notifier.
 *
 * The link is not the only proof. An email the client writes in from
 * the address, which passed its server's sender check, proves it as
 * well (MAIL.md, Part 20): proveWrittenIn() stamps such an address,
 * read by Tasks\ProveWrittenAddresses. A hard bounce takes the stamp
 * away again (CrmListeners::onMailBounced()).
 */
final class EmailVerificationService
{
    /**
     * Set by verify() when the token resolved to an already-verified
     * record (e.g. confirmed earlier via SMS opt-in). Read by the
     * controller to show an "already confirmed" page rather than a
     * fresh-verification one. Per-request state.
     */
    private static bool $alreadyVerified = false;

    public static function wasAlreadyVerified(): bool
    {
        return self::$alreadyVerified;
    }
    /**
     * Generate a token, save it on the record, and send the verification email.
     *
     * @param AbstractClient|Contact $record  Client or Contact to verify
     * @param AbstractClient         $client  The parent client (for merge tag context)
     * @return bool Whether the email was sent
     */
    public static function generateAndSend(object $record, AbstractClient $client): bool
    {
        $verifyUrl = self::mintToken($record);

        if (!$verifyUrl) {
            return false;
        }

        $target = $record instanceof AbstractClient
            ? $record->asDirectRecipient()
            : $record;

        $results = NotificationService::dispatch(
            slug:          'verify-email',
            recipient:     $target,
            objects:       ['client' => $client],
            extraCtx:      array_merge(
                ['verify_link' => $verifyUrl],
                MergeTags::directRecipientContext($target)
            ),
            forceChannels: ['email']
        );

        $sent = (bool) ($results['email'] ?? false);

        if ($sent) {
            SentNotifierLog::record(SentNotifierLog::EMAIL_VERIFY);
        }

        return $sent;
    }

    /**
     * Mint (or reuse a pending) token and return the verification
     * URL without sending any email. Used when the link rides
     * inside another email, e.g. the welcome notifier. Reusing a
     * pending token keeps any previously emailed link alive.
     *
     * @return string|null The verification URL or null on failure
     */
    public static function generateLink(object $record): ?string
    {
        if (empty($record->email)) {
            return null;
        }

        if (self::hasPendingToken($record)) {
            return self::buildVerifyUrl((string) $record->email_verify_token);
        }

        return self::mintToken($record);
    }

    /**
     * Verify a token. Returns the record if valid, null if expired or not found.
     *
     * Searches residential clients, commercial clients, then contacts.
     * On success, stamps email_verified_at and clears the token.
     *
     * @return AbstractClient|Contact|null
     */
    public static function verify(string $token): object|null
    {
        self::$alreadyVerified = false;

        $record = self::findByToken($token);

        if (!$record) {
            return null;
        }

        // Already verified -- sometimes cobfirmed prior via SMS opt-in,
        // which now leaves the token intact. Acknowledge it rather than
        // treating a still-valid link as expired. Clear any lingering
        // token so the link is not reusable.
        if (!empty($record->email_verified_at)) {
            self::$alreadyVerified = true;

            if (!empty($record->email_verify_token)) {
                $record->email_verify_token   = null;
                $record->email_verify_expires = null;
                $record->save();
            }

            return $record;
        }

        // Check expiry
        if (self::isExpired($record->email_verify_expires)) {
            return null;
        }

        // Stamp verified and clear token
        $record->email_verified_at    = current_time('mysql');
        $record->email_verify_token   = null;
        $record->email_verify_expires = null;
        $record->save();

        return $record;
    }

    /**
     * Stamp verified every client and contact address one of the
     * newest $recent arriving emails came from with its sender check
     * passed, and clear its link's token, as verify() does. Answers
     * how many records were stamped.
     */
    public static function proveWrittenIn(int $recent): int
    {
        $records = array_merge(
            array_map([AbstractClient::class, 'resolveById'], (new ResidentialClientRepository())->unverifiedWritingIn($recent)),
            array_map([Contact::class, 'find'], (new ContactRepository())->unverifiedWritingIn($recent))
        );
        $stamped = 0;

        foreach (array_filter($records) as $record) {
            $record->email_verified_at    = current_time('mysql');
            $record->email_verify_token   = null;
            $record->email_verify_expires = null;

            if ($record->save()) {
                $stamped++;
            }
        }

        return $stamped;
    }

    /**
     * Check if a record already has a pending (non-expired) token.
     */
    public static function hasPendingToken(object $record): bool
    {
        if (empty($record->email_verify_token)) {
            return false;
        }

        return !self::isExpired($record->email_verify_expires);
    }

    /**
     * Build the public verification URL for a token.
     */
    public static function buildVerifyUrl(string $token): string
    {
        return add_query_arg('tssg_verify', $token, home_url('/'));
    }

    // ── Token generation ─────────────────────────────────────────────

    /**
     * Generate and persist a fresh token, resetting any prior
     * verification. Returns the URL or null when the save fails.
     */
    private static function mintToken(object $record): ?string
    {
        $token  = self::generateToken();
        $expiry = self::expiryTimestamp();

        $record->email_verify_token   = $token;
        $record->email_verify_expires = $expiry;
        $record->email_verified_at    = null;

        if (!$record->save()) {
            return null;
        }

        return self::buildVerifyUrl($token);
    }

    private static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private static function expiryTimestamp(): string
    {
        $hours = Settings::int(SettingKeys::VERIFY_TOKEN_EXPIRY_HOURS, 48);

        return gmdate('Y-m-d H:i:s', time() + ($hours * 3600));
    }

    private static function isExpired(?string $expires): bool
    {
        if (!$expires) {
            return true;
        }

        return strtotime($expires) < time();
    }

    // ── Token lookup via repos ───────────────────────────────────────

    /**
     * Search all sources for a verification token.
     * Tries residential clients, commercial clients, then contacts.
     * Each repo returns the correctly typed model.
     */
    private static function findByToken(string $token): object|null
    {
        // Residential clients
        $record = (new ResidentialClientRepository())
            ->findByVerificationToken($token);

        if ($record) {
            return $record;
        }

        // Commercial clients
        $record = (new CommercialClientRepository())
            ->findByVerificationToken($token);

        if ($record) {
            return $record;
        }

        // Contacts
        $record = (new ContactRepository())
            ->findByVerifyToken($token);

        return $record;
    }
}

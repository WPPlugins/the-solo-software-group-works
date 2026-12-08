<?php
// src/Service/NotificationService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Data\SampleContextProvider;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Data\StockMessages;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Repository\EmailMessageRepository;
use TSSG\Works\Repository\MmsMessageRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Log;

/**
 * Notification service -- single entry point for sending
 * messages.
 *
 * Five public dispatch surfaces, all built on the same
 * sendRendered() primitive:
 *
 *   dispatch()      Slug-driven send for triggered notifications.
 *                   Resolves active channels from trigger_active,
 *                   renders the template, sends per channel.
 *                   dispatchEach() is the same send with each
 *                   channel's answer in full, for the queue worker.
 *
 *   sendAdHoc()     Manual send by message id (sidebar dropdown).
 *                   Channel derived from the message type. Refuses
 *                   when any merge tag is unresolved so an admin
 *                   never sends garbage to a real client.
 *
 *   test()          Test send to the logged-in admin. Uses
 *                   SampleContextProvider so every tag in the
 *                   template has a stub value.
 *
 *   replay()        Re-send an existing log row verbatim using
 *                   its stored rendered subject and body.
 *
 *   sendRendered()  Channel-level primitive. Already-rendered
 *                   content, explicit to address, optional
 *                   recipient model for footer / opt-in. Ships
 *                   to EmailService / MmsService and writes the
 *                   MessageLog row. Used internally by the four
 *                   surfaces above and externally by
 *                   CampaignSendService for per-recipient
 *                   campaign dispatch.
 *
 * Channel resolution (dispatch only):
 *   Each notifier variant (email, mms) is independently active
 *   or inactive via its trigger_active column. A channel only
 *   fires if:
 *     1. The variant exists with trigger_active = 1
 *     2. The channel has valid credentials
 *     3. The recipient is eligible (email present, or phone
 *        present plus sms_optin)
 *
 *   forceChannels overrides trigger_active. Empty array means
 *   caller wants nothing sent.
 *
 * Failure signal:
 *   When dispatch() finds active channels and every send fails,
 *   tssg_notifier_failed is emitted so admins can be alerted to
 *   dead sends without watching the log. Its payload is the one
 *   ProcessMessageQueue fires too: the details array, with the
 *   queue row under 'row' (null here, a direct send has none).
 */
final class NotificationService
{
    // ----------------------------------------------------------
    // Public dispatch surfaces
    // ----------------------------------------------------------

    /**
     * Channel-aware dispatch by slug.
     *
     * @return array{email?: bool, mms?: bool}
     */
    public static function dispatch(
        string $slug,
        object $recipient,
        array  $objects = [],
        array  $extraCtx = [],
        ?array $forceChannels = null
    ): array {
        return array_map(
            static fn (array $result): bool => $result['success'],
            self::dispatchEach($slug, $recipient, $objects, $extraCtx, $forceChannels)
        );
    }

    /**
     * dispatch(), with each channel's own answer: whether it sent,
     * and whether a failure is final, which says trying that channel
     * again cannot help (MAIL.md, Part 8). The queue worker asks
     * here, since it is the one caller that tries a send again.
     *
     * @return array<string, array{success: bool, final: bool, error: ?string}> by channel
     */
    public static function dispatchEach(
        string $slug,
        object $recipient,
        array  $objects = [],
        array  $extraCtx = [],
        ?array $forceChannels = null
    ): array {
        if (is_array($forceChannels)) {
            $channels = array_values(array_intersect(
                ['email', 'mms'],
                $forceChannels
            ));
        } else {
            $channels = self::getChannelsForSlug($slug);
        }

        if (empty($channels)) {
            Log::debug(
                '[NotificationService] No active channels for slug: '
                . $slug
            );
            return [];
        }

        $results  = [];
        $attempts = 0;

        foreach ($channels as $type) {
            if ($type === 'email' && !self::resolveEmail($recipient)) {
                continue;
            }
            if ($type === 'mms' && !self::resolvePhone($recipient)) {
                continue;
            }
            // Channel gate: a build without the text module, or a
            // license below its tier, sends email only. Silent
            // skip like the eligibility checks above; explicit
            // sends hit the sendRendered backstop with a clear
            // error.
            if ($type === 'mms' && !Access::carries(Access::FEATURE_SMS)) {
                continue;
            }
            if ($type === 'mms' && !Access::allows(Access::FEATURE_SMS)) {
                continue;
            }
            // Capability gate: trigger_active says the admin wants
            // this by text, MmsService::isConfigured says the site
            // can send one. Skipping here rather than at the send
            // keeps an unconfigured site from rendering a body and
            // logging a failure beside every email it sends.
            if ($type === 'mms' && !self::smsAvailable()) {
                continue;
            }
            // MMS opt-in pre-flight runs inside MmsService::send
            // via the $client param so the canonical refusal
            // message lands as a failed MessageLog row instead
            // of a silent skip.

            $template = self::resolveTemplate($slug, $type);
            if (!$template) {
                Log::debug(
                    '[NotificationService] No template for '
                    . $slug . '/' . $type
                );
                $results[$type] = ['success' => false, 'final' => false, 'error' => 'No template.'];
                $attempts++;
                continue;
            }

            $context  = MergeTags::scopeLinksToRecipient(
                array_merge(
                    MergeTags::buildContext($objects, $type),
                    $extraCtx
                ),
                $recipient,
                $objects
            );
            $rendered = self::renderTemplate(
                $template, $type, $context
            );

            $to = $type === 'email'
                ? self::resolveEmail($recipient)
                : self::resolvePhone($recipient);

            $result = self::sendRendered(
                type:          $type,
                to:            (string) $to,
                subject:       (string) ($rendered['subject'] ?? ''),
                body:          (string) ($rendered['body']    ?? ''),
                files:         (array)  ($rendered['files']   ?? []),
                includeFooter: (bool)   ($rendered['include_footer'] ?? true),
                recipient:     $recipient,
                logFields:     [
                    'message_id'   => $template['message_id'] ?? null,
                    'message_slug' => $slug,
                ],
                smsTier:       self::tierForTemplate($template, $slug),
                mediaUrl:      $type === 'mms'
                    ? MergeTags::mmsMediaUrl($objects)
                    : null
            );

            $results[$type] = $result;
            $attempts++;
        }

        // Channels skipped at eligibility don't count as attempts;
        // failure fires only when every channel that actually tried
        // came back false.
        $sent = array_map(static fn (array $result): bool => $result['success'], $results);

        if ($attempts > 0 && !in_array(true, $sent, true)) {
            do_action('tssg_notifier_failed', [
                'row'       => null,
                'slug'      => $slug,
                'recipient' => $recipient,
                'results'   => $sent,
                'objects'   => $objects,
                'extra'     => $extraCtx,
            ]);
        }

        return $results;
    }

    /**
     * Manual ad-hoc send by message id.
     *
     * Loads the specific message variant by primary key, renders
     * against the supplied objects, runs a strict unresolved-tag
     * pre-check, and sends. Used by the edit-page sidebar Send
     * Notifier dropdown. Channel is whatever the message's own
     * type column says.
     *
     * @return array{
     *     success: bool,
     *     error: ?string,
     *     unresolved: string[]
     * }
     */
    public static function sendAdHoc(
        int    $messageId,
        object $recipient,
        array  $objects = [],
        array  $extraCtx = []
    ): array {
        $model = self::loadMessageById($messageId);
        if (!$model) {
            return self::failure(
                'Notifier template not found.',
                ['unresolved' => []]
            );
        }

        $type = (string) ($model->type ?? '');
        if ($type !== 'email' && $type !== 'mms') {
            return self::failure(
                'Notifier has an unknown type.',
                ['unresolved' => []]
            );
        }

        if ($type === 'email' && !self::resolveEmail($recipient)) {
            return self::failure(
                'Recipient has no email address.',
                ['unresolved' => []]
            );
        }
        if ($type === 'mms' && !self::resolvePhone($recipient)) {
            return self::failure(
                'Recipient has no phone number.',
                ['unresolved' => []]
            );
        }
        // MMS opt-in pre-flight runs inside MmsService::send via
        // the $client param so the canonical refusal message
        // applies before any Twilio call.

        $template = self::descriptorFromModel($model);

        $context  = array_merge(
            MergeTags::buildContext($objects, $type),
            $extraCtx
        );

        $rendered = self::renderTemplate(
            $template, $type, $context
        );

        $scanText = $type === 'email'
            ? (($rendered['subject'] ?? '') . ($rendered['body'] ?? ''))
            : ($rendered['body'] ?? '');

        $unresolved = self::scanUnresolvedTags($scanText);
        if (!empty($unresolved)) {
            $tagList = implode(', ', array_map(
                static fn ($t) => '{' . $t . '}',
                $unresolved
            ));
            return [
                'success'    => false,
                'error'      => 'Cannot send. These tags have no value in this context: '
                              . $tagList,
                'unresolved' => $unresolved,
            ];
        }

        $to = $type === 'email'
            ? self::resolveEmail($recipient)
            : self::resolvePhone($recipient);

        $result = self::sendRendered(
            type:          $type,
            to:            (string) $to,
            subject:       (string) ($rendered['subject'] ?? ''),
            body:          (string) ($rendered['body']    ?? ''),
            files:         (array)  ($rendered['files']   ?? []),
            includeFooter: (bool)   ($rendered['include_footer'] ?? true),
            recipient:     $recipient,
            logFields:     [
                'message_id' => $model->id,
            ],
            smsTier:       self::tierForTemplate(
                $template,
                (string) ($model->slug ?? '')
            ),
            mediaUrl:      $type === 'mms'
                ? MergeTags::mmsMediaUrl($objects)
                : null
        );

        return [
            'success'    => (bool) $result['success'],
            'error'      => $result['error'] ?? null,
            'unresolved' => [],
        ];
    }

    /**
     * Test send to the logged-in admin.
     *
     * Uses SampleContextProvider so every merge tag the template
     * references has a stub value. Subject (email) or body (mms)
     * is prefixed [TEST] so the admin can spot test rows in their
     * inbox and in the sent log. Recipient model is passed null
     * to skip MMS opt-in pre-flight and unsubscribe-link footer
     * rendering -- log fields come from logFields overrides so
     * the row still reflects the admin recipient.
     *
     * recipient is the display label for the success message:
     * the admin email for email tests, the literal string
     * 'your profile phone' for mms tests (phone numbers read
     * awkwardly in a toast).
     *
     * @return array{
     *     success: bool,
     *     error: ?string,
     *     recipient: ?string
     * }
     */
    public static function test(int $messageId): array
    {
        $model = self::loadMessageById($messageId);
        if (!$model) {
            return self::failure('Template not found.');
        }

        $type     = (string) ($model->type ?? 'email');
        $template = self::descriptorFromModel($model);
        $rendered = self::renderTemplate(
            $template, $type, SampleContextProvider::sampleContext($type)
        );

        return self::testRendered(
            $type,
            (string) ($rendered['subject'] ?? ''),
            (string) ($rendered['body'] ?? ''),
            (array) ($rendered['files'] ?? []),
            (bool) ($rendered['include_footer'] ?? true),
            ['message_id' => $model->id]
        );
    }

    /**
     * Send already-rendered content to the operator as a test.
     *
     * Owns everything that makes a send a test rather than a
     * delivery: which of the operator's own channels it goes to,
     * the [TEST] marking, and logging it against the WP user
     * instead of a client. Callers bring the rendered subject and
     * body and nothing else, so a campaign preview and a notifier
     * preview cannot drift apart in where they land or how they
     * are labelled.
     *
     * @param array<string, mixed> $logFields caller-specific log columns
     * @return array{success: bool, error: ?string, recipient: ?string}
     */
    public static function testRendered(
        string $type,
        string $subject,
        string $body,
        array  $files = [],
        bool   $includeFooter = true,
        array  $logFields = []
    ): array {
        $user = wp_get_current_user();

        if ($type === 'email') {
            $to = UserSettings::email() ?: $user->user_email;
            if (!$to) {
                return self::failure(
                    'No email on your profile or User settings.'
                );
            }
            $recipientLabel = $to;
            $subject        = '[TEST] ' . ($subject !== '' ? $subject : '[No Subject]');
        } else {
            $to = UserSettings::phone();
            if (!$to) {
                return self::failure(
                    'No phone number set. Add one on the My Profile tab in Settings.'
                );
            }
            $recipientLabel = 'your profile phone';
            $subject        = '';
            $body           = '[TEST] ' . $body;
        }

        $result = self::sendRendered(
            type:          $type,
            to:            (string) $to,
            subject:       $subject,
            body:          $body,
            files:         $files,
            includeFooter: $includeFooter,
            recipient:     null,
            logFields:     array_merge([
                'recipient_email' => UserSettings::email() ?: $user->user_email,
                'recipient_phone' => UserSettings::phone() ?: null,
                'recipient_model' => 'WP_User',
                'recipient_id'    => $user->ID,
                'sender_user_id'  => $user->ID,
            ], $logFields)
        );

        return [
            'success'   => (bool) $result['success'],
            'error'     => $result['error'] ?? null,
            'recipient' => $recipientLabel,
        ];
    }

    /**
     * Re-send an existing log row verbatim.
     *
     * Reads the original log's rendered subject and body and
     * resends without re-rendering. Footer is suppressed because
     * the original render already included it. MMS opt-in pre-
     * flight runs against the CURRENT recipient state so a phone
     * that STOPped since the original send refuses cleanly.
     *
     * That promise only holds while the recipient still resolves.
     * A hard-deleted client (soft delete plus the retention
     * window) leaves a log row carrying a bare phone number and
     * nothing to check consent against, so a text resend refuses
     * rather than sending ungated. Email is unaffected: consent is
     * not what governs a transactional resend there.
     *
     * The tier is read from the notifier as it stands now, not as
     * it stood at the original send, because the resend is
     * happening now. A slug whose message row has since gone
     * answers written, on the same failing-closed principle as
     * the missing-recipient refusal above.
     *
     * @return array{success: bool, error: ?string}
     */
    public static function replay(int $messageLogId): array
    {
        $log = MessageLog::find($messageLogId);
        if (!$log) {
            return self::failure('Log entry not found.');
        }

        $type = (string) ($log->type ?? '');
        if ($type !== 'email' && $type !== 'mms') {
            return self::failure('Log entry has an unknown type.');
        }

        $to = $type === 'email'
            ? (string) ($log->recipient_email ?? '')
            : (string) ($log->recipient_phone ?? '');

        if ($type === 'email' && (!$to || !is_email($to))) {
            return self::failure('Invalid email on original log.');
        }
        if ($type === 'mms' && $to === '') {
            return self::failure('No phone number on original log.');
        }

        $resolved = self::resolveRecipientFromLog($log);

        if ($type === 'mms' && $resolved === null) {
            return self::failure(
                'Cannot resend this text: the recipient record is gone, '
                . 'so their current opt-in cannot be checked.'
            );
        }

        $result = self::sendRendered(
            type:          $type,
            to:            $to,
            subject:       (string) ($log->subject_rendered ?? ''),
            body:          (string) ($log->body_rendered    ?? ''),
            files:         [],
            includeFooter: false,
            recipient:     $resolved,
            logFields:     [
                'message_id'      => $log->message_id,
                'recipient_email' => $log->recipient_email,
                'recipient_phone' => $log->recipient_phone,
                'recipient_model' => $log->recipient_model,
                'recipient_id'    => $log->recipient_id,
            ],
            smsTier:       self::tierForSlug(
                (string) ($log->message_slug ?? ''),
                $type
            )
        );

        return [
            'success' => (bool) $result['success'],
            'error'   => $result['error'] ?? null,
        ];
    }

    /**
     * Channel-level send primitive.
     *
     * Already-rendered content, explicit to address, optional
     * recipient model for footer / opt-in. Used internally by
     * dispatch / sendAdHoc / test / replay, and externally by
     * CampaignSendService for per-recipient campaign dispatch.
     *
     * Accepted logFields keys (all optional):
     *   message_id       int     Notifier variant id.
     *   source_type      string  MessageLog::SOURCE_* constant.
     *                            Omit to use the column default
     *                            (notifier).
     *   source_id        int     Originating record id. Campaign
     *                            id for campaign sends.
     *   recipient_email  string  Override for the log row.
     *   recipient_phone  string  Override for the log row.
     *   recipient_model  string  Override (e.g. 'WP_User' for
     *                            tests).
     *   recipient_id     int     Override.
     *   sender_user_id   int     Override. Cron-fired sends use
     *                            this to fall back to a stored
     *                            owner id.
     *
     * Defaults when a key is absent:
     *   recipient_email   resolved from $recipient or $to.
     *   recipient_phone   resolved from $recipient or $to.
     *   recipient_model   get_class($recipient) when non-null.
     *   recipient_id      $recipient->id when non-null.
     *   sender_user_id    get_current_user_id() or null.
     *
     * $smsTier is the consent a text needs. Callers that resolved
     * a notifier pass what it classified as; a caller that did
     * not leaves it null and gets written, which refuses against
     * an express recipient rather than sending something
     * promotional on service consent.
     *
     * $mediaUrl is an image for a text to carry when the notifier
     * has no image attachment of its own (MergeTags::mmsMediaUrl).
     * Ignored for email, which renders its images inline.
     *
     * @return array{success: bool, error: ?string, final: bool} final
     *         says the send was refused for good, so trying it again
     *         cannot help. Only an email is ever answered so.
     */
    public static function sendRendered(
        string  $type,
        string  $to,
        string  $subject,
        string  $body,
        array   $files = [],
        bool    $includeFooter = true,
        ?object $recipient = null,
        array   $logFields = [],
        ?string $smsTier = null,
        ?string $mediaUrl = null
    ): array {
        if ($type !== 'email' && $type !== 'mms') {
            return self::failure('Invalid channel type.', ['final' => false]);
        }
        if ($to === '') {
            return self::failure('Missing recipient address.', ['final' => false]);
        }
        if ($type === 'mms' && !Access::carries(Access::FEATURE_SMS)) {
            return self::failure('Text messaging is not part of this edition.', ['final' => false]);
        }
        if ($type === 'mms' && !Access::allows(Access::FEATURE_SMS)) {
            return self::failure('Text messaging requires a Premium license.', ['final' => false]);
        }
        if ($type === 'mms' && !self::smsAvailable()) {
            return self::failure('Text messaging is not set up on this site.', ['final' => false]);
        }

        // Slug on the notifier path, source type on the queue's
        // literal rows. Both arrive in the log fields already, so
        // the classification happens here once rather than at
        // every caller.
        $marketing = MarketingScope::isMarketing(
            isset($logFields['message_slug'])
                ? (string) $logFields['message_slug']
                : null,
            isset($logFields['source_type'])
                ? (string) $logFields['source_type']
                : null
        );

        $result = $type === 'email'
            ? EmailService::send(
                to:            $to,
                subject:       $subject,
                body:          $body,
                files:         $files,
                includeFooter: $includeFooter,
                recipient:     $recipient,
                marketing:     $marketing
            )
            : MmsService::send(
                to:           $to,
                body:         $body,
                client:       $recipient,
                files:        $files,
                requiredTier: $smsTier ?? SmsConsentTier::WRITTEN,
                mediaUrl:     $mediaUrl
            );

        self::writeLog(
            $type,
            $to,
            $subject,
            $body,
            $recipient,
            $result,
            $logFields
        );

        return [
            'success' => !empty($result['success']),
            'error'   => $result['error'] ?? null,
            'final'   => !empty($result['final']),
        ];
    }

    // ----------------------------------------------------------
    // Public introspection
    // ----------------------------------------------------------

    /**
     * @return string[]
     */
    public static function channelsForSlug(string $slug): array
    {
        return self::getChannelsForSlug($slug);
    }
    
    /**
     * Faithfully render what a queued notifier row would send,
     * resolving the same recipient and merge objects the worker
     * resolves at dispatch. Returns [channel => ['subject' =>
     * ?string, 'body' => string]] for each active channel.
     * Empty when the row is literal (its body is already stored)
     * or the slug has no active template to render.
     */
    public static function previewQueued(MessageQueue $row): array
    {
        $slug = (string) ($row->message_slug ?? '');
        if ($slug === '') {
            return [];
        }

        $recipient = QueueMessageContext::resolveRecipient($row);
        $objects   = QueueMessageContext::buildObjects($row, $recipient);

        $preview = [];
        foreach (self::channelsForSlug($slug) as $type) {
            $template = self::resolveTemplate($slug, $type);
            if (!$template) {
                continue;
            }
            // Rebuilt per channel: the note and call-to-action tags
            // render as markup for email and as plain text for MMS.
            $context = array_merge(
                MergeTags::buildContext($objects, $type),
                $row->context()
            );
            if ($recipient) {
                $context = MergeTags::scopeLinksToRecipient($context, $recipient, $objects);
            }
            $rendered = self::renderTemplate($template, $type, $context);
            $preview[$type] = [
                'subject' => $rendered['subject'] ?? null,
                'body'    => (string) ($rendered['body'] ?? ''),
            ];
        }

        return $preview;
    }

    public static function channelEnabled(string $type): bool
    {
        if ($type === 'email') {
            return true;
        }
        if ($type === 'mms') {
            return self::twilioEnabled();
        }
        return false;
    }

    public static function twilioEnabled(): bool
    {
        $sid   = Settings::string(SettingKeys::TWILIO_ACCOUNT_SID, '');
        $token = Settings::string(SettingKeys::TWILIO_AUTH_TOKEN, '');
        $from  = Settings::string(SettingKeys::TWILIO_FROM_PHONE, '');

        return $sid !== '' && $token !== '' && $from !== '';
    }

    // ----------------------------------------------------------
    // Public rendering
    // ----------------------------------------------------------

    /**
     * Resolve merge tags inside a template descriptor.
     *
     * Returns an array with keys: subject, body, include_footer,
     * files, source. subject is null for mms.
     */
    public static function renderTemplate(
        array  $template,
        string $type,
        array  $context
    ): array {
        $rendered = [];

        if ($type === 'email') {
            $rendered['subject'] = MergeTags::resolve(
                $template['subject'] ?? '', $context
            );
            $rendered['body'] = MergeTags::resolveHtml(
                $template['body_html'] ?? '', $context
            );
            $rendered['include_footer'] =
                $template['include_footer'] ?? true;
        } else {
            $rendered['subject']        = null;
            $rendered['body']           = MergeTags::resolve(
                $template['body_text'] ?? '', $context
            );
            $rendered['include_footer'] = false;
        }

        $rendered['files']  = $template['files']  ?? [];
        $rendered['source'] = $template['source'] ?? 'stock';

        return $rendered;
    }

    // ----------------------------------------------------------
    // Channel resolution
    // ----------------------------------------------------------

    /**
     * @return string[] e.g. ['email'], ['mms'], or both.
     */
    private static function getChannelsForSlug(string $slug): array
    {
        $emailRepo = new EmailMessageRepository();
        $mmsRepo   = new MmsMessageRepository();

        $emailModel = $emailRepo->findBySlug($slug, 'email');
        $mmsModel   = $mmsRepo->findBySlug($slug, 'mms');

        $channels = [];

        if (
            $emailModel
            && $emailModel->triggerActive()
            && self::channelEnabled('email')
        ) {
            $channels[] = 'email';
        }

        if (
            $mmsModel
            && $mmsModel->triggerActive()
            && self::channelEnabled('mms')
        ) {
            $channels[] = 'mms';
        }

        return $channels;
    }

    // ----------------------------------------------------------
    // Template resolution
    // ----------------------------------------------------------

    /**
     * Resolve a template descriptor for a slug + channel.
     * User variants take precedence over stock content.
     */
    private static function resolveTemplate(
        string $slug,
        string $type
    ): ?array {
        $repo = $type === 'email'
            ? new EmailMessageRepository()
            : new MmsMessageRepository();

        $model = $repo->findActiveBySlug($slug, $type);
        if ($model) {
            return self::descriptorFromModel($model);
        }

        $stock = StockMessages::find($slug, $type);
        if ($stock) {
            return [
                'source'         => 'stock',
                'slug'           => $slug,
                'message_id'     => null,
                'subject'        => $stock['subject']   ?? null,
                'body_html'      => $stock['body_html'] ?? null,
                'body_text'      => $stock['body_text'] ?? null,
                'include_footer' => true,
                'is_system'      => true,
                'is_promotional' => false,
                'files'          => [],
            ];
        }

        return null;
    }

    /**
     * The tier a slug needs, resolving the notifier first. For
     * paths that hold a slug but no descriptor, chiefly a resend
     * off a log row.
     */
    private static function tierForSlug(string $slug, string $type): string
    {
        if ($type !== 'mms' || $slug === '') {
            return SmsConsentTier::WRITTEN;
        }

        return self::tierForTemplate(self::resolveTemplate($slug, 'mms'), $slug);
    }

    /**
     * The SMS consent tier a resolved template needs.
     *
     * Read from the descriptor rather than looked up again,
     * because the template is already in hand at every send site
     * and a second query per text would buy nothing. A template
     * that could not be resolved answers written, which refuses
     * rather than sends.
     *
     * @param array<string, mixed>|null $template
     */
    private static function tierForTemplate(?array $template, string $slug): string
    {
        if ($template === null) {
            return SmsConsentTier::WRITTEN;
        }

        return MarketingScope::smsTierRequired(
            slug:             $slug,
            isSystemNotifier: (bool) ($template['is_system'] ?? false),
            isPromotional:    (bool) ($template['is_promotional'] ?? false)
        );
    }

    /**
     * Build a descriptor from a message model. Shared by the
     * slug-based and id-based template paths.
     */
    private static function descriptorFromModel(object $model): array
    {
        return [
            'source'         => 'user',
            'slug'           => (string) ($model->slug ?? ''),
            'message_id'     => $model->id,
            'subject'        => $model->subject   ?? null,
            'body_html'      => $model->body_html ?? null,
            'body_text'      => $model->body_text ?? null,
            'include_footer' => (bool) ($model->include_footer ?? true),
            'is_system'      => (bool) ($model->is_system ?? false),
            'is_promotional' => (bool) ($model->is_promotional ?? false),
            'files'          => method_exists($model, 'files')
                ? $model->files()
                : [],
        ];
    }

    /**
     * Load a notifier variant by primary key regardless of slug.
     * Tries email first, then mms.
     */
    private static function loadMessageById(int $id): ?object
    {
        $email = (new EmailMessageRepository())->find($id);
        if ($email) {
            return $email;
        }
        return (new MmsMessageRepository())->find($id);
    }

    // ----------------------------------------------------------
    // Logging
    // ----------------------------------------------------------

    private static function writeLog(
        string  $type,
        string  $to,
        string  $subject,
        string  $body,
        ?object $recipient,
        array   $result,
        array   $logFields
    ): void {
        $log = new MessageLog();

        $log->type = $type;

        // Explicit override wins for the source-tagging columns.
        // Absent key means "leave at column default" which is null
        // for message_id / source_id and 'notifier' for source_type.
        if (array_key_exists('message_id', $logFields)) {
            $log->message_id = $logFields['message_id'];
        }
        if (array_key_exists('source_type', $logFields)) {
            $log->source_type = $logFields['source_type'];
        }
        if (array_key_exists('source_id', $logFields)) {
            $log->source_id = $logFields['source_id'];
        }

        $log->recipient_email = array_key_exists('recipient_email', $logFields)
            ? $logFields['recipient_email']
            : ($recipient
                ? self::resolveEmail($recipient)
                : ($type === 'email' ? $to : null));

        $log->recipient_phone = array_key_exists('recipient_phone', $logFields)
            ? $logFields['recipient_phone']
            : ($recipient
                ? self::resolvePhone($recipient)
                : ($type === 'mms' ? $to : null));

        $log->recipient_model = array_key_exists('recipient_model', $logFields)
            ? $logFields['recipient_model']
            : ($recipient ? get_class($recipient) : null);

        $log->recipient_id = array_key_exists('recipient_id', $logFields)
            ? $logFields['recipient_id']
            : ($recipient instanceof \WP_User ? ($recipient->ID ?? 0) : ($recipient->id ?? 0));

        $log->sender_user_id = array_key_exists('sender_user_id', $logFields)
            ? $logFields['sender_user_id']
            : (get_current_user_id() ?: null);

        $log->subject_rendered = $type === 'email' ? $subject : null;
        $log->body_rendered    = $body;

        // bounced is a server refusing the address itself. Anything
        // else that did not send is failed (MAIL.md, Part 8, Bounces).
        $success = !empty($result['success']);
        $log->status        = match (true) {
            $success                   => 'sent',
            !empty($result['bounced']) => 'bounced',
            default                    => 'failed',
        };
        $log->error_message = $result['error'] ?? null;
        $log->sent_at       = $success ? current_time('mysql') : null;

        // The mailbox an email left through and the Message-ID it
        // left under. Both stay null for a text, and for an email
        // the site's own mailer carried.
        $log->mailbox_id    = $result['mailbox_id'] ?? null;
        $log->internet_id   = $result['internet_id'] ?? null;

        $log->save();
    }

    /**
     * Whether a notifier's tags fully resolve for the given
     * objects. Sidebar dropdowns use this to hide templates
     * that would refuse at send time, like flow-only tags
     * (verify_link, payment_link) with no value in a manual
     * context.
     */
    public static function resolvesForObjects(
        object $message,
        array  $objects
    ): bool {
        $type     = (string) ($message->type ?? 'email');
        $template = self::descriptorFromModel($message);
        $context  = MergeTags::buildContext($objects, $type);
        $rendered = self::renderTemplate($template, $type, $context);

        $scanText = $type === 'email'
            ? (($rendered['subject'] ?? '') . ($rendered['body'] ?? ''))
            : ($rendered['body'] ?? '');

        return empty(self::scanUnresolvedTags($scanText));
    }

    // ----------------------------------------------------------
    // Recipient helpers
    // ----------------------------------------------------------

    public static function resolveEmail(object $recipient): ?string
    {
        if (method_exists($recipient, 'recipientEmail')) {
            return $recipient->recipientEmail();
        }
        if (isset($recipient->email) && $recipient->email) {
            return $recipient->email;
        }
        if (
            $recipient instanceof \WP_User
            && $recipient->user_email
        ) {
            return $recipient->user_email;
        }
        return null;
    }

    private static function resolvePhone(object $recipient): ?string
    {
        if (method_exists($recipient, 'recipientPhone')) {
            return $recipient->recipientPhone();
        }
        return $recipient->phone ?? null;
    }

    /**
     * Look up a recipient model from a log row's stored class +
     * id. Returns null when the class is gone, the id is zero,
     * the model is hard-deleted, or any resolution step throws.
     */
    private static function resolveRecipientFromLog(MessageLog $log): ?object
    {
        $class = (string) ($log->recipient_model ?? '');
        $id    = (int)    ($log->recipient_id    ?? 0);

        if ($class === '' || $id === 0 || !class_exists($class)) {
            return null;
        }
        if (!method_exists($class, 'find')) {
            return null;
        }

        try {
            $model = $class::find($id);
            return is_object($model) ? $model : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ----------------------------------------------------------
    // Unresolved-tag scan (manual-send guardrail)
    // ----------------------------------------------------------

    /**
     * Return any unresolved {tag} occurrences in rendered text.
     * Empty array means everything resolved cleanly.
     *
     * @return string[]
     */
    private static function scanUnresolvedTags(string $text): array
    {
        if ($text === '') {
            return [];
        }
        if (!preg_match_all('/\{([a-z_]+)\}/', $text, $m)) {
            return [];
        }
        return array_values(array_unique($m[1]));
    }

    // ----------------------------------------------------------
    // Owner resolution
    // ----------------------------------------------------------

    /**
     * The business's primary human as a WordPress user id.
     *
     * Single cascade for every "notify the admin" surface:
     * the designated OWNER_USER_ID when that user still
     * exists, then the account matching the site admin_email,
     * then user 1, then 0 when none of those resolve.
     */
    public static function adminRecipientId(): int
    {
        $ownerId = Settings::int(SettingKeys::OWNER_USER_ID, 0);
        if ($ownerId > 0 && get_userdata($ownerId)) {
            return $ownerId;
        }

        $adminUser = get_user_by('email', (string) get_option('admin_email'));
        if ($adminUser instanceof \WP_User) {
            return (int) $adminUser->ID;
        }

        return get_userdata(1) ? 1 : 0;
    }

    /**
     * The recipient for every admin-bound notifier.
     *
     * WpUserRecipient runs the delivery cascade (CRM profile
     * override, then the WordPress account, then admin_email) and
     * snapshots as a class plus an id, so a notice routed through
     * here survives the message queue and lands in the log as a
     * real recipient rather than an anonymous object.
     *
     * Null when no owner resolves at all. Callers guard rather
     * than send into the dark.
     */
    public static function adminRecipient(): ?WpUserRecipient
    {
        return WpUserRecipient::resolveById(self::adminRecipientId());
    }

    /**
     * Human phrase for the channels a dispatch actually delivered
     * on, e.g. "email and text". Empty when nothing sent, which
     * callers surface rather than reporting a silent success.
     *
     * @param array{email?: bool, mms?: bool} $results
     */
    public static function describeChannels(array $results): string
    {
        $names = [];

        if (!empty($results['email'])) {
            $names[] = 'email';
        }
        if (!empty($results['mms'])) {
            $names[] = 'text';
        }

        return implode(' and ', $names);
    }

    // ----------------------------------------------------------
    // Result shorthand
    // ----------------------------------------------------------

    /**
     * Uniform failure shape for the public dispatch surfaces.
     * Extra keys merge on top.
     */
    /**
     * Whether a text can go out at all: the transport ships in this
     * build (the free build strips MmsService with the SMS module)
     * and Twilio is enabled and credentialed. Every MMS path checks
     * this before it touches the transport.
     */
    private static function smsAvailable(): bool
    {
        return class_exists(MmsService::class) && MmsService::isConfigured();
    }

    private static function failure(string $msg, array $extra = []): array
    {
        return array_merge(
            ['success' => false, 'error' => $msg],
            $extra
        );
    }
}

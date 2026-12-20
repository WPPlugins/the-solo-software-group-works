<?php
// src/Data/MergeTags.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\TssgUserRecipient;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\NotifierHtml;
use TSSG\Works\Utils\PhotoHtmlBuilder;
use TSSG\Works\Utils\RawHtml;

/**
 * Merge tag registry.
 *
 * Central definition of all available merge tags.
 * Tags use {tag_name} syntax.
 *
 * Two responsibilities:
 *   1. Registry -- what tags exist, grouped for UI
 *   2. Resolver -- replace tags in a string with actual values
 *      from a context array
 *
 * Core owns the engine, the sender and branding tags, and the
 * blocks a value renders through (notes, reasons, addresses,
 * photo captions). Each installed app registers the tags of its
 * own records through mergeTagGroups() and builds their values
 * through mergeTagContext(); buildContext() chains the apps after
 * its own sender and company tags.
 *
 * Tags are flat by design. Media tags resolve to render-ready
 * email HTML via PhotoHtmlBuilder, not to bare URLs -- a URL
 * dropped into a body prints as text.
 *
 * A context value is either data or markup. Data is escaped on
 * the way into an HTML body; markup is wrapped in RawHtml by the
 * builder that produced it and passes through verbatim. Anything
 * pushed through extraCtx follows the same rule, so a trigger
 * adding a block does not have to register it anywhere.
 */
final class MergeTags
{
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_MMS   = 'mms';

    /** Core's tag groups: the sender and the branding blocks. */
    private const GROUPS = [
        'Sender' => [
            ['tag' => 'sender_name',     'label' => 'Sender name (you)'],
            ['tag' => 'sender_email',    'label' => 'Sender email'],
            ['tag' => 'signoff',         'label' => 'Email signoff (your sign-off line)'],
            ['tag' => 'company_name',    'label' => 'Your company name'],
            ['tag' => 'company_phone',   'label' => 'Your company phone'],
            ['tag' => 'company_email',   'label' => 'Your company email'],
            ['tag' => 'company_address', 'label' => 'Your company postal address'],
        ],
        'Branding' => [
            ['tag' => 'company_logo', 'label' => 'Company logo block (email)'],
            ['tag' => 'sender_photo', 'label' => 'Your profile photo block (email)'],
        ],
    ];

    /**
     * The tags core's own sends fill at dispatch that no group
     * offers: the welcome's consent, verification and subscribe
     * blocks, the retired unsubscribe link (it still resolves, to
     * nothing), and Mail's notifiers (MAIL.md, Part 14), filled by
     * Mail\Alerts, Mail\Digest and Mail\AfterHours. A stock body
     * holds them, so the editor's warning knows them; the picker
     * never offers them.
     */
    private const SENT_TAGS = [
        'consent_block', 'verify_block', 'subscribe_block', 'unsubscribe_link',
        'mail_from', 'mail_subject', 'mail_mailbox', 'mail_link', 'mail_assigned_by',
        'mail_waiting', 'mail_waiting_count', 'mail_hours',
    ];

    /**
     * The groups every notifier category may use. The Client and
     * Links groups are the CRM's, since every notifier today speaks
     * to or about a client; an app's own categories list them too.
     */
    public const UNIVERSAL_GROUPS = ['Client', 'Sender', 'Branding', 'Links'];

    /**
     * All available tags, grouped for the UI picker: core's Sender
     * and Branding groups, then each installed app's
     * mergeTagGroups() (the CRM's Client, Proposal, Project, Task,
     * Service, Meeting, Invoice, Campaign and Links).
     *
     * @return array<string, array<array>>
     */
    public static function all(): array
    {
        return Apps::merged('mergeTagGroups', self::GROUPS);
    }

    /**
     * Flat list of all tag names (without braces).
     */
    public static function allTagNames(): array
    {
        $names = [];

        foreach (self::all() as $tags) {
            foreach ($tags as $entry) {
                $names[] = $entry['tag'];
            }
        }

        return $names;
    }

    /**
     * Every tag a body may hold that resolves when it is sent: what
     * the groups offer, and what a send fills at dispatch without
     * offering it (core's SENT_TAGS, each app's sentTags()). The
     * editor's warning reads this list, so a stock body's own tags
     * are never called unrecognised. A test send resolves the same
     * set (SampleContextProvider).
     *
     * @return list<string>
     */
    public static function knownTagNames(): array
    {
        return array_values(array_unique(array_merge(
            self::allTagNames(),
            Apps::merged('sentTags', self::SENT_TAGS)
        )));
    }


    /**
     * Tag groups available for each category.
     *
     * Universal groups are always in context. Core's categories
     * (system, attachment, reply) take the universal set alone; each
     * installed app's mergeTagContexts() adds its own categories.
     * Custom / null = all groups (no restriction).
     *
     * @return array category => group names
     */
    public static function contextMap(): array
    {
        return Apps::merged('mergeTagContexts', [
            'system'     => self::UNIVERSAL_GROUPS,
            'attachment' => self::UNIVERSAL_GROUPS,
            'reply'      => self::UNIVERSAL_GROUPS,
        ]);
    }

    /**
     * Tags that would be out of context for a given category.
     * Returns empty if category is custom/null (all tags are valid).
     *
     * @return string[] Out-of-context tag names
     */
    public static function outOfContextTags(string $category): array
    {
        $map = self::contextMap();

        if (!$category || $category === 'custom' || !isset($map[$category])) {
            return [];
        }

        $allowedGroups = $map[$category];
        $allTags       = self::all();
        $outOfContext  = [];

        foreach ($allTags as $group => $entries) {
            if (in_array($group, $allowedGroups)) {
                continue;
            }
            foreach ($entries as $entry) {
                $outOfContext[] = $entry['tag'];
            }
        }

        return $outOfContext;
    }


    /**
     * Name/email tag overrides for token flows that deliver to
     * a specific record: a contact, or a client's own address
     * via asDirectRecipient(). The standard client context
     * resolves names through recipient routing, which would
     * greet the primary contact in mail bound for someone else.
     */
    public static function directRecipientContext(object $target): array
    {
        if (method_exists($target, 'recipientName')) {
            return [
                'client_name'             => $target->recipientName(),
                'client_first_name'       => $target->recipientFirstName(),
                'client_last_name'        => $target->recipientLastName(),
                'client_email'            => $target->recipientEmail() ?? '',
                'recipient_greeting_name' => method_exists($target, 'recipientGreetingName')
                    ? $target->recipientGreetingName()
                    : $target->recipientName(),
            ];
        }

        $first = trim((string) ($target->first_name ?? ''));
        $last  = trim((string) ($target->last_name ?? ''));
        $full  = trim($first . ' ' . $last);

        return [
            'client_name'             => $full !== '' ? $full : (string) ($target->email ?? ''),
            'client_first_name'       => $first !== '' ? $first : $full,
            'client_last_name'        => $last,
            'client_email'            => (string) ($target->email ?? ''),
            'recipient_greeting_name' => $full !== '' ? $full : (string) ($target->email ?? ''),
        ];
    }


    /**
     * Make a signoff render-ready.
     *
     * The signoff is the one context value that itself contains a
     * merge tag: every tier of UserSettings::signoff() may carry
     * {sender_name}, and the hard-coded floor always does.
     * resolve() walks the context once in insertion order, so a
     * {signoff} substituted after {sender_name} would inject a
     * token nothing goes back to replace. Pre-resolving it here
     * makes tag order irrelevant. Newlines convert at the same
     * time so the block is complete HTML.
     *
     * The email block is escaped before the newlines convert: a
     * RawHtml value is never escaped again, the signoff is typed
     * text, and the name is plain text that can hold '<' and '&'
     * (UserSettings::displayName()). A text message gets the lines
     * as they are, as the note and address tags do.
     *
     * Every context builder must run its signoff through this.
     */
    public static function renderSignoff(
        string $signoff,
        string $senderName,
        string $channel = self::CHANNEL_EMAIL
    ): RawHtml|string {
        $text = str_replace('{sender_name}', $senderName, $signoff);

        if ($channel === self::CHANNEL_MMS) {
            return $text;
        }

        return RawHtml::from(nl2br(esc_html($text), false));
    }


    /**
     * Replace merge tags in a string.
     * Unresolved tags are left as-is.
     *
     * Plain substitution, for output the caller escapes itself:
     * email subjects and MMS bodies, which are text rather than
     * markup, and Blade views, which escape at render.
     */
    public static function resolve(string $content, array $context): string
    {
        return self::substitute($content, $context, false);
    }


    /**
     * Replace merge tags in an HTML email body, escaping values
     * on the way in.
     *
     * A client controls their own name and company, a testimonial
     * headline, a proposal rejection reason, and a refund reason.
     * Those land in a body that is stored on the message log and
     * replayed into the admin log viewer, so an unescaped value is
     * script running against a logged-in admin session.
     *
     * The body itself is never escaped. A campaign or a custom
     * notifier is operator-authored markup and passes through
     * verbatim; only the substituted values are untrusted.
     */
    public static function resolveHtml(string $content, array $context): string
    {
        return self::substitute($content, $context, true);
    }


    /**
     * One substitution pass. Insertion order matters: a value
     * carrying another tag must be pre-resolved by its builder,
     * which is why renderSignoff() exists.
     */
    private static function substitute(
        string $content,
        array  $context,
        bool   $escape
    ): string {
        foreach ($context as $tag => $value) {
            // A render context is not only merge values. A queued
            // notifier renders against its whole stored row
            // context, which carries the worker's own fields
            // (files, force_channels) alongside the tags, and
            // those are arrays. Casting one emits a warning per
            // pass and substitutes the word Array, so a value is
            // skipped unless it can become a string. No tag is
            // lost: nothing renderable is ever an array.
            if (!self::isRenderable($value)) {
                continue;
            }

            // A RawHtml value is markup its builder already
            // escaped the untrusted parts of. Everything else is
            // data and gets escaped on the way into an HTML body.
            // Testing the type rather than the tag name means a
            // new builder is raw automatically and a new plain
            // tag stays escaped automatically.
            $replacement = $escape && !$value instanceof RawHtml
                ? esc_html((string) $value)
                : (string) $value;

            $content = str_replace('{' . $tag . '}', $replacement, $content);
        }

        return $content;
    }


    /**
     * Whether a context value can stand in for a tag.
     *
     * Scalars and anything with a __toString, which covers every
     * builder in this class and RawHtml. Null counts, since a tag
     * resolving to nothing is a real outcome the self-omitting
     * blocks rely on. Arrays and objects that cannot render do
     * not.
     */
    private static function isRenderable(mixed $value): bool
    {
        return $value === null
            || is_scalar($value)
            || $value instanceof \Stringable;
    }


    /**
     * Image to attach to a text built from these objects, or null.
     *
     * A text cannot carry an image tag: the tag renders email
     * markup, and an MMS shows an image only as Twilio media. So a
     * notice's photo rides beside the body instead, resolved by the
     * app whose records these are (the CRM's servicer photo on a
     * visit notice) under exactly the conditions its email block
     * uses. NotificationService hands the URL to MmsService::send(),
     * where a notifier's own image attachment still takes
     * precedence.
     */
    public static function mmsMediaUrl(array $objects): ?string
    {
        foreach (Apps::all() as $app) {
            $url = $app::mmsMediaUrl($objects);

            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Operator-authored note reproduced in a notifier: a titled
     * panel in email, a labelled prefix in a text. Empty in, empty
     * out, so a record with no note leaves no trace.
     *
     * Photo and note tags resolve here rather than at the call site
     * because only this method knows the channel, and markup in a
     * text message reaches the recipient as literal angle brackets.
     *
     * Public so the test-send sample (SampleContextProvider) takes
     * the same shape a real send does.
     */
    public static function noteBlock(
        string $text,
        string $channel,
        string $heading = 'Note'
    ): RawHtml|string {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        if ($channel === self::CHANNEL_MMS) {
            return $heading . ': ' . $text;
        }

        return NotifierHtml::callout(
            '<strong>' . esc_html($heading) . '</strong><br>'
            . nl2br(esc_html($text), false),
            'periwinkle'
        );
    }


    /**
     * Why a client declined a proposal or a meeting: a "Reason:"
     * paragraph in email, a labelled line in a text. The reason is
     * the client's own words, escaped here; empty in, empty out, so
     * a decline with no reason leaves no trace.
     */
    public static function reasonBlock(string $reason, string $channel): RawHtml|string
    {
        $reason = trim($reason);
        if ($reason === '') {
            return '';
        }

        if ($channel === self::CHANNEL_MMS) {
            return 'Reason: ' . $reason;
        }

        return RawHtml::from('<p><strong>Reason:</strong> ' . esc_html($reason) . '</p>');
    }


    /**
     * Client-facing service address. Carries its own wrapper so a
     * service with the address switched off, or with no address on
     * file, drops the whole line instead of leaving a blank one.
     * The leading space in the MMS form is part of the value.
     * Public for the test-send sample, as noteBlock() is.
     */
    public static function addressBlock(
        string $address,
        bool   $include,
        string $channel
    ): RawHtml|string {
        if ($address === '' || !$include) {
            return '';
        }

        if ($channel === self::CHANNEL_MMS) {
            return ' at ' . $address;
        }

        return RawHtml::from(
            '<p style="text-align:center;font-size:14px;color:#374151;">'
            . esc_html($address) . '</p>'
        );
    }


    /**
     * Servicer introduction that rides above the photo. Carries its
     * own wrapper so a service with the photo switched off drops the
     * whole line rather than leaving an empty paragraph, and the MMS
     * form stays plain text. Public for the test-send sample, as
     * noteBlock() is.
     */
    public static function photoMessageBlock(
        string $message,
        string $channel
    ): RawHtml|string {
        $message = trim($message);

        if ($message === '') {
            return '';
        }

        if ($channel === self::CHANNEL_MMS) {
            return $message;
        }

        return RawHtml::from(
            '<p style="text-align:center;">'
            . esc_html($message) . '</p>'
        );
    }


    /**
     * The user a message speaks as: the logged-in user, else the
     * owner of a passed object (a proposal's preparer), else the
     * designated owner, so a webhook, public page action or cron
     * send still comes from the right person; 0 when none of those
     * resolves to a WordPress user. Public for the apps' context
     * builders, whose servicer introductions read it.
     */
    public static function senderUserId(array $objects): int
    {
        $current = get_current_user_id();

        if ($current > 0) {
            return $current;
        }

        $ownerId = self::senderUserIdFromObjects($objects)
            ?: NotificationService::adminRecipientId();

        return $ownerId && get_user_by('id', $ownerId) ? (int) $ownerId : 0;
    }

    /**
     * The user who owns a passed object, used as the message sender
     * when no WP user is logged in. Returns the first non-empty
     * prepared_by found across the objects (proposals carry it).
     */
    private static function senderUserIdFromObjects(array $objects): ?int
    {
        foreach ($objects as $object) {
            if (is_object($object) && !empty($object->prepared_by)) {
                return (int) $object->prepared_by;
            }
        }

        return null;
    }


    /**
     * Build a context array from domain objects.
     *
     * Uses the Settings facade for all global values (company name,
     * phone, logo) instead of get_option() -- our settings live in
     * the settings table, not wp_options.
     *
     * When no WP user is logged in (webhooks, public page actions),
     * falls back to the owning user of a passed object, then the
     * designated owner, so sender tags always resolve.
     *
     * The sender and company tags are core's; each installed app
     * adds the tags of its own records through mergeTagContext()
     * (the CRM's client, document, job, visit, meeting and feedback
     * tags), and core's keys stay as set here. A handful of tags
     * render differently per channel: a note that is a tinted panel
     * in email is a "Note:" prefix in a text, and a call to action
     * that is a button becomes a bare URL. Those read $channel.
     * Callers render one channel at a time and pass the one they
     * are rendering; everything else ignores it.
     *
     * @param array  $objects the records a notice is about, keyed by
     *                        role ('client', 'invoice', ...), plus any
     *                        link values the caller passes in
     * @param string $channel 'email' or 'mms'
     * @return array Flat tag => value map
     */
    public static function buildContext(
        array  $objects,
        string $channel = self::CHANNEL_EMAIL
    ): array {
        $ctx = [];

        // Sender resolution -- CRM profile overrides win. When no
        // WP user is logged in (webhooks, public page actions,
        // cron) prefer the owning user of a passed object -- the
        // proposal's preparer -- so messages come from the right
        // person. The designated-owner cascade is the last resort
        // so sender tags always resolve to the business's primary
        // human instead of an arbitrary first admin.
        $userId = self::senderUserId($objects);

        // Every sender key is set on both branches. resolve()
        // leaves unknown tags as literals, so a key that exists
        // only when a user is resolvable leaks "{sender_name}"
        // into cron and nopriv sends. Both branches read CRM
        // overrides only and fall back to the business, so a
        // WordPress account name or login address never reaches
        // a client.
        if ($userId > 0) {
            $ctx['sender_name']  = UserSettings::displayNameOverride($userId)
                ?: Settings::companyName()
                ?: Settings::siteTitle();
            $ctx['sender_email'] = UserSettings::emailOverride($userId)
                ?: EmailService::businessAddress()
                ?: (string) get_option('admin_email');
            $ctx['sender_photo'] = PhotoHtmlBuilder::fromUserPhoto($userId);
            $ctx['signoff']      = UserSettings::signoff($userId);
        } else {
            $ctx['sender_name']  = Settings::companyName() ?: Settings::siteTitle();
            $ctx['sender_email'] = EmailService::businessAddress()
                ?: (string) get_option('admin_email');
            $ctx['sender_photo'] = '';
            $ctx['signoff']      = UserSettings::signoff();
        }

        $ctx['signoff'] = self::renderSignoff(
            (string) ($ctx['signoff'] ?? ''),
            (string) ($ctx['sender_name'] ?? ''),
            $channel
        );

        // Company (from CRM Settings table). company_email is the
        // address a client writes to (EmailService::businessAddress()),
        // so it always resolves and never trips the identity-tag send
        // guard.
        $ctx['company_name']    = Settings::string(SettingKeys::COMPANY_NAME, '');
        $ctx['company_phone']   = Settings::string(SettingKeys::COMPANY_PHONE, '');
        $ctx['company_address'] = Settings::companyAddress();
        $ctx['company_email']   = EmailService::businessAddress()
            ?: (string) get_option('admin_email');
        $ctx['company_logo']    = PhotoHtmlBuilder::fromLogoUrl(
            Settings::string(SettingKeys::COMPANY_LOGO_URL, ''),
            $ctx['company_name']
        );

        // Each installed app's own records
        foreach (Apps::all() as $app) {
            $ctx += $app::mergeTagContext($objects, $channel);
        }

        // unsubscribe_link is no longer offered in the picker: the
        // footer owns the real link so MarketingScope stays the one
        // thing deciding which mail carries an opt-out. The default
        // stays because the body editor accepts free text, and a
        // hand-typed leftover must resolve to nothing rather than
        // reach a client as a literal.
        $ctx['unsubscribe_link'] = '';

        // Links the consent and verification flows pass in, so a
        // hand-typed tag never reaches a client as a literal.
        $linkTags = ['verify_link', 'sms_optin_link', 'marketing_optin_link'];

        foreach ($linkTags as $tag) {
            if (!isset($ctx[$tag])) {
                $ctx[$tag] = $objects[$tag] ?? '';
            }
        }

        return $ctx;
    }

    /**
     * Point a servicer notice's CRM links at the visit when its
     * recipient cannot open the service or the client.
     *
     * A Servicer works below the core tier, so GoController sends
     * them from a service or client link to the dashboard. A notice
     * body stored before {visit_admin_link} existed still links
     * {service_admin_link} (and the log nudge {client_admin_link}),
     * and the owner may keep them on purpose for CRM Users, so the
     * swap is per recipient: the owner and CRM Users keep the real
     * links, and a field-tier recipient gets the visit's page, which
     * they can open, in both places.
     */
    public static function scopeLinksToRecipient(
        array $ctx,
        object $recipient,
        array $objects
    ): array {
        $visit = $objects['service_visit'] ?? null;

        if (!$visit || empty($visit->id) || !$recipient instanceof TssgUserRecipient) {
            return $ctx;
        }

        if (Access::isCrmUser((int) $recipient->id)) {
            return $ctx;
        }

        $link = (string) ($ctx['visit_admin_link'] ?? '')
            ?: GoController::recordUrl('visit', (int) $visit->id);

        $ctx['service_admin_link'] = $link;
        $ctx['client_admin_link']  = $link;

        return $ctx;
    }

}

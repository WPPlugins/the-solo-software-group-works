<?php
// src/Service/EmailService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Controllers\Public\UnsubscribeController;
use TSSG\Works\Data\MergeTags;

/**
 * Email sending service.
 *
 * Thin wrapper around wp_mail() that adds:
 *   - HTML content type header
 *   - Sender identity: the sending user first, business settings
 *     as the fallback, never the WordPress profile
 *   - File attachments from the polymorphic files table
 *   - Footer: configurable HTML template with merge-tag
 *     placeholders for company identity, postal address,
 *     privacy link, and unsubscribe link. Falls back to a
 *     built-in default when the template setting is empty.
 *
 * Footer behavior:
 *   - Each notifier decides whether to append the footer, except
 *     on marketing sends where it is mandatory: the postal address
 *     and the opt-out path are legal requirements there, so the
 *     per-notifier toggle cannot switch them off.
 *   - Segments whose value is empty are removed along with one
 *     adjacent separator, so a blank phone or a suppressed
 *     unsubscribe link never leaves a dangling pipe or a hrefless
 *     anchor behind.
 *
 * Returns a result array for NotificationService to log.
 */
final class EmailService
{
    /**
     * Send an HTML email.
     *
     * @param string       $to            Recipient email
     * @param string       $subject       Rendered subject line
     * @param string       $body          Rendered HTML body
     * @param array        $files         File model objects
     * @param bool         $includeFooter Append footer. Ignored
     *                                    on marketing sends, which
     *                                    always get one.
     * @param object|null  $recipient     Recipient model. When an
     *                                    AbstractClient with id, the
     *                                    footer's {unsubscribe_link}
     *                                    resolves to that client's
     *                                    public URL.
     * @param bool         $marketing     Marketing send. Adds the
     *                                    unsubscribe segment and the
     *                                    List-Unsubscribe headers.
     *                                    Transactional mail gets
     *                                    neither. MarketingScope
     *                                    decides; nothing here does.
     * @return array{success: bool, error: ?string}
     */
    public static function send(
        string  $to,
        string  $subject,
        string  $body,
        array   $files = [],
        bool    $includeFooter = true,
        ?object $recipient = null,
        bool    $marketing = false
    ): array {
        if (!is_email($to)) {
            return [
                'success' => false,
                'error'   => 'Invalid email: ' . $to,
            ];
        }

        $headers     = self::buildHeaders($recipient, $marketing);
        $attachments = self::buildAttachments($files);

        // Marketing mail must carry the postal address and the
        // opt-out path, so the per-notifier toggle is overridden
        // here rather than trusted at each call site.
        $includeFooter = $includeFooter || $marketing;

        if ($includeFooter) {
            $body = self::appendFooter($body, $recipient, $marketing);
        }

        $body = self::wrapHtml($subject, $body);

        try {
            $sent = wp_mail(
                $to,
                $subject,
                $body,
                $headers,
                $attachments
            );

            return $sent
                ? ['success' => true, 'error' => null]
                : [
                    'success' => false,
                    'error'   => 'wp_mail returned false',
                ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error'   => $e->getMessage(),
            ];
        }
    }

    // -- Headers

    /**
     * Build the header list for wp_mail.
     *
     * From Name, highest priority first:
     *   1. The sending user's CRM display name. Most client email is
     *      genuinely from a person, so the person leads.
     *   2. Settings::EMAIL_FROM_NAME -- covers system sends (cron,
     *      public actions) and users with no CRM profile.
     *   3. Company name, then the site title, so the header is never
     *      blank and never a product name.
     *
     * Reply-To, same shape:
     *   1. The sending user's CRM profile email.
     *   2. Settings::EMAIL_REPLY_TO
     *   3. Settings::EMAIL_FROM_ADDRESS
     *   4. support@<host> -- derived from home_url, www. stripped.
     *
     * Both user tiers read the CRM override only. displayName() and
     * email() fall back to the WordPress profile, which would put an
     * account name or a login address the client has never seen into
     * a client-facing header.
     *
     * Each From Name tier passes through headerName() before it is
     * taken, so a name that cleans to nothing falls to the next one.
     *
     * From Email (the envelope address) stays system-only:
     * EMAIL_FROM_ADDRESS, then admin_email. It is not user
     * overridable because it must align with the SMTP server's
     * authorized sender domain. Per-user identity rides in From Name
     * and Reply-To instead.
     */
    private static function buildHeaders(
        ?object $recipient = null,
        bool    $marketing = false
    ): array {
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
        ];

        $fromName = self::headerName(UserSettings::displayNameOverride())
            ?: self::headerName(Settings::string(SettingKeys::EMAIL_FROM_NAME, ''))
            ?: self::headerName(Settings::companyName())
            ?: self::headerName(Settings::siteTitle());

        $fromEmail = Settings::string(
            SettingKeys::EMAIL_FROM_ADDRESS,
            get_option('admin_email')
        );

        if ($fromName && $fromEmail) {
            $headers[] = "From: {$fromName}"
                . " <{$fromEmail}>";
        }

        $replyTo = UserSettings::emailOverride()
            ?: Settings::string(SettingKeys::EMAIL_REPLY_TO, '')
            ?: Settings::string(SettingKeys::EMAIL_FROM_ADDRESS, '')
            ?: 'support@' . self::supportHost();

        if ($replyTo && is_email($replyTo)) {
            $headers[] = "Reply-To: {$replyTo}";
        }

        // One-click unsubscribe. Mailbox providers expect it on
        // anything list-like, and its absence pushes marketing
        // toward the promotions bucket or worse. The Post header
        // is what makes the provider's own button work without
        // the recipient loading the page.
        $unsubscribe = self::unsubscribeUrlFor($recipient, $marketing);

        if ($unsubscribe !== '') {
            $headers[] = 'List-Unsubscribe: <' . $unsubscribe . '>';
            $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }

        return $headers;
    }

    /**
     * A From name wp_mail() can parse. It splits the header at the
     * first '<' and drops every '"', so a name holding '<' (a display
     * name is plain text: "Tom & Jerry <b>x</b>") would turn the rest
     * into a bad address and fail the send. Entities decode first
     * (the site title is stored encoded, and a header shows them as
     * typed), tags go with their text kept, and PHPMailer quotes
     * what is left.
     */
    private static function headerName(string $name): string
    {
        $name = wp_strip_all_tags(wp_specialchars_decode($name, ENT_QUOTES));
        $name = str_replace(['<', '>', '"'], '', $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    /**
     * Bare host portion of the site URL with leading www. stripped.
     * Used to synthesize a default Reply-To when no override or
     * system setting is configured (e.g. support@example.com).
     */
    private static function supportHost(): string
    {
        $host = wp_parse_url(home_url(), PHP_URL_HOST) ?: '';
        return preg_replace('/^www\./i', '', $host);
    }

    // -- Attachments

    /**
     * Convert File models to absolute file paths
     * for wp_mail().
     *
     * File records store a WP media library
     * attachment_id. get_attached_file() resolves
     * the real filesystem path from that ID.
     */
    private static function buildAttachments(
        array $files
    ): array {
        $paths = [];

        foreach ($files as $file) {
            $attachId = $file->attachment_id ?? 0;

            if (!$attachId) {
                continue;
            }

            $path = get_attached_file(
                (int) $attachId
            );

            if ($path && file_exists($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    // -- Footer

    /**
     * Append the footer to the body.
     *
     * Resolution:
     *   1. Read EMAIL_FOOTER_TEMPLATE setting, falling back to the
     *      built-in default when it is empty.
     *   2. Drop the segments whose values resolved empty.
     *   3. Substitute what is left.
     *
     * Customers writing their own template can place any supported
     * tag wherever they want. A tag with no value takes its segment
     * with it, so the layout holds together either way.
     */
    private static function appendFooter(
        string  $body,
        ?object $recipient = null,
        bool    $marketing = false
    ): string {
        $template = trim((string) Settings::string(
            SettingKeys::EMAIL_FOOTER_TEMPLATE,
            ''
        ));

        if ($template === '') {
            $template = self::defaultFooterTemplate();
        }

        $rendered = self::renderFooterTemplate(
            $template,
            $recipient,
            $marketing
        );

        if ($rendered === '') {
            return $body;
        }

        return $body . $rendered;
    }

    /**
     * Built-in default footer template.
     *
     * Uses merge tags so customers see the same set of placeholders
     * they'd use if customizing -- and so site-specific values are
     * always resolved at render time, not baked into the template.
     *
     * The postal address is present because CAN-SPAM and CASL both
     * require one on commercial mail. An admin who replaces this
     * template can move it, but marketing sends have no legitimate
     * shape without it.
     */
    private static function defaultFooterTemplate(): string
    {
        return '<hr style="border:none;'
            . 'border-top:1px solid #EEF1F6;'
            . 'margin:24px 0 12px;">'
            . '<p style="font-size:12px;'
            . 'color:#61738C;'
            . 'line-height:1.6;'
            . 'margin:0;">'
            . '{company_name} | {company_phone} | {company_address} | '
            . '<a href="{privacy_link}" style="color:#61738C;'
            . 'text-decoration:underline;">Privacy Policy</a> | '
            . '<a href="{unsubscribe_link}" style="color:#61738C;'
            . 'text-decoration:underline;">Unsubscribe</a>'
            . '</p>';
    }

    /**
     * Resolve the footer template's merge tags.
     *
     * Tags supported in footer templates:
     *   {company_name}, {company_phone}, {company_email}
     *   {company_address}, {privacy_link}, {site_url}, {year}
     *   {unsubscribe_link}
     *
     * Empty segments are dropped before substitution rather than
     * cleaned up after it. Once a value is substituted in there is
     * no way to tell an empty segment's leftover separator from a
     * real one, and a post-pass that guesses eats the separators
     * between populated segments too.
     */
    private static function renderFooterTemplate(
        string $template,
        ?object $recipient,
        bool    $marketing = false
    ): string {
        $vars = [
            'company_name'    => Settings::string(SettingKeys::COMPANY_NAME, ''),
            'company_phone'   => Settings::string(SettingKeys::COMPANY_PHONE, ''),
            'company_email'   => Settings::string(SettingKeys::EMAIL_FROM_ADDRESS, ''),
            'company_address' => Settings::companyAddress(),
            'privacy_link'    => self::resolvePrivacyUrl(),
            'site_url'        => home_url('/'),
            'year'            => (string) gmdate('Y'),
            'unsubscribe_link' => self::unsubscribeUrlFor(
                $recipient,
                $marketing
            ),
        ];

        $urlTags  = ['unsubscribe_link', 'privacy_link', 'site_url'];
        $template = self::dropEmptySegments($template, $vars);

        foreach ($vars as $tag => $value) {
            $escaped = in_array($tag, $urlTags, true)
                ? esc_url($value)
                : esc_html($value);
            $template = str_replace('{' . $tag . '}', $escaped, $template);
        }

        return $template;
    }

    /**
     * Remove every segment whose value resolved empty.
     *
     * A tag wrapped in an anchor takes the whole anchor with it,
     * since a link with no href is worse than no link at all.
     *
     * @param array<string, string> $vars tag => resolved value
     */
    private static function dropEmptySegments(
        string $template,
        array  $vars
    ): string {
        foreach ($vars as $tag => $value) {
            if ((string) $value !== '') {
                continue;
            }

            $token = '\{' . preg_quote($tag, '/') . '\}';

            $template = self::dropSegment(
                $template,
                '<a\b[^>]*' . $token . '[^>]*>.*?<\/a>'
            );
            $template = self::dropSegment($template, $token);
        }

        return $template;
    }

    /**
     * Remove a segment and one adjacent separator, preferring the
     * one in front so the surrounding run still reads as a list.
     * Falls back to the trailing separator for a leading segment,
     * then to the bare segment when it stands alone.
     *
     * Each shape is tried only while the segment is still present,
     * so a segment carrying a separator is never stripped twice.
     *
     * @param string $segment Regex matching the segment, unanchored
     */
    private static function dropSegment(
        string $template,
        string $segment
    ): string {
        $shapes = [
            '/\s*\|\s*(?:' . $segment . ')/is',
            '/(?:' . $segment . ')\s*\|\s*/is',
            '/(?:' . $segment . ')/is',
        ];

        foreach ($shapes as $shape) {
            if (!preg_match('/' . $segment . '/is', $template)) {
                break;
            }
            $template = preg_replace($shape, '', $template);
        }

        return $template;
    }

    /**
     * Build the per-recipient unsubscribe URL.
     *
     * Marketing consent is per recipient, so the link must carry
     * the token of the record the email actually reaches: a
     * commercial client routes to its primary contact, a
     * residential client and a direct contact speak for
     * themselves. UnsubscribeController lazy-generates the token.
     */
    private static function unsubscribeUrlFor(
        ?object $recipient,
        bool    $marketing = false
    ): string {
        // Single choke point. The footer collapse and the
        // List-Unsubscribe headers both read this, so a
        // transactional send cannot end up with one and not the
        // other.
        if (!$marketing) {
            return '';
        }

        if ($recipient instanceof AbstractClient && $recipient->id) {
            return UnsubscribeController::urlForRecipient(
                $recipient->marketingRecipient()
            );
        }

        if ($recipient instanceof Contact && $recipient->id) {
            return UnsubscribeController::urlForRecipient($recipient);
        }

        return '';
    }

    /**
     * Resolve the privacy policy URL with a sensible fallback.
     * Returns the configured value when set, else the WP
     * default at {home_url}/privacy-policy. WordPress's own
     * Tools -> Privacy generator publishes to that slug.
     */
    private static function resolvePrivacyUrl(): string
    {
        $configured = trim((string) Settings::string(
            SettingKeys::PRIVACY_POLICY_URL,
            ''
        ));

        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) {
            return $configured;
        }

        return home_url(user_trailingslashit('privacy-policy', 'page'));
    }

    // -- HTML wrapper

    /**
     * Wrap body in a minimal HTML document so
     * email clients render it cleanly.
     */
    private static function wrapHtml(
        string $subject,
        string $body
    ): string {
        return '<!DOCTYPE html>'
            . '<html><head>'
            . '<meta charset="UTF-8">'
            . '<title>' . esc_html($subject)
            . '</title>'
            . '</head><body style="'
            . 'font-family:\'Outfit\',sans-serif;'
            . 'font-size:15px;'
            . 'line-height:1.6;'
            . 'color:#1A2740;'
            . 'padding:20px;'
            . '">'
            . $body
            . '</body></html>';
    }
}

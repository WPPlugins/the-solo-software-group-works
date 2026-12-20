<?php
// src/Service/MarketingScope.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Model\MessageLog;

/**
 * Decides whether an outbound message is marketing.
 *
 * Marketing mail carries the unsubscribe segment in the footer
 * and a List-Unsubscribe header. Transactional mail carries
 * neither: an unsubscribe link on an invoice is the single
 * loudest signal that a message is bulk, and offering to
 * unsubscribe someone from their own receipts is nonsense.
 *
 * Three callers ask the same question in three shapes, so all
 * three are answered here rather than in any one of them:
 *
 *   slug        NotificationService::dispatch renders a stock or
 *               customized notifier by slug.
 *   sourceType  the queue's literal rows carry no slug, only the
 *               source that produced them. Campaigns arrive this
 *               way.
 *   context     the client picker and the bulk send handler know
 *               only which feature sent the admin here.
 *
 * smsTierRequired() answers the same question for text, and
 * deliberately defaults the other way. See its docblock.
 *
 * Feedback requests count as marketing. They go to a list, the
 * recipient did not ask for that specific message, and the
 * expectation of an opt-out is the same as a promotion.
 * Confirmations that answer something the client just did
 * (survey-completed, testimonial-submitted) are transactional.
 */
final class MarketingScope
{
    /**
     * Solicits something from a list. Add here and the footer,
     * the header, and the settings copy all follow.
     */
    private const MARKETING_SLUGS = [
        'email-marketing-optin',
        'sms-marketing-optin',
        'survey-request',
        'survey-followup',
        'testimonial-request',
        'testimonial-followup',
    ];

    private const MARKETING_SOURCES = [
        MessageLog::SOURCE_CAMPAIGN,
    ];

    /**
     * Bulk contexts that solicit from a list.
     *
     * Listed explicitly, and anything absent is transactional.
     * That default matters more than the current contents: a
     * bulk invoice reminder or receipt resend routed through the
     * picker must not be filtered by marketing consent, or an
     * unsubscribed client silently stops being chased for money
     * and nothing anywhere reports it. Adding a context here is
     * a deliberate act; forgetting to leaves send behaviour
     * exactly as it was.
     */
    private const MARKETING_CONTEXTS = [
        'campaign',
        'survey_request',
        'testimonial_request',
    ];

    /**
     * Does this bulk send context require marketing consent, an
     * unsubscribe link, and the List-Unsubscribe headers?
     */
    public static function forBulkContext(string $context): bool
    {
        return in_array($context, self::MARKETING_CONTEXTS, true);
    }

    /**
     * Has this recipient consented to marketing?
     *
     * Commercial clients defer to their primary contact, so the
     * answer honours per-contact consent rather than a company
     * flag. Asked here rather than in each sender because the
     * senders that must ask are exactly the ones this class
     * classes as marketing.
     */
    public static function consented(object $recipient): bool
    {
        return method_exists($recipient, 'recipientMarketingOptin')
            ? (bool) $recipient->recipientMarketingOptin()
            : !empty($recipient->marketing_optin);
    }

    /**
     * Whether one record consented, by its own flag: for a record
     * already chosen as the one an email lands with, as a promotional
     * email written in Mail chooses it (Mail\Promotional). consented()
     * asks a client for the record its marketing goes to, which for a
     * company is its primary contact, where an email to the company's
     * own address lands with the company.
     */
    public static function ownConsent(object $record): bool
    {
        return !empty($record->marketing_optin);
    }

    public static function isMarketing(
        ?string $slug = null,
        ?string $sourceType = null
    ): bool {
        if ($sourceType !== null
            && in_array($sourceType, self::MARKETING_SOURCES, true)
        ) {
            return true;
        }

        return $slug !== null
            && in_array($slug, self::MARKETING_SLUGS, true);
    }

    /**
     * Which SMS consent tier an outbound text needs.
     *
     * Returns express or written and never none, because there is
     * no text that needs no consent at all.
     *
     * Rules in order, first match wins:
     *   1. the admin ticked promotional content on the notifier
     *   2. the source is a campaign
     *   3. the bulk context solicits from a list
     *   4. the slug is one of the marketing asks
     *   5. the notifier is not a stock one
     *   6. otherwise express
     *
     * Rule 5 is why this defaults the opposite way to
     * isMarketing(). An admin-authored notifier is content the
     * plugin cannot see, and the failure modes are not
     * symmetrical. On email, calling a transactional message
     * marketing means an unsubscribed client quietly stops being
     * chased for money and nothing reports it. On SMS, calling a
     * marketing message transactional is 500 to 1500 dollars of
     * statutory damages per message. Do not make these two
     * consistent.
     */
    public static function smsTierRequired(
        ?string $slug = null,
        ?string $sourceType = null,
        ?string $context = null,
        bool $isSystemNotifier = false,
        bool $isPromotional = false
    ): string {
        if ($isPromotional) {
            return SmsConsentTier::WRITTEN;
        }

        if ($sourceType !== null
            && in_array($sourceType, self::MARKETING_SOURCES, true)
        ) {
            return SmsConsentTier::WRITTEN;
        }

        if ($context !== null
            && in_array($context, self::MARKETING_CONTEXTS, true)
        ) {
            return SmsConsentTier::WRITTEN;
        }

        if ($slug !== null && in_array($slug, self::MARKETING_SLUGS, true)) {
            return SmsConsentTier::WRITTEN;
        }

        return $isSystemNotifier
            ? SmsConsentTier::EXPRESS
            : SmsConsentTier::WRITTEN;
    }
}

<?php
// src/Sending/SendKind.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending;

use TSSG\Works\Bootstrap\Access;

defined('ABSPATH') || exit;

/**
 * One kind of send (MAIL.md, Part 25, One way to send): a campaign, a
 * testimonial or survey request, Send Notifier on a record, Mail's
 * bulk send. Every send walks the same steps (the box, the picker for
 * a list, the email and text steps, the confirm), and a kind answers
 * only what is its own: who may send it, what it can go as and starts
 * as, what it says at first, and how it goes once confirmed.
 *
 * An app names its kinds in sends() and core keeps its own in
 * Sends::CORE, so core never names an app's class. A kind is static
 * through and through, as a seam class is elsewhere (AbstractTask,
 * ThreadAction): it is read by its class-string and never built.
 *
 * Unsent edits are kept in the person's own user meta by default
 * (decision 110, UnsentEdits). A kind whose subject holds what it
 * sends (a campaign) keeps them on the subject instead, by answering
 * keep(), kept() and forget() itself.
 */
abstract class SendKind
{
    /** The app's slug or 'core' or 'mail', a dot and a word: 'crm.campaign', 'core.notifier', 'mail.bulk'. */
    abstract public static function key(): string;

    /** The kind's name on screen. */
    abstract public static function label(): string;

    /** The Access::CAP_* that admits a person to the send. */
    public static function capability(): string
    {
        return Access::CAP_CORE;
    }

    /** The Access::FEATURE_* the send needs, or null for none. */
    public static function feature(): ?string
    {
        return null;
    }

    /** A SendAudience key for a picked list; null for one recipient from the subject. */
    public static function audience(): ?string
    {
        return null;
    }

    /**
     * How the picker lists this kind's people (MAIL.md, Part 25,
     * Picking who). emailed: only people the send can email, for a
     * kind that never goes as a text, so the picker's rows, filters
     * and search are about email alone (SendAudience::ONLY_EMAILED).
     * marketing: null for a kind whose answer is fixed, as every
     * campaign and request is marketing; else whether the picker's
     * switch This is a marketing email starts on, which leaves the
     * opted-out off the list while it is on
     * (SendAudience::ONLY_CONSENTED). plain: the kind whose rules a
     * row is read by while that switch is off.
     *
     * @return array{emailed: bool, marketing: ?bool, plain: string}
     */
    public static function picker(?object $subject, array $options): array
    {
        return ['emailed' => false, 'marketing' => null, 'plain' => static::key()];
    }

    /**
     * The kind whose rules the confirm reads each person by, so who
     * the send reaches and why: the kind's own. Mail's bulk send reads
     * an email its writer did not mark This is promotional as one email
     * to one client is (BulkMailSend), which reaches a client who opted
     * out of marketing email.
     */
    public static function rules(?object $subject, array $options): string
    {
        return static::key();
    }

    /**
     * The kind's options as it keeps them, from what the page posted:
     * Send Notifier names a notifier by one of its variants and keeps
     * it by its slug, so its unsent edits are found whichever variant
     * opened it. The default keeps them as posted.
     */
    public static function options(?object $subject, array $options): array
    {
        return $options;
    }

    /**
     * What the send can go as for this subject, and what the box starts
     * on. Sends::channels() takes away what the site cannot send, so a
     * kind answers what its subject supports.
     *
     * @return array{can: list<'email'|'text'>, start: list<'email'|'text'>}
     */
    abstract public static function channels(?object $subject, array $options): array;

    /** What the send says at first, its merge tags kept as tags. */
    abstract public static function fill(?object $subject, array $options, int $userId): SendContent;

    /** One recipient, for a kind with no audience. */
    public static function recipient(?object $subject, array $options): ?object
    {
        return null;
    }

    /**
     * What reaches the one recipient, for a kind with no audience, in
     * the audience's shape (SendAudience::reach()), keyed by the
     * recipient's id.
     *
     * @return array<int, array{name: string, email_why: ?string, text_why: ?string}>
     */
    public static function reach(?object $subject, array $options): array
    {
        return [];
    }

    /**
     * Which of the ids the page posted a picked list may hold, for a
     * kind whose people are fixed somewhere else: Mail's bulk send
     * keeps to the clients its draft's To names (BulkMailSend). The
     * default holds them all.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public static function held(?object $subject, array $options, array $ids): array
    {
        return $ids;
    }

    /**
     * The records a person's copy is rendered from, for its merge
     * tags: the objects MergeTags::buildContext() reads and any value
     * added beside them. The default is the recipient as the client.
     *
     * @return array{objects: array<string, object>, extra: array<string, string>}
     */
    public static function context(?object $subject, array $options, ?object $recipient): array
    {
        return ['objects' => $recipient !== null ? ['client' => $recipient] : [], 'extra' => []];
    }

    /** Whether the email is marketing, so its preview carries the unsubscribe line. */
    public static function marketing(?object $subject, array $options): bool
    {
        return false;
    }

    /** Whether the confirm offers a time beside Send. */
    public static function canSchedule(?object $subject, array $options): bool
    {
        return true;
    }

    /**
     * The confirm's soft notes on these people (previously sent, already
     * scheduled): said, never in the way. A note about one channel
     * counts only whoever the confirm gives it ($people), so a line
     * about email addresses says nothing of a client the email misses.
     *
     * @param list<int> $ids the people picked
     * @param array<int, list<string>> $people each person the confirm reaches => the channels it gives them
     * @return list<string>
     */
    public static function notes(?object $subject, array $ids, array $people = []): array
    {
        return [];
    }

    // -- Unsent edits

    /** Keeps what the person typed, so the same Send opens it again as it was left. */
    public static function keep(?object $subject, array $options, SendContent $content, int $userId): void
    {
        UnsentEdits::put($userId, UnsentEdits::key(static::key(), $subject, $options), $content->toArray());
    }

    /** What was kept for this send, or null for none. */
    public static function kept(?object $subject, array $options, int $userId): ?SendContent
    {
        $kept = UnsentEdits::get($userId, UnsentEdits::key(static::key(), $subject, $options));

        return $kept === null ? null : SendContent::fromArray($kept);
    }

    /** Start over, and the send gone: what was kept is dropped. */
    public static function forget(?object $subject, array $options, int $userId): void
    {
        UnsentEdits::drop($userId, UnsentEdits::key(static::key(), $subject, $options));
    }

    // -- Sending

    /**
     * Sends to the people as confirmed, now or at $request->when.
     *
     * @return array{ok: bool, message: string, queued: int, scheduled_for?: string}
     */
    abstract public static function send(SendRequest $request): array;
}

<?php
// src/Sending/Sends.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\SendAudience;
use TSSG\Works\Sending\Kinds\BulkMailSend;
use TSSG\Works\Sending\Kinds\NotifierSend;
use TSSG\Works\Service\MarketingScope;
use TSSG\Works\Service\MmsService;

/**
 * The kinds of send and the audiences a picked list is drawn from
 * (MAIL.md, Part 25, One way to send). Core keeps its own in CORE and
 * reads each app's sends() and sendAudiences() app by app, as
 * Mail\Parties reads its sources, so each keeps the app that named it
 * and SendHandler can ask whether the person was given that app. A
 * class an edition does not carry, or one of the wrong shape, is
 * passed over: the free build strips Mail's bulk send and every
 * audience, and the list still holds.
 *
 * What a person may send is asked here once for every step: the
 * kind's tier, its feature, the grant of the app that named it, and
 * the audience's. The subject's own row is the handler's to ask, as
 * it loads it.
 */
final class Sends
{
    /** Core's own kinds; Mail's bulk send is the paid build's. */
    private const CORE = [NotifierSend::class, BulkMailSend::class];

    /** @var array<string, array{class: class-string<SendKind>, app: string}>|null */
    private static ?array $kinds = null;

    /** @var array<string, array{audience: SendAudience, app: string}>|null */
    private static ?array $audiences = null;

    // -- The registry

    /** @return array<string, array{class: class-string<SendKind>, app: string}> by key */
    public static function kinds(): array
    {
        if (self::$kinds !== null) {
            return self::$kinds;
        }

        $named = array_map(static fn(string $class): array => ['', $class], self::CORE);

        foreach (Apps::all() as $slug => $app) {
            foreach ($app::sends() as $class) {
                $named[] = [(string) $slug, $class];
            }
        }

        self::$kinds = [];

        foreach ($named as [$app, $class]) {
            if (!is_string($class) || !class_exists($class) || !is_subclass_of($class, SendKind::class)) {
                continue;
            }

            $key = $class::key();

            if ($key !== '' && !isset(self::$kinds[$key])) {
                self::$kinds[$key] = ['class' => $class, 'app' => $app];
            }
        }

        return self::$kinds;
    }

    /** @return class-string<SendKind>|null */
    public static function kind(string $key): ?string
    {
        return self::kinds()[$key]['class'] ?? null;
    }

    /** @return array<string, array{audience: SendAudience, app: string}> by key */
    public static function audiences(): array
    {
        if (self::$audiences !== null) {
            return self::$audiences;
        }

        self::$audiences = [];

        foreach (Apps::all() as $slug => $app) {
            foreach ($app::sendAudiences() as $class) {
                if (!is_string($class) || !class_exists($class) || !is_subclass_of($class, SendAudience::class)) {
                    continue;
                }

                $audience = new $class();
                $key      = $audience->key();

                if ($key !== '' && !isset(self::$audiences[$key])) {
                    self::$audiences[$key] = ['audience' => $audience, 'app' => (string) $slug];
                }
            }
        }

        return self::$audiences;
    }

    public static function audience(string $key): ?SendAudience
    {
        return self::audiences()[$key]['audience'] ?? null;
    }

    // -- Who may send

    /**
     * Whether the person may send this kind at all: its tier, its
     * feature, the grant of the app that named it, and, for a picked
     * list, an audience they were given.
     */
    public static function allowed(string $key, ?int $userId = null): bool
    {
        $entry = self::kinds()[$key] ?? null;

        if ($entry === null) {
            return false;
        }

        $class   = $entry['class'];
        $userId ??= get_current_user_id();
        $feature = (string) $class::feature();

        if ($userId <= 0 || !user_can($userId, $class::capability())) {
            return false;
        }

        if ($feature !== '' && !Access::available($feature)) {
            return false;
        }

        if ($entry['app'] !== '' && !Access::hasApp($entry['app'], $userId)) {
            return false;
        }

        $audience = $class::audience();

        if ($audience === null) {
            return true;
        }

        $held = self::audiences()[$audience] ?? null;

        return $held !== null && ($held['app'] === '' || Access::hasApp($held['app'], $userId));
    }

    /**
     * Whether the build carries a send that goes to a picked list at
     * all, whoever asks: a campaign, a request, Mail's bulk send. The
     * free build carries none, so a page there says nothing of a list
     * (MAIL.md, decision 219).
     */
    public static function toLists(): bool
    {
        foreach (self::kinds() as $entry) {
            if ($entry['class']::audience() !== null) {
                return true;
            }
        }

        return false;
    }

    /** Whether the person may send any kind, so the send's sheets and scripts are on the page. */
    public static function offered(?int $userId = null): bool
    {
        foreach (array_keys(self::kinds()) as $key) {
            if (self::allowed($key, $userId)) {
                return true;
            }
        }

        return false;
    }

    // -- A picked list's filters

    /**
     * A list's filters as a page posted them, each kept to its own
     * shape: a date range to its from and to, each a day; anything
     * else to its text. A filter the audience does not name is left
     * out. SendHandler reads the picker's, and the email modal's
     * Client picker reads the same (Mail\Copies).
     *
     * @param array<string, mixed> $posted
     * @return array<string, string|array{from?: string, to?: string}>
     */
    public static function filtersOf(SendAudience $audience, array $posted): array
    {
        $filters = [];

        foreach ($audience->filters() as $name => $filter) {
            $value = $posted[$name] ?? null;

            if (($filter['type'] ?? '') === 'date_range') {
                $range = is_array($value) ? array_intersect_key($value, ['from' => 1, 'to' => 1]) : [];
                $range = array_filter(array_map('strval', $range), static fn(string $day): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1);

                if ($range !== []) {
                    $filters[$name] = $range;
                }

                continue;
            }

            if (is_scalar($value) && trim((string) $value) !== '') {
                $filters[$name] = trim((string) $value);
            }
        }

        return $filters;
    }

    /**
     * The filters as posted (filtersOf()), with the narrowings the
     * kind's picker asks for beside them (SendKind::picker()): only
     * people the send can email, and, while the picker's This is a
     * marketing email is on, only people who have not opted out of
     * marketing email. The page names neither; the server adds them.
     *
     * @param array<string, mixed> $posted
     * @return array<string, mixed>
     */
    public static function narrowed(SendAudience $audience, array $posted, bool $emailed, bool $consented): array
    {
        $filters = self::filtersOf($audience, $posted);

        if ($emailed) {
            $filters[SendAudience::ONLY_EMAILED] = true;
        }

        if ($consented) {
            $filters[SendAudience::ONLY_CONSENTED] = true;
        }

        return $filters;
    }

    // -- Channels

    /**
     * The kind's channels as the site can send them. A text is taken
     * away where the edition lacks texts or no provider is set up, and
     * the start keeps only what is left, so a box with one channel is
     * skipped.
     *
     * @param class-string<SendKind> $class
     * @return array{can: list<'email'|'text'>, start: list<'email'|'text'>}
     */
    public static function channels(string $class, ?object $subject, array $options): array
    {
        $answer = $class::channels($subject, $options);
        $can    = array_values(array_intersect(['email', 'text'], (array) ($answer['can'] ?? [])));

        if (!self::canText()) {
            $can = array_values(array_diff($can, ['text']));
        }

        $start = array_values(array_intersect($can, (array) ($answer['start'] ?? [])));

        if ($start === [] && $can !== []) {
            $start = [$can[0]];
        }

        return ['can' => $can, 'start' => $start];
    }

    /** Whether the site can send a text: carried, licensed, and a provider set up. */
    public static function canText(): bool
    {
        return Access::available(Access::FEATURE_SMS)
            && class_exists(MmsService::class)
            && MmsService::isConfigured();
    }

    /**
     * The queue's gate for a promotional send waiting for its time:
     * a person who opted out of marketing email after it was queued
     * is not sent it (ProcessMessageQueue::passGate()).
     */
    public static function stillConsented(object $recipient, array $context): bool
    {
        return MarketingScope::consented($recipient);
    }

    /** Clears what was read this request, for the smoke. */
    public static function reset(): void
    {
        self::$kinds     = null;
        self::$audiences = null;
    }
}

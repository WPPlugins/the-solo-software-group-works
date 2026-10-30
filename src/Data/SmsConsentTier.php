<?php
// src/Data/SmsConsentTier.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

/**
 * The three SMS consent tiers, and the one comparison that gates
 * every text.
 *
 * The law has two standards and which applies turns on what the
 * message says. Prior express consent covers informational and
 * transactional messages and can be given verbally. Prior express
 * written consent covers anything promotional and needs a signed
 * writing, a disclosure naming promotional messages, and a
 * statement that consent is not a condition of purchase. A
 * message mixing the two is treated wholly as promotional.
 *
 * The tiers are ordered and monotonic in the send direction:
 * written satisfies an express requirement, so a send is one rank
 * comparison rather than two flag reads. They are not monotonic
 * in the revoke direction, because someone can opt out of
 * promotions and still want their invoice, which is a downgrade
 * on one column rather than a second flag.
 */
final class SmsConsentTier
{
    public const NONE    = 'none';
    public const EXPRESS = 'express';
    public const WRITTEN = 'written';

    private const RANKS = [
        self::NONE    => 0,
        self::EXPRESS => 1,
        self::WRITTEN => 2,
    ];

    /**
     * Labels for the pill, the filters, and the export column.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::NONE    => __('No text consent', 'the-solo-software-group-works'),
            self::EXPRESS => __('Service texts', 'the-solo-software-group-works'),
            self::WRITTEN => __('Service and promo texts', 'the-solo-software-group-works'),
        ];
    }

    public static function label(?string $tier): string
    {
        return self::labels()[self::normalize($tier)];
    }

    /**
     * Coerce anything read off a record to a known tier. An
     * unrecognized value answers none, so a column that somehow
     * holds a stale or truncated string fails closed.
     */
    public static function normalize(?string $tier): string
    {
        $tier = strtolower(trim((string) $tier));

        return isset(self::RANKS[$tier]) ? $tier : self::NONE;
    }

    public static function rank(?string $tier): int
    {
        return self::RANKS[self::normalize($tier)];
    }

    /** Whether $held is enough to send something needing $required. */
    public static function satisfies(?string $held, ?string $required): bool
    {
        return self::rank($held) >= self::rank($required);
    }

    /**
     * The next tier to ask a record for, or null when there is
     * nothing left to ask. One rule, used by the consent panel,
     * the welcome email block, and the opt-in dispatcher, so an
     * ask can never target a tier the record already holds.
     */
    public static function next(?string $held): ?string
    {
        return match (self::normalize($held)) {
            self::NONE    => self::EXPRESS,
            self::EXPRESS => self::WRITTEN,
            default       => null,
        };
    }

    /** Tiers an opt-in link may be minted for. */
    public static function requestable(): array
    {
        return [self::EXPRESS, self::WRITTEN];
    }
}

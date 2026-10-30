<?php
// src/Service/ConsentRegion.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Which consent regime this install operates under.
 *
 * One setting governs both channels. It was called
 * marketing_consent_mode while it only decided whether a new
 * client started subscribed to email; it now also decides whether
 * SMS consent may be granted from a business attestation, and the
 * old name understated its reach.
 *
 * Under the GDPR and UK PECR consent must be freely given,
 * specific, informed, unambiguous and demonstrable. A business
 * attesting to its own verbal practice does not meet that bar, so
 * in either GDPR mode the attestation is absent rather than
 * disabled and every tier is reached by an act of the subscriber.
 *
 * Canada is deliberately pushed onto the GDPR path. CASL has
 * implied consent from an existing business relationship, which
 * maps more naturally to us, but it is time-limited to two years
 * and the penalties exceed the TCPA's. For a single-owner LLC the
 * extra protection is worth more than the convenience. This is a
 * risk decision, not a legal necessity.
 */
final class ConsentRegion
{
    public const US          = 'us';
    public const GDPR_AUTO   = 'gdpr_auto';
    public const GDPR_MANUAL = 'gdpr_manual';

    public static function mode(): string
    {
        return Settings::string(SettingKeys::CONSENT_REGION_MODE, self::US);
    }

    public static function isUs(): bool
    {
        return self::mode() === self::US;
    }

    public static function isGdpr(): bool
    {
        return !self::isUs();
    }

    /** Whether a new record starts subscribed to marketing email. */
    public static function marketingOptinDefault(): int
    {
        return self::isUs() ? 1 : 0;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return [
            self::US          => __('US (opt-out)', 'the-solo-software-group-works'),
            self::GDPR_AUTO   => __('GDPR (auto-request)', 'the-solo-software-group-works'),
            self::GDPR_MANUAL => __('GDPR (manual)', 'the-solo-software-group-works'),
        ];
    }
}

<?php
// src/Utils/ClientIp.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Resolves the visitor's IP address.
 *
 * One resolver for the whole plugin. Activity logs and webhook
 * audit rows used to disagree: one read REMOTE_ADDR, the other
 * preferred X-Forwarded-For, so the same visitor could be
 * recorded two different ways in the same request.
 *
 * REMOTE_ADDR is the only value a caller cannot set. Forwarded
 * headers are request headers, so trusting one by default lets
 * anyone write any address into an audit trail and step past any
 * per-IP limit by changing a header.
 *
 * But most WordPress sites sit behind something. A CDN, a managed
 * host's load balancer, a reverse proxy: any of them put their own
 * address in REMOTE_ADDR, and the visitor's real address only
 * survives in a header. Recording the edge is safe and useless.
 * Consent records are the main consumer here, and a datacentre
 * address is not evidence that a subscriber agreed to anything.
 *
 * So the site says what fronts it, and that answer decides which
 * header is trusted. The setting lives in System settings because
 * an administrator can reach it; a wp-config constant cannot be
 * the only way to configure a product sold to people who do not
 * edit wp-config. The constant still works as an override for
 * anyone who prefers config over database.
 *
 * Every mode that trusts a header verifies it first. Cloudflare
 * mode honours CF-Connecting-IP only when the connection arrives
 * from a published Cloudflare range. Proxy mode honours
 * X-Forwarded-For only when the connection arrives from an address
 * the administrator listed. Without those checks the header is
 * forgeable by anyone who can reach the origin directly, which is
 * most origins.
 *
 * A mode with nothing to verify against records REMOTE_ADDR: safe
 * and useless rather than wrong. status() exists so the settings
 * screen can say which of those is happening instead of leaving an
 * administrator to guess.
 */
final class ClientIp
{
    /** Trust nothing but the socket. */
    public const MODE_DIRECT = 'direct';

    /** CF-Connecting-IP, verified against Cloudflare ranges. */
    public const MODE_CLOUDFLARE = 'cloudflare';

    /** Leftmost X-Forwarded-For entry. */
    public const MODE_FORWARDED = 'forwarded';

    public const MODES = [
        self::MODE_DIRECT     => 'Nothing',
        self::MODE_CLOUDFLARE => 'Cloudflare',
        self::MODE_FORWARDED  => 'Another proxy',
    ];

    /**
     * Cloudflare's published edge ranges.
     *
     * https://www.cloudflare.com/ips/
     *
     * A stale list fails safe: an unrecognised edge means the
     * header is ignored and REMOTE_ADDR is recorded instead, which
     * is useless but never wrong. Refresh when Cloudflare
     * publishes a change.
     */
    private const CLOUDFLARE_V4 = [
        '173.245.48.0/20',  '103.21.244.0/22',  '103.22.200.0/22',
        '103.31.4.0/22',    '141.101.64.0/18',  '108.162.192.0/18',
        '190.93.240.0/20',  '188.114.96.0/20',  '197.234.240.0/22',
        '198.41.128.0/17',  '162.158.0.0/15',   '104.16.0.0/13',
        '104.24.0.0/14',    '172.64.0.0/13',    '131.0.72.0/22',
    ];

    private const CLOUDFLARE_V6 = [
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
        '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /**
     * The visitor's address, or null when nothing valid is present.
     */
    public static function get(): ?string
    {
        $mode = self::mode();

        if ($mode === self::MODE_CLOUDFLARE && self::fromCloudflareEdge()) {
            $candidate = self::header('HTTP_CF_CONNECTING_IP');

            if ($candidate !== null) {
                return $candidate;
            }
        }

        if ($mode === self::MODE_FORWARDED && self::fromTrustedProxy()) {
            $candidate = self::header('HTTP_X_FORWARDED_FOR');

            if ($candidate !== null) {
                return $candidate;
            }
        }

        return self::remoteAddr();
    }

    /**
     * Configured mode. The constant wins so a host can pin the
     * value outside the database.
     */
    public static function mode(): string
    {
        if (defined('TSSG_WORKS_PROXY_MODE')) {
            $pinned = (string) constant('TSSG_WORKS_PROXY_MODE');

            if (isset(self::MODES[$pinned])) {
                return $pinned;
            }
        }

        $stored = (string) Settings::get(
            SettingKeys::PROXY_MODE,
            self::MODE_DIRECT
        );

        return isset(self::MODES[$stored]) ? $stored : self::MODE_DIRECT;
    }

    /**
     * Administrator-listed proxy addresses, one CIDR or bare
     * address per line or comma separated. Empty when unset.
     *
     * @return array<int, string>
     */
    public static function trustedProxies(): array
    {
        $raw = trim((string) Settings::get(SettingKeys::PROXY_TRUSTED, ''));

        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[\s,]+/', $raw) ?: [];

        return array_values(array_filter(array_map('trim', $parts)));
    }

    /**
     * Whether this request arrived from a listed proxy.
     *
     * An empty list answers false, so proxy mode with nothing
     * configured ignores the header rather than trusting it. There
     * is no published range to fall back on the way Cloudflare has
     * one, so the administrator is the only source of truth.
     */
    private static function fromTrustedProxy(): bool
    {
        $remote = self::remoteAddr();

        if ($remote === null) {
            return false;
        }

        foreach (self::trustedProxies() as $entry) {
            $match = str_contains($entry, '/')
                ? self::inRange($remote, $entry)
                : $entry === $remote;

            if ($match) {
                return true;
            }
        }

        return false;
    }

    /**
     * What this request suggests sits in front of the site.
     *
     * Cloudflare is judged from the published ranges against
     * REMOTE_ADDR, which a caller cannot set, so a positive answer
     * is dependable.
     *
     * The proxy case is only claimed when REMOTE_ADDR is a private
     * or loopback address and a forwarded header is present. That
     * pairing means something on the same machine or network passed
     * the request along, which is how most managed hosting is put
     * together, and it cannot be an address from the public
     * internet. It also means the proxy to trust is the address
     * being looked at, so the list can be answered rather than left
     * for the operator to go and ask their host about.
     *
     * Anything else answers direct, which records the connecting
     * address and is the safe thing to be wrong about.
     *
     * @return array{mode: string, trusted: string}
     */
    public static function detect(): array
    {
        if (self::fromCloudflareEdge()) {
            return ['mode' => self::MODE_CLOUDFLARE, 'trusted' => ''];
        }

        $remote = self::remoteAddr();

        if (
            $remote !== null
            && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])
            && self::isPrivateAddress($remote)
        ) {
            return ['mode' => self::MODE_FORWARDED, 'trusted' => $remote];
        }

        return ['mode' => self::MODE_DIRECT, 'trusted' => ''];
    }

    /**
     * Record what this request suggests, once, on a site that has
     * never been told.
     *
     * Only ever writes into an unset value. An operator's answer is
     * theirs to change and never gets overwritten from a later
     * request, because the address on a consent record is evidence
     * and should reflect a setting somebody chose.
     */
    public static function seedDetected(): void
    {
        if ((string) Settings::get(SettingKeys::PROXY_MODE, '') !== '') {
            return;
        }

        $detected = self::detect();

        Settings::set(SettingKeys::PROXY_MODE, $detected['mode']);
        Settings::set(SettingKeys::PROXY_DETECTED, 1);

        if ($detected['trusted'] !== '') {
            Settings::set(SettingKeys::PROXY_TRUSTED, $detected['trusted']);
        }
    }

    /**
     * Whether the stored answer came from detection rather than
     * from somebody choosing it. Lets the wizard say so, and stops
     * saying so once the operator has picked for themselves.
     */
    public static function wasDetected(): bool
    {
        return (bool) Settings::get(SettingKeys::PROXY_DETECTED, false);
    }

    /**
     * Whether an address belongs to a private or reserved range,
     * meaning it cannot have come from the public internet.
     */
    private static function isPrivateAddress(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    /**
     * Status of each mode against what this request actually looks
     * like, keyed by mode. Every mode is answered so the settings
     * screen can render all three and show the picked one without
     * building copy in JS.
     *
     * Judged from the administrator's own request, which travels the
     * same path a visitor's would. An administrator reaching the
     * origin directly while visitors come through a CDN is the case
     * this reads pessimistically, so the wording suggests rather
     * than asserts.
     *
     * @return array<string, array{tone: string, message: string}>
     */
    public static function status(): array
    {
        $viaCloudflare = self::fromCloudflareEdge();
        $listed        = self::trustedProxies();
        $viaProxy      = self::fromTrustedProxy();
        $forwarded     = !empty($_SERVER['HTTP_X_FORWARDED_FOR']);

        return [
            self::MODE_DIRECT     => self::directStatus($viaCloudflare, $forwarded),
            self::MODE_CLOUDFLARE => self::cloudflareStatus($viaCloudflare),
            self::MODE_FORWARDED  => self::forwardedStatus($listed, $viaProxy),
        ];
    }

    /** @return array{tone: string, message: string} */
    private static function directStatus(bool $viaCloudflare, bool $forwarded): array
    {
        if ($viaCloudflare) {
            return [
                'tone'    => 'warning',
                'message' => 'This page came through Cloudflare, so something '
                    . 'does sit in front of this site. Leave this on Nothing '
                    . 'and every record will save Cloudflare instead of the '
                    . 'visitor. Choose Cloudflare above.',
            ];
        }

        if ($forwarded) {
            return [
                'tone'    => 'warning',
                'message' => 'This page arrived with a header suggesting '
                    . 'something forwards traffic to this site. If that is '
                    . 'your host, pick the matching option above so records '
                    . 'save the visitor rather than the forwarder.',
            ];
        }

        return [
            'tone'    => 'info',
            'message' => 'Records save the address each visit came from. '
                . 'This is correct when visitors reach the site directly.',
        ];
    }

    /** @return array{tone: string, message: string} */
    private static function cloudflareStatus(bool $viaCloudflare): array
    {
        if ($viaCloudflare) {
            return [
                'tone'    => 'info',
                'message' => 'Confirmed. This page came through Cloudflare '
                    . 'and records will save the visitor address.',
            ];
        }

        return [
            'tone'    => 'warning',
            'message' => 'This page did not come through Cloudflare. That is '
                . 'normal if you reach wp-admin directly while visitors do '
                . 'not. If nothing fronts this site at all, records will save '
                . 'whoever connected instead of the visitor.',
        ];
    }

    /**
     * @param  array<int, string> $listed
     * @return array{tone: string, message: string}
     */
    private static function forwardedStatus(array $listed, bool $viaProxy): array
    {
        if ($listed === []) {
            return [
                'tone'    => 'warning',
                'message' => 'Add your proxy addresses below. Until one of '
                    . 'them matches, records save the address that connected '
                    . 'rather than the visitor, because an unlisted forwarder '
                    . 'can claim to be anyone.',
            ];
        }

        if ($viaProxy) {
            return [
                'tone'    => 'info',
                'message' => 'Confirmed. This page came through a listed '
                    . 'address and records will save the visitor address.',
            ];
        }

        return [
            'tone'    => 'warning',
            'message' => 'This page did not come through any address listed '
                . 'below. That is normal if you reach wp-admin directly. '
                . 'Otherwise check the list against your host.',
        ];
    }

    /**
     * Whether this request actually arrived from a Cloudflare edge.
     */
    private static function fromCloudflareEdge(): bool
    {
        $remote = self::remoteAddr();

        if ($remote === null) {
            return false;
        }

        $ranges = str_contains($remote, ':')
            ? self::CLOUDFLARE_V6
            : self::CLOUDFLARE_V4;

        foreach ($ranges as $range) {
            if (self::inRange($remote, $range)) {
                return true;
            }
        }

        return false;
    }

    /**
     * First valid address in a header, or null.
     *
     * The leftmost entry is the client as the nearest proxy saw it.
     * Anything further left was supplied by the caller.
     */
    private static function header(string $key): ?string
    {
        if (empty($_SERVER[$key])) {
            return null;
        }

        $raw   = sanitize_text_field(wp_unslash($_SERVER[$key]));
        $first = trim(explode(',', $raw, 2)[0]);

        return ($first !== '' && filter_var($first, FILTER_VALIDATE_IP))
            ? $first
            : null;
    }

    private static function remoteAddr(): ?string
    {
        $remote = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));

        return ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP))
            ? $remote
            : null;
    }

    /**
     * CIDR membership for v4 and v6.
     */
    private static function inRange(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $cidr, 2), 2, null);

        $ipBin     = @inet_pton($ip);
        $subnetBin = @inet_pton((string) $subnet);

        if ($ipBin === false || $subnetBin === false) {
            return false;
        }

        if (strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $bits = (int) $bits;
        $full = intdiv($bits, 8);
        $rest = $bits % 8;

        if ($full > 0 && strncmp($ipBin, $subnetBin, $full) !== 0) {
            return false;
        }

        if ($rest === 0) {
            return true;
        }

        $mask = chr(0xFF << (8 - $rest) & 0xFF);

        return (($ipBin[$full] & $mask) === ($subnetBin[$full] & $mask));
    }
}

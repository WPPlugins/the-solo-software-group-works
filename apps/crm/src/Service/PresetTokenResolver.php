<?php
// src/Service/PresetTokenResolver.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Service as ServiceModel;
use TSSG\Works\Utils\FormatUtils;

/**
 * Resolve preset title template tokens against a record.
 *
 * Supported tokens (v1):
 *   {client_name}    - client display name
 *   {today}          - current date per settings format
 *   {month}          - current month name
 *   {year}           - current year
 *   {service_title}  - linked service title (service-linked records)
 *
 * Atomic resolution. When any token cannot resolve against
 * the record's current state, the whole resolve defers
 * (returns null). Callers use null as the signal to leave
 * the title blank and wait for the model's autosave hook
 * to try again once more context is available (e.g. client
 * selected later).
 */
final class PresetTokenResolver
{
    /** Tokens this resolver knows how to fill. */
    private const KNOWN_TOKENS = [
        '{client_name}',
        '{today}',
        '{month}',
        '{year}',
        '{service_title}',
    ];

    /**
     * Resolve all tokens in a template against a record.
     *
     * @param string        $template Raw template string with tokens
     * @param AbstractModel $record   Target proposal/job/invoice
     * @return string|null Fully resolved title, or null if any
     *                     token cannot resolve yet
     */
    public static function resolve(string $template, AbstractModel $record): ?string
    {
        if ($template === '') {
            return null;
        }

        // A token this resolver does not recognize (a typo like
        // {client}) can never resolve, and baking it into a title
        // as a literal reads like a bug to the user. Defer instead,
        // so the record falls back to its default title.
        if (self::hasUnknownToken($template)) {
            return null;
        }

        $out        = $template;
        $unresolved = false;

        // Client-bound token -- defers until client_id is set
        if (str_contains($out, '{client_name}')) {
            $name = self::resolveClientName($record);
            if ($name === null) {
                $unresolved = true;
            } else {
                $out = str_replace('{client_name}', $name, $out);
            }
        }

        // Time-bound tokens -- always resolvable
        if (str_contains($out, '{today}')) {
            $out = str_replace(
                '{today}',
                FormatUtils::date(current_time('Y-m-d')),
                $out
            );
        }

        if (str_contains($out, '{month}')) {
            $out = str_replace(
                '{month}',
                date_i18n('F', (int) current_time('timestamp')),
                $out
            );
        }

        if (str_contains($out, '{year}')) {
            $out = str_replace(
                '{year}',
                date_i18n('Y', (int) current_time('timestamp')),
                $out
            );
        }

        // Service-link token -- defers for invoices until service_id is set
        if (str_contains($out, '{service_title}')) {
            $title = self::resolveServiceTitle($record);
            if ($title === null) {
                $unresolved = true;
            } else {
                $out = str_replace('{service_title}', $title, $out);
            }
        }

        return $unresolved ? null : $out;
    }

    /**
     * Whether the template carries a brace token outside the
     * supported list.
     */
    private static function hasUnknownToken(string $template): bool
    {
        $stripped = str_replace(self::KNOWN_TOKENS, '', $template);

        return (bool) preg_match('/\{[A-Za-z0-9_]+\}/', $stripped);
    }

    /**
     * Client name from the record's client_id.
     * Returns null if unresolved.
     */
    private static function resolveClientName(AbstractModel $record): ?string
    {
        $cid = (int) ($record->client_id ?? 0);
        if (!$cid) {
            return null;
        }

        $client = AbstractClient::resolveById($cid);
        if (!$client) {
            return null;
        }

        $name = trim((string) ($client->title ?? ''));
        return $name === '' ? null : $name;
    }

    /**
     * Linked service title for service-linked records.
     * Only meaningful on invoices that point at a service.
     */
    private static function resolveServiceTitle(AbstractModel $record): ?string
    {
        $sid = (int) ($record->service_id ?? 0);
        if (!$sid) {
            return null;
        }

        $service = ServiceModel::find($sid);
        if (!$service) {
            return null;
        }

        $title = trim((string) ($service->title ?? ''));
        return $title === '' ? null : $title;
    }
}

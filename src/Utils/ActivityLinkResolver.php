<?php
// src/Utils/ActivityLinkResolver.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractProposal;

/**
 * Resolves admin URLs for linkable entities in activity logs.
 *
 * Core types (client, proposal, job, invoice, receipt,
 * meeting, testimonial) are built in. Future modules register
 * via register() from their own init.
 *
 * Used by ActivityLog::linkedDescription() to wrap entity
 * labels in anchor tags when rendering in wp-admin.
 */
class ActivityLinkResolver
{
    /** @var array<string, callable(int, array): string> */
    private static array $extended = [];

    /**
     * Resolve an admin URL for a linkable entity.
     *
     * @param string $type Entity type key (client, proposal, etc.)
     * @param int    $id   Entity ID
     * @param array  $ctx  Type-specific context for URL building
     * @return string|null Admin URL or null if type unknown
     */
    public static function resolve(string $type, int $id, array $ctx = []): ?string
    {
        return match ($type) {
            'client'      => self::clientUrl($id, $ctx),
            'proposal'    => self::proposalUrl($id, $ctx),
            'job'         => self::jobUrl($id, $ctx),
            'invoice'     => self::invoiceUrl($id, $ctx),
            'receipt'     => self::receiptUrl($id, $ctx),
            'meeting'     => self::meetingUrl($id, $ctx),
            'testimonial' => self::testimonialUrl($id, $ctx),
            default       => self::resolveExtended($type, $id, $ctx),
        };
    }

    /**
     * Register a resolver for a new entity type.
     *
     * Called by future modules at their own init time.
     * Example: ActivityLinkResolver::register('subscription', fn($id, $ctx) => admin_url(...));
     */
    public static function register(string $type, callable $resolver): void
    {
        self::$extended[$type] = $resolver;
    }

    // -- Core resolvers

    private static function clientUrl(int $id, array $ctx): string
    {
        $type = $ctx['client_type'] ?? 'residential';
        return admin_url('admin.php?page=tssg-client-' . $type . '&id=' . $id);
    }

    private static function proposalUrl(int $id, array $ctx): string
    {
        $type = $ctx['proposal_type'] ?? 'quote';
        return admin_url(
            'admin.php?page=' . AbstractProposal::slugForType($type) . '&id=' . $id
        );
    }
    
    private static function jobUrl(int $id, array $ctx): string
    {
        $type = $ctx['job_type'] ?? 'project';
        return admin_url('admin.php?page=tssg-job-' . $type . '&id=' . $id);
    }

    private static function invoiceUrl(int $id, array $ctx): string
    {
        return admin_url('admin.php?page=tssg-invoice-edit&id=' . $id);
    }

    private static function testimonialUrl(int $id, array $ctx): string
    {
        return admin_url('admin.php?page=tssg-testimonial-edit&id=' . $id);
    }

    /**
     * Meeting links open the response modal on the client edit
     * page via the meeting_respond param. Requires client_id in
     * ctx; without it there is no page to land on.
     */
    private static function meetingUrl(int $id, array $ctx): ?string
    {
        $clientId = (int) ($ctx['client_id'] ?? 0);

        if (!$clientId) {
            return null;
        }

        $type = $ctx['client_type'] ?? 'residential';

        return admin_url(
            'admin.php?page=tssg-client-' . $type
            . '&id=' . $clientId
            . '&meeting_respond=' . $id
        );
    }

    /**
     * Receipt links go to the public receipt page.
     * The URL is passed in ctx['url'] since it requires
     * the public_token which isn't derivable from just the ID.
     */
    private static function receiptUrl(int $id, array $ctx): ?string
    {
        return $ctx['url'] ?? null;
    }

    // -- Extended resolver lookup

    private static function resolveExtended(string $type, int $id, array $ctx): ?string
    {
        if (!isset(self::$extended[$type])) {
            return null;
        }

        return call_user_func(self::$extended[$type], $id, $ctx);
    }
}

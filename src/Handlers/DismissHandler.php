<?php
// src/Handlers/DismissHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\DismissibleRegistry;

/**
 * Persists user dismissals for banners, tooltips, and
 * modal warning checkboxes. Keys are validated against
 * the DismissibleRegistry whitelist.
 */
final class DismissHandler extends AbstractAjaxHandler
{

    protected static function nonceAction(): string
    {
        return 'tssg_dismiss';
    }

    protected static function actions(): array
    {
        return ['tssg_dismiss' => 'handle'];
    }

    public static function handle(): array
    {
        $key = self::optionalKey('key');

        if ($key === '' || !DismissibleRegistry::isRegistered($key)) {
            throw new AjaxException('Unknown dismissible key.');
        }

        DismissibleRegistry::dismiss($key);

        return ['dismissed' => $key];
    }
}

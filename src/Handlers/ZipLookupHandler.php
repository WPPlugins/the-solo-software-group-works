<?php
// src/Handlers/ZipLookupHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Data\ZipData;

/**
 * Resolves a US ZIP code to city + state. Called by
 * input-format.js after a postal field blurs with a
 * 5-digit value to silently autofill empty city/state.
 */
final class ZipLookupHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_zip_lookup';
    }

    protected static function actions(): array
    {
        return ['tssg_zip_lookup' => 'handle'];
    }

    public static function handle(): array
    {
        $zip = self::optionalString('zip');

        if (!preg_match('/^\d{5}$/', $zip)) {
            throw new AjaxException('Invalid ZIP format.');
        }

        $data = ZipData::lookup($zip);

        if (!$data) {
            throw new AjaxException('ZIP not found.');
        }

        return $data;
    }
}

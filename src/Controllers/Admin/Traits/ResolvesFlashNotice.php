<?php
// src/Controllers/Admin/Traits/ResolvesFlashNotice.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Service\FlashNotices;

/**
 * Pulls a pending one-shot notice for the current admin.
 *
 * Used by controllers that are the landing page of a redirect
 * after a bulk send or similar action. Reading clears it, so a
 * refresh does not show it twice.
 *
 * Returns the raw payload; templates/admin/partials/flash-notice
 * owns how it renders.
 */
trait ResolvesFlashNotice
{
    protected function resolveFlashNotice(): array
    {
        return FlashNotices::pull();
    }
}

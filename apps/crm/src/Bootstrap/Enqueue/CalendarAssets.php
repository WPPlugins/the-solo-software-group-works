<?php
// src/Bootstrap/Enqueue/CalendarAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Crm\Handlers\FieldActionHandler;
use TSSG\Works\Crm\Handlers\ServiceLogHandler;

/**
 * What the CRM adds to the calendar, on its page and on the
 * dashboard whose first block is the calendar widget, loaded by
 * CrmApp::enqueue() after core's calendar assets: the visit layer
 * (the schedule and move modals, the visit sheet's Create log
 * button) and the visit sheet's field actions panel. Both are
 * paid; the free build strips them along with their handlers.
 */
final class CalendarAssets
{
    public static function load(): void
    {
        // The schedule and move modals, and the visit sheet's Create
        // log button. The visit and log handlers are paid, and the
        // free build strips them along with this script.
        if (class_exists(ServiceLogHandler::class)) {
            AssetConfig::script(
                'tssg-calendar-visit', 'calendar-visit.js',
                ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal',
                 'tssg-modal-swipe', 'tssg-validation', 'tssg-searchable-select',
                 'tssg-calendar'], root: 'crm'
            );
        }

        // The visit sheet's field actions panel: payments, the
        // in-person signature pad, Bill this visit and quote
        // requests. Paid, stripped with its handler.
        if (class_exists(FieldActionHandler::class)) {
            AssetConfig::style(
                'tssg-signature-pad', 'signature-pad.css',
                ['tssg-components'], 'shared'
            );
            AssetConfig::script(
                'tssg-signature-pad', 'signature-pad.js',
                [], 'shared'
            );
            AssetConfig::script(
                'tssg-field-actions', 'field-actions.js',
                ['jquery', 'tssg-ajax-core', 'tssg-signature-pad', 'tssg-file-core'], root: 'crm'
            );
        }
    }
}

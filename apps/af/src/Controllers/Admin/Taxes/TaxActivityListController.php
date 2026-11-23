<?php
// src/Controllers/Admin/Taxes/TaxActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Taxes;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\TaxActivityLog;
use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;

/**
 * The Taxes activity page (modules/taxes.md 4 and 8), reached from
 * the Activity pill on the Taxes page: every agency created, edited,
 * archived or restored, every rate created, renamed, made the default,
 * archived or restored, every part added, changed, ended or removed,
 * every period filed, paid, reopened and every payment undone, and
 * each run of Assign, on the shared activity list (the
 * tssg-accounting-activity pattern). What a payment posted to the
 * books stays on the Accounting activity page against its entry, and
 * a 1099 export is on each exported vendor's own trail.
 */
class TaxActivityListController extends AbstractActivityListController
{
    public const SLUG = 'tssg-tax-activity';

    protected function activityModelClass(): string
    {
        return TaxActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Taxes Activity';
    }

    protected function activityMenuSlug(): string
    {
        return self::SLUG;
    }

    protected function backSlug(): string
    {
        return TaxesController::SLUG;
    }

    protected function backLabel(): string
    {
        return 'Taxes';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of the Taxes module: agencies and rates added, changed, archived or'
            . ' restored, each percentage that changed and the day it did, each period filed, paid or'
            . ' reopened, and each run of Assign. What a payment posted to the books is on the'
            . ' Accounting activity page.';
    }
}

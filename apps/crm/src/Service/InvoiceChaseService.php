<?php
// src/Service/InvoiceChaseService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Model\ImportLink;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The hold on an invoice's reminders and late fees (INVOICES.md,
 * Reminders held). An invoice brought in from another product is
 * owed from before Works, and the business has not said it wants
 * that client chased: the move holds every invoice it makes, and a
 * held invoice schedules no reminder, sends none that was queued and
 * takes no late fee (Invoice::isChaseHeld() is read in each of those
 * places). Releasing is the one action; nothing puts a hold back.
 *
 * A release saves the invoice, so its reminders are scheduled from
 * that moment by the rule every invoice follows. The release of a
 * whole run passes over an invoice whose client holds a credit that
 * has not been used: a reminder would ask that client for more than
 * the old books said they owe. The invoice's own notice still
 * releases it, since the person is then looking at it.
 */
final class InvoiceChaseService
{
    /** The list an invoice the move made is recorded under, and the one its credits are. */
    private const LIST_INVOICES = 'invoices';
    private const LIST_CREDITS  = 'credits';

    /** The statuses a reminder or a late fee goes to (InvoiceService::stillUnpaid()). */
    private const CHASED = [Invoice::STATUS_SENT, Invoice::STATUS_VIEWED, Invoice::STATUS_PARTIAL];

    /**
     * Whether a hold is holding anything back: the invoice is held
     * and is one a reminder or a late fee would otherwise go to. One
     * that was since paid or cancelled has nothing to turn on, so its
     * page shows no notice and a run's button does not count it.
     */
    public static function holds(Invoice $invoice): bool
    {
        return $invoice->isChaseHeld() && in_array((string) $invoice->status, self::CHASED, true);
    }

    /** Turn reminders and late fees on for one invoice; false when it was not held or the save failed. */
    public static function release(Invoice $invoice): bool
    {
        if (!$invoice->isChaseHeld()) {
            return false;
        }

        $invoice->chase_held = 0;

        if (!$invoice->save()) {
            return false;
        }

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_CHASE_RELEASED,
            'Reminders and late fees turned on by ' . (UserSettings::displayName() ?: 'an admin'),
            ['links' => InvoiceService::invoiceAndClientLinks($invoice, InvoiceService::resolveClient($invoice->client_id))]
        );

        return true;
    }

    /**
     * Turn them on for every invoice of a run that is still held and
     * whose client holds no unused credit.
     *
     * @return array{released: int, kept: list<Invoice>} how many were turned on, and the ones passed over
     */
    public static function releaseRun(string $runToken): array
    {
        $released = 0;
        $kept     = [];

        foreach (self::heldOfRun($runToken) as $invoice) {
            if (self::unusedCredit((int) $invoice->client_id) > 0.004) {
                $kept[] = $invoice;
                continue;
            }

            $released += self::release($invoice) ? 1 : 0;
        }

        return ['released' => $released, 'kept' => $kept];
    }

    /**
     * The invoices a run brought in, or met again, whose hold still
     * holds something back.
     *
     * @return list<Invoice>
     */
    public static function heldOfRun(string $runToken): array
    {
        $held = [];

        foreach (ImportLinks::ofRun($runToken, self::LIST_INVOICES) as $link) {
            $invoice = $link->isLeft() ? null : $link->target();

            if ($invoice instanceof Invoice && !$invoice->isDeleted() && self::holds($invoice)) {
                $held[] = $invoice;
            }
        }

        return $held;
    }

    /**
     * What a client holds in credit that has not been used: their
     * available credit notes, and the credits a move found for them
     * that this site could not hold (a link left out as unavailable,
     * its amount in what the link carries). A credit a person chose
     * to leave out counts for nothing: they said it does not stand.
     */
    public static function unusedCredit(int $clientId): float
    {
        if ($clientId <= 0) {
            return 0.0;
        }

        $sum    = CreditNote::sumAvailable($clientId);
        $client = AbstractClient::resolveById($clientId);

        foreach ($client ? ImportLinks::forRecord($client) : [] as $link) {
            $carried = $link->carried();

            if ((string) $link->list === self::LIST_CREDITS
                && $link->isLeft()
                && ($carried['why'] ?? '') === ImportLink::LEFT_UNAVAILABLE
            ) {
                $sum += abs((float) ($carried['amount'] ?? 0));
            }
        }

        return round($sum, 2);
    }

    /**
     * The sentence a held invoice's notice adds where its client holds
     * a credit that has not been used, '' where they hold none.
     */
    public static function creditLine(Invoice $invoice): string
    {
        $credit = self::unusedCredit((int) $invoice->client_id);
        if ($credit < 0.005) {
            return '';
        }

        $client = AbstractClient::resolveById((int) $invoice->client_id);

        return ($client?->title ?? 'This client') . ' holds a credit of '
            . FormatUtils::currency($credit, $invoice->effectiveCurrency()) . '.';
    }
}

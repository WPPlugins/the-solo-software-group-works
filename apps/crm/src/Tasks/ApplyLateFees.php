<?php
// src/Tasks/ApplyLateFees.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Tasks\AbstractTask;

/**
 * Daily late fee application on overdue invoices.
 * Supports flat or percentage fees, optional cap,
 * and 30-day recurring interval.
 *
 * A late fee line carries line_kind late_fee and starts not taxable:
 * a finance charge, not a sale (CRM_V2.md, section 11). The task
 * knows its own lines by that kind, never by their title, and so
 * does Books when it posts one; a person may switch a line to
 * taxable where the state taxes late fees.
 */
class ApplyLateFees extends AbstractTask
{
    protected static function hook(): string
    {
        return 'tssg_apply_late_fees';
    }

    protected static function handle(): void
    {
        $type = Settings::string(SettingKeys::LATE_FEE_TYPE, 'none');
        if ($type === 'none') {
            return;
        }
      
        $amount = (float) Settings::get(SettingKeys::LATE_FEE_AMOUNT, 0);
        $graceDays = (int) Settings::get(SettingKeys::LATE_FEE_GRACE_DAYS, 0);
        $recurring = (bool) Settings::get(SettingKeys::LATE_FEE_RECURRING, false);
        $cap = Settings::get(SettingKeys::LATE_FEE_CAP);
        $hasCap = $cap !== null && $cap !== '' && (float) $cap > 0;
        $capAmount = $hasCap ? (float) $cap : PHP_FLOAT_MAX;

        if ($amount <= 0) {
            return;
        }

        $repo = new InvoiceRepository();
        $overdue = self::findOverdueInvoices($repo, $graceDays);
        $applied = 0;

        foreach ($overdue as $invoice) {
            if (!$recurring && $invoice->last_late_fee_at) {
                continue;
            }
            if ($recurring && $invoice->last_late_fee_at) {
                if (self::daysBetween($invoice->last_late_fee_at, current_time('mysql')) < 30) {
                    continue;
                }
            }

            $feeAmount = self::calculateFee($type, $amount, $invoice);
            if ($feeAmount <= 0) {
                continue;
            }

            if ($hasCap) {
                $roomUnderCap = $capAmount - self::sumExistingLateFees($invoice->id);
                if ($roomUnderCap <= 0) {
                    continue;
                }
                $feeAmount = min($feeAmount, $roomUnderCap);
            }

            // The line, the totals it changes and the stamp that says a
            // fee was applied land together or not at all. Written one
            // after another, a run that stopped between the line and the
            // stamp left a fee with no stamp, and the next run added it
            // again (review of 20 November 2026). One invoice that fails
            // is logged and the rest are still charged.
            try {
                Transaction::run(static function () use ($invoice, $feeAmount): void {
                    self::addLateFeeLineItem($invoice, $feeAmount);
                    InvoiceService::recomputeTotals($invoice);

                    $invoice->last_late_fee_at = current_time('mysql');
                    if (!$invoice->save()) {
                        throw new \RuntimeException('the stamp could not be saved');
                    }
                });
            } catch (\Throwable $e) {
                static::log('Late fee not applied to invoice ' . (int) $invoice->id . ': ' . $e->getMessage());
                continue;
            }

            $invoice = Invoice::find($invoice->id);
            $client = InvoiceService::resolveClient($invoice->client_id);
            $daysLate = self::daysOverdue($invoice);

            ActivityLog::recordAdmin($invoice, InvoiceActivityLog::ACTION_LATE_FEE_APPLIED,
                'Late fee of ' . FormatUtils::currency($feeAmount) . " applied ({$daysLate} days overdue)", [
                    'links' => InvoiceService::invoiceAndClientLinks($invoice, $client),
                ]
            );

            $applied++;
        }

        if ($applied > 0) {
            static::log("Applied late fees to {$applied} invoices");
        }
    }

    /** @return Invoice[] */
    private static function findOverdueInvoices(InvoiceRepository $repo, int $graceDays): array
    {
        $cutoff = gmdate('Y-m-d', strtotime("-{$graceDays} days", strtotime(current_time('Y-m-d'))));

        return $repo->execute(
            $repo->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->where('due_date IS NOT NULL')
                ->filter('due_date', $cutoff, '<')
                ->where("status IN ('sent','viewed','partial')")
                // An invoice brought in from another product takes no
                // late fee until a person turns them on for it.
                ->filter('chase_held', 0)
                // A balance a later invoice carries is late there, not
                // here (Invoice::settledByCarry()).
                ->where('NOT (carried_into_id IS NOT NULL AND balance_due <= 0.004)')
                ->sortBy('due_date', 'ASC')
        );
    }

    private static function calculateFee(string $type, float $configAmount, Invoice $invoice): float
    {
        if ($type === 'percentage') {
            return round((float) ($invoice->total ?? 0) * ($configAmount / 100), 2);
        }
        return round($configAmount, 2);
    }

    private static function sumExistingLateFees(int $invoiceId): float
    {
        $items = (new InvoiceLineItemRepository())->findByInvoice($invoiceId);
        $sum = 0.0;
        foreach ($items as $item) {
            if ($item->isLateFee()) {
                $sum += (float) ($item->amount ?? 0);
            }
        }
        return round($sum, 2);
    }

    private static function addLateFeeLineItem(Invoice $invoice, float $amount): void
    {
        $items = (new InvoiceLineItemRepository())->findByInvoice($invoice->id);
        $maxSort = 0;
        foreach ($items as $item) {
            $maxSort = max($maxSort, (int) ($item->sort_order ?? 0));
        }

        $lineItem = new InvoiceLineItem();
        $lineItem->invoice_id = $invoice->id;
        $lineItem->title = 'Late Fee';
        $lineItem->description = self::daysOverdue($invoice) . ' days past due';
        $lineItem->amount = $amount;
        $lineItem->sort_order = $maxSort + 1;
        $lineItem->visible = 1;
        $lineItem->line_kind = InvoiceLineItem::KIND_LATE_FEE;
        $lineItem->taxable = 0;

        if (!$lineItem->save()) {
            throw new \RuntimeException('the late fee line could not be saved');
        }
    }

    private static function daysOverdue(Invoice $invoice): int
    {
        if (!$invoice->due_date) {
            return 0;
        }
        return max(0, (int) floor((strtotime(current_time('Y-m-d')) - strtotime($invoice->due_date)) / 86400));
    }

    private static function daysBetween(string $from, string $to): int
    {
        return max(0, (int) floor((strtotime($to) - strtotime($from)) / 86400));
    }
}

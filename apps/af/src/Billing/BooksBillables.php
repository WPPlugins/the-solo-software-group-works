<?php
// src/Billing/BooksBillables.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillLine;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Repository\BillLineRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\MileageTripRepository;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\Billables;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Events\Billing\BillableLine;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Utils\Money;

/**
 * Books' side of the Billables contract (modules/expenses.md 5,
 * Billables; ARCHITECTURE.md, Billables), reached by the CRM's
 * invoice editor through Apps::provider(Billables::class) and
 * declared by AfApp::provides(). unbilled() answers a BillableLine
 * for every billable expense, bill line and trip of a client, or of
 * one job, that no invoice line has taken yet: the id typed by its
 * record ('expense:31', 'bill_line:12', 'mileage_trip:7'), a
 * description, the price (the cost plus the record's markup through
 * Money::percent(); a trip's amount as it stands), the date and the
 * job. The description and the price are all that cross. markBilled()
 * stamps the invoice line on each record, which locks its billing
 * fields and its trash with "Billed on INV-000042"; release() clears
 * the stamp when the line is deleted or its invoice voided. The
 * invoice is named through the billing source's snapshot of the line
 * (BillingSource::SOURCE_INVOICE_LINE), "an invoice" where the source
 * cannot say.
 */
final class BooksBillables implements Billables
{
    public const KIND_EXPENSE   = 'expense';
    public const KIND_BILL_LINE = 'bill_line';
    public const KIND_TRIP      = 'mileage_trip';

    /** The Expenses and Mileage tabs' billing filter (modules/expenses.md 4). */
    public const FILTER_OPTIONS = [
        'unbilled' => 'Billable, not yet invoiced',
        'billed'   => 'Invoiced',
    ];

    /** @var array<int, array{reference: string, url: string}> the invoice behind a line, once per request */
    private static array $invoices = [];

    // -- Billables

    public function unbilled(int $clientId, ?int $jobId = null): array
    {
        if ($clientId <= 0) {
            return [];
        }

        $jobId = $jobId !== null && $jobId > 0 ? $jobId : null;
        $lines = [];

        foreach ((new ExpenseRepository())->findUnbilled($clientId, $jobId) as $expense) {
            $lines[] = $this->expenseLine($expense);
        }
        foreach ((new BillLineRepository())->findUnbilled($clientId, $jobId) as $line) {
            $billable = $this->billLine($line);
            if ($billable !== null) {
                $lines[] = $billable;
            }
        }
        foreach ((new MileageTripRepository())->findUnbilled($clientId, $jobId) as $trip) {
            $lines[] = $this->tripLine($trip);
        }

        usort($lines, static fn(BillableLine $a, BillableLine $b): int => [$a->date, $a->id] <=> [$b->date, $b->id]);

        return $lines;
    }

    public function markBilled(array $billableIds, int $invoiceLineId): void
    {
        if ($invoiceLineId <= 0) {
            return;
        }

        $named = self::reference($invoiceLineId);
        $on    = $named !== '' ? 'on ' . $named : 'on an invoice';

        foreach ($this->parse($billableIds) as [$kind, $id]) {
            $record = $this->find($kind, $id);
            if ($record === null || (int) ($record->billed_line_ref ?? 0) > 0 || empty($record->billable)) {
                continue;
            }

            if ($this->repositoryFor($kind)->markBilled([$id], $invoiceLineId) < 1) {
                continue;
            }

            $this->log($record, ExpenseActivityLog::ACTION_BILLED, 'Billed ' . $on, ['invoice_line_ref' => $invoiceLineId]);
        }
    }

    public function release(int $invoiceLineId): void
    {
        if ($invoiceLineId <= 0) {
            return;
        }

        $named = self::reference($invoiceLineId);
        $from  = $named !== '' ? 'from ' . $named : 'from its invoice';

        foreach ([self::KIND_EXPENSE, self::KIND_BILL_LINE, self::KIND_TRIP] as $kind) {
            $repository = $this->repositoryFor($kind);
            $records    = $repository->findBilledOn($invoiceLineId);

            if ($records === [] || $repository->releaseBilled($invoiceLineId) < 1) {
                continue;
            }

            foreach ($records as $record) {
                $this->log($record, ExpenseActivityLog::ACTION_RELEASED, 'Released ' . $from . '; billable again', ['invoice_line_ref' => $invoiceLineId]);
            }
        }
    }

    // -- The lines

    /** The one line's description, else who was paid and the category. */
    private function expenseLine(Expense $expense): BillableLine
    {
        $lines       = $expense->lines();
        $description = count($lines) === 1 ? trim((string) ($lines[0]->description ?? '')) : '';

        if ($description === '') {
            $category    = count($lines) === 1 ? self::accountName((int) ($lines[0]->account_id ?? 0)) : (count($lines) > 1 ? 'Split purchase' : '');
            $description = self::join($expense->paidTo(), $category);
        }

        return new BillableLine(
            self::id(self::KIND_EXPENSE, (int) $expense->id),
            $description !== '' ? $description : $expense->displayTitle(),
            self::marked($expense->total(), (string) ($expense->markup_percent ?? ''))->toDecimal(),
            (string) $expense->expense_date,
            (int) ($expense->job_ref ?? 0) ?: null
        );
    }

    /** The line's description, else the vendor and the category; null when its bill is gone. */
    private function billLine(BillLine $line): ?BillableLine
    {
        $bill = $line->bill();
        if (!$bill instanceof Bill) {
            return null;
        }

        $description = trim((string) ($line->description ?? ''));
        if ($description === '') {
            $description = self::join($bill->vendorName(), self::accountName((int) ($line->account_id ?? 0)));
        }

        return new BillableLine(
            self::id(self::KIND_BILL_LINE, (int) $line->id),
            $description !== '' ? $description : $bill->displayTitle(),
            self::marked($line->amount($bill->currency()), (string) ($line->markup_percent ?? ''))->toDecimal(),
            (string) $bill->bill_date,
            (int) ($line->job_ref ?? 0) ?: null
        );
    }

    /** The purpose and the miles; the amount is the trip's at its frozen rate, with no markup. */
    private function tripLine(MileageTrip $trip): BillableLine
    {
        $purpose = trim((string) ($trip->purpose ?? ''));
        $miles   = rtrim(rtrim($trip->miles(), '0'), '.');

        return new BillableLine(
            self::id(self::KIND_TRIP, (int) $trip->id),
            ($purpose !== '' ? $purpose : 'Mileage') . ($miles !== '' ? ', ' . $miles . ' mi' : ''),
            $trip->amount()->toDecimal(),
            (string) $trip->trip_date,
            (int) ($trip->job_ref ?? 0) ?: null
        );
    }

    /** The cost plus its markup, half away from zero (modules/expenses.md 5). */
    private static function marked(Money $cost, string $markup): Money
    {
        $markup = trim($markup);

        return $markup === '' || !preg_match('/^\d{1,3}(\.\d{1,2})?$/', $markup) ? $cost : $cost->plus($cost->percent($markup));
    }

    private static function accountName(int $accountId): string
    {
        $account = $accountId > 0 ? Account::find($accountId) : null;

        return $account instanceof Account ? trim((string) $account->name) : '';
    }

    private static function join(string $first, string $second): string
    {
        return implode(', ', array_filter([trim($first), trim($second)], static fn(string $part): bool => $part !== ''));
    }

    // -- The ids

    public static function id(string $kind, int $id): string
    {
        return $kind . ':' . $id;
    }

    /**
     * The typed ids as kind and id pairs, each once; an unknown kind
     * or a malformed id is dropped.
     *
     * @param  list<string> $billableIds
     * @return list<array{0: string, 1: int}>
     */
    private function parse(array $billableIds): array
    {
        $pairs = [];

        foreach ($billableIds as $billableId) {
            if (!is_string($billableId) || !preg_match('/^(expense|bill_line|mileage_trip):(\d+)$/', $billableId, $m)) {
                continue;
            }
            $pairs[$billableId] = [$m[1], (int) $m[2]];
        }

        return array_values($pairs);
    }

    private function find(string $kind, int $id): ?AbstractModel
    {
        return match ($kind) {
            self::KIND_EXPENSE   => Expense::find($id),
            self::KIND_BILL_LINE => BillLine::find($id),
            self::KIND_TRIP      => MileageTrip::find($id),
            default              => null,
        };
    }

    private function repositoryFor(string $kind): ExpenseRepository|BillLineRepository|MileageTripRepository
    {
        return match ($kind) {
            self::KIND_BILL_LINE => new BillLineRepository(),
            self::KIND_TRIP      => new MileageTripRepository(),
            default              => new ExpenseRepository(),
        };
    }

    /** A bill line's log goes to its bill, the record the Expenses log scopes. */
    private function log(AbstractModel $record, string $action, string $summary, array $meta): void
    {
        $subject = $record instanceof BillLine ? $record->bill() : $record;

        if ($subject instanceof AbstractModel) {
            $actor = get_current_user_id();
            ExpenseActivityLog::recordFor($subject, $action, $summary . ($record instanceof BillLine ? ': ' . $record->displayLabel() : ''), $meta, $actor > 0 ? $actor : null);
        }
    }

    // -- The invoice behind a line

    /** 'INV-000042', or '' where the billing source cannot name the line's invoice. */
    public static function reference(int $lineRef): string
    {
        return self::invoice($lineRef)['reference'];
    }

    /** The invoice's page through the short route, or '' when unnamed. */
    public static function invoiceUrl(int $lineRef): string
    {
        return self::invoice($lineRef)['url'];
    }

    /** "Billed on INV-000042. Remove the invoice line to change it." for a disabled control. */
    public static function lockNote(int $lineRef): string
    {
        $reference = self::reference($lineRef);

        return 'Billed on ' . ($reference !== '' ? $reference : 'an invoice') . '. Remove the invoice line to change it.';
    }

    /** "EXP-000031 was billed on INV-000042. Remove the invoice line first." */
    public static function refusal(string $subject, int $lineRef): string
    {
        $reference = self::reference($lineRef);

        return $subject . ' was billed on ' . ($reference !== '' ? $reference : 'an invoice') . '. Remove the invoice line first.';
    }

    /** The Expenses and Mileage tabs' billing filter as SQL; an unknown value filters nothing. */
    public static function scopeBilling(QueryBuilder $query, string $value): void
    {
        if ($value === 'unbilled') {
            $query->where('billable = 1')->where('billed_line_ref IS NULL');
        } elseif ($value === 'billed') {
            $query->where('billed_line_ref IS NOT NULL');
        }
    }

    /** @return array{reference: string, url: string} */
    private static function invoice(int $lineRef): array
    {
        if ($lineRef <= 0) {
            return ['reference' => '', 'url' => ''];
        }
        if (isset(self::$invoices[$lineRef])) {
            return self::$invoices[$lineRef];
        }

        $source   = Apps::provider(BillingSource::class);
        $snapshot = $source instanceof BillingSource ? $source->snapshot(BillingSource::SOURCE_INVOICE_LINE, $lineRef) : null;

        return self::$invoices[$lineRef] = [
            'reference' => $snapshot !== null ? trim($snapshot->reference) : '',
            'url'       => $snapshot !== null && $snapshot->id > 0 ? GoController::recordUrl('invoice', $snapshot->id) : '',
        ];
    }
}

<?php
// src/Tax/PeriodFigures.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Utils\Money;

/**
 * A filing period's figures (modules/taxes.md 5): frozen from the row
 * once filed, live from the journal before. A period ties to the
 * ledger. On the agency's sub-account a payment line is a line of an
 * entry a tax payment posted, and every other line is accrual:
 * collected is the accrual from invoice entries and their reversals
 * dated in the period, adjustments every other accrual line dated in
 * it (refunds, credits, a journal entry), and carried forward, for
 * the agency's earliest open period alone, everything accrued before
 * the period less what the filings claimed. So a correction dated
 * inside a filed period, an opening balance and a credit the agency
 * owes all reach the next return by themselves, and paying every
 * period's net due brings the sub-account to zero.
 */
final class PeriodFigures
{
    private LedgerQuery $ledger;
    private TaxPeriodRepository $periods;
    private string $currency;

    private static ?self $shared = null;

    /** @var array<int, Figures> period id => its figures, for the request */
    private static array $shown = [];

    public function __construct(?LedgerQuery $ledger = null)
    {
        $this->ledger   = $ledger ?? new LedgerQuery();
        $this->periods  = new TaxPeriodRepository();
        $this->currency = $this->ledger->currency();
    }

    public function for(TaxPeriod $period): Figures
    {
        return $period->isFiled() ? $this->frozen($period) : $this->live($period);
    }

    /**
     * A period's figures as a screen draws them, read once for the
     * request: the Sales tax tab's rows, its strip and the dashboard
     * panel ask for the same periods. A handler that writes asks
     * for() itself, so it never reads a figure a screen kept.
     */
    public static function shown(TaxPeriod $period): Figures
    {
        self::$shared ??= new self();

        return self::$shown[(int) $period->id] ??= self::$shared->for($period);
    }

    // -- Frozen

    private function frozen(TaxPeriod $period): Figures
    {
        $breakdown = $period->breakdown();
        $parts     = [];

        foreach ((array) ($breakdown['parts'] ?? []) as $part) {
            $parts[] = [
                'component_id' => (int) ($part['component_id'] ?? 0),
                'name'         => (string) ($part['name'] ?? ''),
                'percent'      => (string) ($part['percent'] ?? '0.0000'),
                'taxable'      => $this->money((string) ($part['taxable'] ?? '0')),
                'collected'    => $this->money((string) ($part['collected'] ?? '0')),
                'adjustments'  => $this->money((string) ($part['adjustments'] ?? '0')),
            ];
        }

        return new Figures(
            $this->money((string) ($breakdown['total_sales'] ?? '0')),
            $parts,
            $period->collected(),
            $period->adjustments(),
            $period->carried(),
            true
        );
    }

    // -- Live

    private function live(TaxPeriod $period): Figures
    {
        $zero    = Money::ofMinor(0, $this->currency);
        $agency  = $period->agency();
        $account = $agency instanceof TaxAgency ? (int) ($agency->liability_account_id ?? 0) : 0;
        $start   = (string) $period->period_start;
        $end     = (string) $period->period_end;

        $collected   = $zero;
        $adjustments = $zero;
        $byPart      = [];

        if ($account > 0) {
            foreach ($this->ledger->taxMovement($account, $start, $end) as $row) {
                if ($row['source'] === Posting::SOURCE_TAX_PAYMENT) {
                    continue;
                }

                $net     = $row['credit']->minus($row['debit']);
                $invoice = $row['source'] === Posting::SOURCE_INVOICE;

                if ($invoice) {
                    $collected = $collected->plus($net);
                } else {
                    $adjustments = $adjustments->minus($net);
                }

                $partId = $row['component_id'];
                if ($partId === null) {
                    continue;
                }

                $byPart[$partId] ??= ['taxable' => $zero, 'collected' => $zero, 'adjustments' => $zero];
                $byPart[$partId]['taxable'] = $byPart[$partId]['taxable']->plus($row['base_credit'])->minus($row['base_debit']);
                if ($invoice) {
                    $byPart[$partId]['collected'] = $byPart[$partId]['collected']->plus($net);
                } else {
                    $byPart[$partId]['adjustments'] = $byPart[$partId]['adjustments']->minus($net);
                }
            }
        }

        $parts = [];
        foreach ($byPart as $partId => $sums) {
            $part    = TaxRateComponent::find((int) $partId);
            $parts[] = [
                'component_id' => (int) $partId,
                'name'         => $part instanceof TaxRateComponent ? trim((string) $part->name) : 'Part ' . (int) $partId,
                'percent'      => $part instanceof TaxRateComponent ? $part->percent() : '0.0000',
            ] + $sums;
        }

        return new Figures(
            $this->ledger->netSales($start, $end),
            $parts,
            $collected,
            $adjustments,
            $this->carried($period, $account),
            false
        );
    }

    /**
     * For the agency's earliest open period: everything accrued on the
     * sub-account before the period began, less the net due every
     * filed period claimed. Zero for a later open period, which the
     * earlier one will carry.
     */
    private function carried(TaxPeriod $period, int $account): Money
    {
        $zero = Money::ofMinor(0, $this->currency);
        if ($account <= 0) {
            return $zero;
        }

        $earliest = $this->periods->earliestOpen((int) $period->agency_id);
        if (!$earliest instanceof TaxPeriod || (int) $earliest->id !== (int) $period->id) {
            return $zero;
        }

        $before  = (new \DateTimeImmutable((string) $period->period_start))->modify('-1 day')->format('Y-m-d');
        $accrued = $zero;
        foreach ($this->ledger->taxMovement($account, null, $before) as $row) {
            if ($row['source'] !== Posting::SOURCE_TAX_PAYMENT) {
                $accrued = $accrued->plus($row['credit'])->minus($row['debit']);
            }
        }

        return $accrued->minus($this->money($this->periods->claimedByFiled((int) $period->agency_id)));
    }

    private function money(string $decimal): Money
    {
        return Money::fromDecimal($decimal === '' ? '0' : $decimal, $this->currency);
    }
}

<?php
// src/Tax/TaxSplitter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\EntryMapper;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;
use TSSG\Works\Utils\Money;

/**
 * Spreads a document's tax across the agencies it belongs to
 * (modules/taxes.md 5). The taxable lines are grouped by the rate
 * RateResolver finds for each on the issue date; each group's tax is
 * allocated across the rate's parts in force that day by
 * Money::allocate() on their percentages, so the shares sum to the
 * group's tax to the cent, and every share carries the group's
 * taxable amount. A group no rate explains stays whole, with no part.
 *
 * A line taxed per line (the CRM from 3.0.0) carries its own tax and
 * the amount it was taxed on, and the groups read those. Before that
 * a document is one group, its tax the document's and its taxable
 * amount the subtotal less the discount, which is what the CRM
 * taxed. While no rate was ever made the split stands down: one
 * group, no part, and the engine posts where it always did.
 */
final class TaxSplitter
{
    private RateResolver $resolver;
    private string $currency;

    /** @var array<int, bool> account id => whether a line may post to it */
    private array $postable = [];

    public function __construct(?RateResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new RateResolver();
        $this->currency = AfSettings::currency();
    }

    /**
     * The document's tax as one TaxShare per part and the rest
     * unassigned, each with its taxable amount; the shares and the
     * rest sum to the document's tax to the cent.
     */
    public function forInvoice(BillingDocumentSnapshot $s): TaxSplit
    {
        $split = new TaxSplit($this->currency);
        $tax   = $this->money($s->tax);
        if ($tax->isZero()) {
            return $split;
        }

        $date = EntryMapper::day($s->issueDate) ?? EntryMapper::day($s->updatedAt) ?? current_time('Y-m-d');

        foreach ($this->groupsOf($s, $tax, $date) as $group) {
            $split->add($this->build($group['resolution'], $group['tax'], $group['base'], $group['percent']));
        }

        return $split;
    }

    /**
     * A refund's or a credit's tax share spread as its invoice's own
     * split is: across the invoice's groups in proportion to their
     * tax, then across each group's parts by their percentages, each
     * carrying the group's taxable amount scaled by the part of its
     * tax returned.
     */
    public function forShare(Money $tax, BillingDocumentSnapshot $invoice): TaxSplit
    {
        $split = new TaxSplit($this->currency);
        if ($tax->isZero()) {
            return $split;
        }

        $own     = $this->forInvoice($invoice);
        $weights = [];
        foreach ($own->groups as $index => $group) {
            $weights[$index] = abs($group->tax->minor());
        }

        if ($weights === [] || array_sum($weights) === 0) {
            $split->add(new TaxGroup($tax, Money::ofMinor(0, $this->currency), [], '0.0000'));

            return $split;
        }

        foreach ($tax->allocate($weights) as $index => $portion) {
            if ($portion->isZero()) {
                continue;
            }

            $group = $own->groups[$index];
            $base  = self::scaled($group->base, $portion, $group->tax);

            if (!$group->isAssigned()) {
                $split->add(new TaxGroup($portion, $base, [], $group->percent, $group->reason));
                continue;
            }

            $parts = [];
            foreach ($group->shares as $share) {
                $parts[$share->componentId] = $share;
            }

            $shares = [];
            foreach ($portion->allocate(array_map(static fn(TaxShare $share): string => $share->percent, $parts)) as $componentId => $amount) {
                if (!$amount->isZero()) {
                    $shares[] = new TaxShare((int) $componentId, $parts[$componentId]->accountId, $amount, $base, $parts[$componentId]->percent);
                }
            }

            $split->add(new TaxGroup($portion, $base, $shares, $group->percent, '', $group->rateId, $group->rateName));
        }

        return $split;
    }

    // -- Groups

    /**
     * The taxable lines by rate, each group with its tax and its
     * taxable amount, summing to the document's tax.
     *
     * @return list<array{resolution: ?Resolution, tax: Money, base: Money, percent: string}>
     */
    private function groupsOf(BillingDocumentSnapshot $s, Money $tax, string $date): array
    {
        $whole      = $this->money($s->subtotal)->minus($this->money($s->discount));
        $standsDown = !$this->resolver->hasRates();
        $perLine    = false;

        foreach ($s->lines as $line) {
            if (!empty($line['taxable']) && array_key_exists('tax_base', $line)) {
                $perLine = true;
                break;
            }
        }

        $groups = [];
        foreach ($s->lines as $line) {
            if (empty($line['taxable'])) {
                continue;
            }

            $resolution = $standsDown ? null : $this->resolver->forLine($line, $date);
            $key        = $resolution?->key() ?? 'all';

            $groups[$key] ??= [
                'resolution' => $resolution,
                'tax'        => Money::ofMinor(0, $this->currency),
                'base'       => Money::ofMinor(0, $this->currency),
                'percent'    => Percent::normalise($line['tax_rate'] ?? '0') ?? '0.0000',
            ];
            $groups[$key]['tax']  = $groups[$key]['tax']->plus($this->money((string) ($line['tax_amount'] ?? '0')));
            $groups[$key]['base'] = $groups[$key]['base']->plus($this->money((string) ($perLine ? ($line['tax_base'] ?? '0') : ($line['amount'] ?? '0'))));
        }

        if ($groups === []) {
            return [['resolution' => null, 'tax' => $tax, 'base' => $whole, 'percent' => '0.0000']];
        }

        if (!$perLine && count($groups) === 1) {
            $key                  = array_key_first($groups);
            $groups[$key]['tax']  = $tax;
            $groups[$key]['base'] = $whole;

            return array_values($groups);
        }

        // The lines' stored tax is the split's. Where it does not sum
        // to the document's figure, the document's is shared across
        // the groups in proportion, so nothing is lost or invented.
        $sum     = Money::ofMinor(0, $this->currency);
        $weights = [];
        foreach ($groups as $key => $group) {
            $sum           = $sum->plus($group['tax']);
            $weights[$key] = abs($group['tax']->minor());
        }

        if ($sum->compare($tax) !== 0) {
            if (array_sum($weights) === 0) {
                $weights = array_map(static fn(array $group): int => max(1, abs($group['base']->minor())), $groups);
            }
            foreach ($tax->allocate($weights) as $key => $share) {
                $groups[$key]['tax'] = $share;
            }
        }

        return array_values(array_filter($groups, static fn(array $group): bool => !$group['tax']->isZero()));
    }

    private function build(?Resolution $resolution, Money $tax, Money $base, string $percent): TaxGroup
    {
        if ($resolution === null || !$resolution->isResolved()) {
            return new TaxGroup($tax, $base, [], $percent, $resolution?->sentence() ?? '');
        }

        $weights  = [];
        $accounts = [];
        foreach ($resolution->parts as $part) {
            $accountId = $this->accountOf($part);
            if ($accountId === null) {
                return new TaxGroup($tax, $base, [], $percent, trim((string) $part->name) . ' has no live account to post to');
            }

            $weights[(int) $part->id]  = $part->percent();
            $accounts[(int) $part->id] = $accountId;
        }

        $shares = [];
        foreach ($tax->allocate($weights) as $partId => $amount) {
            if (!$amount->isZero()) {
                $shares[] = new TaxShare((int) $partId, $accounts[$partId], $amount, $base, $weights[$partId]);
            }
        }

        return new TaxGroup($tax, $base, $shares, $percent, '', (int) $resolution->rate->id, $resolution->rate->displayTitle());
    }

    /** The sub-account a part posts to, or null when it is gone or archived: the journal refuses a new line on either. */
    private function accountOf(TaxRateComponent $part): ?int
    {
        $id = (int) ($part->liability_account_id ?? 0);
        if ($id <= 0) {
            return null;
        }

        if (!array_key_exists($id, $this->postable)) {
            $account             = Account::find($id);
            $this->postable[$id] = $account instanceof Account && !$account->isArchived() && !$account->isDraft();
        }

        return $this->postable[$id] ? $id : null;
    }

    /** The taxable amount behind the part of a group's tax a refund returns: 400.00 times 3.47 over 36.00 is 38.56. */
    private static function scaled(Money $base, Money $portion, Money $groupTax): Money
    {
        $returned = abs($portion->minor());
        $all      = abs($groupTax->minor());

        if ($all === 0 || $returned >= $all) {
            return $base;
        }

        return $base->allocate(['returned' => $returned, 'kept' => $all - $returned])['returned'];
    }

    private function money(string $decimal): Money
    {
        return Money::fromDecimal($decimal === '' ? '0' : $decimal, $this->currency);
    }
}

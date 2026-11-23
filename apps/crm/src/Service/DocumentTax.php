<?php
// src/Service/DocumentTax.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\TaxRates;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\CalculationUtils;

/**
 * The CRM's tax rules in one place (CRM_V2.md, section 11).
 *
 * Nobody picks a rate per line. A document carries one rate, set when
 * it is created, wherever that is: the client's own where they carry
 * one, else the business default, both asked of core's TaxRates
 * contract, so the answer is the Billing tab's percentage on a site
 * without Books and Books' named rates on one with it. A copy brings
 * its source's rate and a deposit invoice carries none, so both are
 * left alone. A line is taxable or not, and its rate is the
 * document's when it is and zero otherwise.
 *
 * settle() is the per-line pass every totals recompute runs: it hands
 * the lines to CalculationUtils::computeDocumentTotals() as amounts
 * and switches, so the document's rate is the one rate of every
 * taxable line, then writes each line the rate, the amount it was
 * taxed on and its share of the tax. Those four columns are never
 * typed; they are what the document charged, line by line, which is
 * what Books' sales tax report reads.
 *
 * A tax-exempt client's lines are not taxable: new ones start that
 * way (AbstractLineItem::setAutoFields()) and the switch refuses to
 * turn on (validateTaxable()). A document that is not issued yet
 * follows its client when the client changes; an issued one keeps
 * what it charged.
 */
final class DocumentTax
{
    /** What a document with no tax carries. */
    private const NONE = ['rate' => '0.0000', 'ref' => null];

    // -- The rates

    public static function isEnabled(): bool
    {
        return Settings::bool(SettingKeys::TAX_ENABLED, true);
    }

    /**
     * The named rates the totals section offers in its selector, in
     * the provider's order: none with core's one unnamed rate, whose
     * section stays the percentage field, and none while tax is off.
     * The label is the name with the percentage where the name does
     * not already say it.
     *
     * @return list<array{ref: string, name: string, percent: string, label: string}>
     */
    public static function namedRates(): array
    {
        $named = [];

        foreach (self::offered() as $rate) {
            if ($rate['ref'] === '') {
                continue;
            }

            $percent = self::plain($rate['percent']) . '%';
            $named[] = [
                'ref'     => $rate['ref'],
                'name'    => $rate['name'],
                'percent' => $rate['percent'],
                'label'   => str_contains($rate['name'], $percent)
                    ? $rate['name']
                    : $rate['name'] . ' (' . $percent . ')',
            ];
        }

        return $named;
    }

    /**
     * The rate a new document for this client starts with: the
     * client's own, else the business default; none while tax is off
     * or no rate is in force.
     *
     * @return array{rate: string, ref: ?string}
     */
    public static function forClient(?int $clientId): array
    {
        return self::ownRate($clientId) ?? self::defaultRate();
    }

    /** A percentage as a person reads it: '9' for 9.0000, '8.375' for 8.3750. */
    public static function plain(mixed $percent): string
    {
        $text = CalculationUtils::percentString($percent);

        return rtrim(rtrim($text, '0'), '.');
    }

    // -- A document's rate

    /**
     * Called from the model's setAutoFields(), so every path that
     * writes a document passes through it. A new document that was
     * given no rate takes its client's or the default; a copy was
     * given its source's and a deposit invoice carries none. A
     * document not issued yet follows a change of client, and the
     * rate's name and percentage are kept in step.
     *
     * @param mixed $oldClientId the client the row held as loaded
     */
    public static function beforeSave(Invoice|AbstractProposal $doc, mixed $oldClientId): void
    {
        $taxed = !($doc instanceof Invoice && $doc->isDeposit());

        if (!$doc->id) {
            if ($taxed && !isset($doc->tax_rate) && !isset($doc->tax_rate_ref)) {
                self::set($doc, self::forClient(self::clientId($doc->client_id ?? null)));
            }
        } elseif ($taxed && $doc->isDirtyField('client_id') && self::isUnissued($doc)) {
            self::followClient($doc, self::clientId($oldClientId));
        }

        self::reconcile($doc, false);
    }

    /**
     * A document not issued yet charges what its named rate is today:
     * a percentage that changed since the draft was made is taken up
     * here, at the head of a totals recompute, so the rate and the
     * totals move together. An issued document keeps what it charged.
     */
    public static function follow(Invoice|AbstractProposal $doc): void
    {
        if (self::isUnissued($doc)) {
            self::reconcile($doc, true);
        }
    }

    /**
     * The name and the percentage never disagree. A named rate just
     * chosen brings its percentage; one no longer on offer leaves the
     * percentage standing with no name, which is what Other is. A
     * percentage typed over a named rate drops the name. With
     * $followsRate (a draft's recompute, a preset's save) a
     * percentage that changed since the record was last written is
     * taken up.
     */
    public static function reconcile(AbstractModel $doc, bool $followsRate): void
    {
        $ref = trim((string) ($doc->tax_rate_ref ?? ''));
        if ($ref === '') {
            return;
        }

        $named = self::named($ref);

        if ($doc->isDirtyField('tax_rate_ref')) {
            if ($named === null) {
                $doc->tax_rate_ref = null;
            } else {
                $doc->tax_rate = $named['percent'];
            }

            return;
        }

        if ($doc->isDirtyField('tax_rate')) {
            if ($named === null || !self::samePercent($named['percent'], $doc->tax_rate)) {
                $doc->tax_rate_ref = null;
            }

            return;
        }

        if ($followsRate && $named !== null && !self::samePercent($named['percent'], $doc->tax_rate)) {
            $doc->tax_rate = $named['percent'];
        }
    }

    /**
     * After a document that is not issued yet changed client: the new
     * client's rule goes onto its lines. An exempt client's lines are
     * not taxable. Lines an exempt client forced off come back on,
     * all but a late fee and a carried previous balance, which start
     * off for everyone (startsNotTaxable()); a line somebody switched
     * off for a client who was not exempt stays as they left it.
     *
     * @return bool whether any line moved, so the caller recomputes
     */
    public static function applyClientRule(Invoice|AbstractProposal $doc, ?int $oldClientId): bool
    {
        if (!$doc->id || !self::isUnissued($doc)) {
            return false;
        }

        $nowExempt = self::isExempt(self::clientId($doc->client_id ?? null));
        $wasExempt = self::isExempt($oldClientId);

        if (!$nowExempt && !$wasExempt) {
            return false;
        }

        $moved = false;
        foreach ($doc->lineItems() as $line) {
            $taxable = $nowExempt ? false : !$line->startsNotTaxable();
            if ($line->isTaxable() === $taxable) {
                continue;
            }

            $line::repo()?->writeTax((int) $line->id, ['taxable' => $taxable ? 1 : 0]);
            $moved = true;
        }

        return $moved;
    }

    /** Whether a typed tax_rate_ref names a rate on offer; empty is Other and always may be set. */
    public static function isKnownRef(mixed $ref): bool
    {
        $ref = trim((string) ($ref ?? ''));

        return $ref === '' || self::named($ref) !== null;
    }

    // -- Exemption

    public static function isExempt(?int $clientId): bool
    {
        $client = $clientId ? AbstractClient::resolveById($clientId) : null;

        return $client !== null && !empty($client->tax_exempt);
    }

    /** "Maria Chen is tax exempt." for a client who is; null for everyone else. */
    public static function exemptNote(?int $clientId): ?string
    {
        if (!self::isExempt($clientId)) {
            return null;
        }

        // The name a document addresses: First Last, or the business.
        $name = trim((string) AbstractClient::resolveById($clientId)?->partyName());

        return ($name !== '' ? $name : 'This client') . ' is tax exempt.';
    }

    // -- The per-line pass

    /**
     * The lines as CalculationUtils takes them: the stored amount and
     * the switch of each, keyed as given. No line carries a rate of
     * its own, so the document's rate is every taxable line's. A
     * Previous Balance line takes no share of the document's discount:
     * it states what another invoice still owes, and the discount is
     * on what this one sells.
     *
     * @param  iterable<int|string, AbstractLineItem> $items
     * @return array<int|string, array{amount: float, taxable: bool, discountable?: bool}>
     */
    public static function lines(iterable $items): array
    {
        $lines = [];
        foreach ($items as $key => $item) {
            $lines[$key] = ['amount' => (float) ($item->amount ?? 0), 'taxable' => $item->isTaxable()];

            if ($item->lineKind() === AbstractLineItem::KIND_CARRY_FORWARD) {
                $lines[$key]['discountable'] = false;
            }
        }

        return $lines;
    }

    /**
     * The rate a document's totals are computed at: its own, or none
     * while tax is off. A four-decimal string, never a float.
     */
    public static function rateOf(AbstractModel $doc): string
    {
        return self::isEnabled() ? CalculationUtils::percentString($doc->tax_rate ?? 0) : '0.0000';
    }

    /**
     * Write each line what the pass answered for it: the rate it is
     * charged (the document's when taxable, zero otherwise), the name
     * of that rate, the amount it was taxed on and its share of the
     * tax. A line the pass left out (an unselected option, a struck
     * change-order line) is charged nothing. Only a line whose
     * figures moved is written, through the repository, so a
     * recompute that changes nothing touches no row.
     *
     * @param iterable<int|string, AbstractLineItem>                                                          $items  every line of the document
     * @param array<int|string, array{taxable: bool, tax_rate: string, tax_base: string, tax_amount: string}> $passed computeDocumentTotals()['lines'], keyed as $items
     */
    public static function settle(AbstractModel $doc, iterable $items, array $passed): void
    {
        $ref = trim((string) ($doc->tax_rate_ref ?? ''));

        foreach ($items as $key => $item) {
            $line  = $passed[$key] ?? null;
            $taxed = $line !== null && $line['tax_rate'] !== '0.0000';

            $want = [
                'tax_rate'     => $taxed ? $line['tax_rate'] : '0.0000',
                'tax_rate_ref' => $taxed && $ref !== '' ? $ref : null,
                'tax_base'     => $taxed ? $line['tax_base'] : '0.00',
                'tax_amount'   => $taxed ? $line['tax_amount'] : '0.00',
            ];

            if (self::holds($item, $want)) {
                continue;
            }

            $item::repo()?->writeTax((int) $item->id, $want);
            foreach ($want as $column => $value) {
                $item->{$column} = $value;
            }
        }
    }

    // -- Public documents

    /**
     * What a public document says about tax beside each line it
     * prints: nothing while every line is treated alike, which is the
     * one Tax row a document always showed, and, when some lines are
     * taxed and some are not, each line's own word, "Tax 9%" or "Not
     * taxed". Always a percentage: a rate's name is the admin
     * editor's and never prints on a document a client receives
     * (the public boundary). A line with no amount says nothing
     * either way.
     *
     * @param  iterable<int|string, AbstractLineItem> $items
     * @return array<int|string, string> keyed as given; '' where the line carries no note
     */
    public static function lineNotes(AbstractModel $doc, iterable $items): array
    {
        $rate    = self::rateOf($doc);
        $notes   = [];
        $taxed   = 0;
        $untaxed = 0;

        foreach ($items as $key => $item) {
            if ((float) ($item->amount ?? 0) == 0.0) {
                $notes[$key] = '';
                continue;
            }

            $isTaxed     = $rate !== '0.0000' && $item->isTaxable();
            $notes[$key] = $isTaxed ? 'Tax ' . self::plain($rate) . '%' : 'Not taxed';
            $isTaxed ? $taxed++ : $untaxed++;
        }

        return $taxed > 0 && $untaxed > 0 ? $notes : array_fill_keys(array_keys($notes), '');
    }

    // -- Internals

    /** @return array<int, array{id: int, ref: string, name: string, percent: string}> the provider's rates by id; none while tax is off */
    private static function offered(): array
    {
        if (!self::isEnabled()) {
            return [];
        }

        $rates = [];
        foreach (Apps::provider(TaxRates::class)?->rates() ?? [] as $rate) {
            $rates[(int) $rate['id']] = [
                'id'      => (int) $rate['id'],
                'ref'     => trim((string) ($rate['ref'] ?? '')),
                'name'    => trim((string) ($rate['name'] ?? '')),
                'percent' => CalculationUtils::percentString($rate['percent'] ?? 0),
            ];
        }

        return $rates;
    }

    /** @return array{ref: string, name: string, percent: string}|null the named rate on offer under this key */
    private static function named(string $ref): ?array
    {
        if ($ref === '') {
            return null;
        }

        foreach (self::offered() as $rate) {
            if ($rate['ref'] === $ref) {
                return $rate;
            }
        }

        return null;
    }

    /** @return array{rate: string, ref: ?string} */
    private static function defaultRate(): array
    {
        $id = self::isEnabled() ? Apps::provider(TaxRates::class)?->defaultRateId() : null;

        return self::shape($id !== null ? (self::offered()[$id] ?? null) : null) ?? self::NONE;
    }

    /** @return array{rate: string, ref: ?string}|null the client's own rate; null when they carry none */
    private static function ownRate(?int $clientId): ?array
    {
        if (!$clientId || !self::isEnabled()) {
            return null;
        }

        $id = Apps::provider(TaxRates::class)?->rateForClient($clientId);

        return self::shape($id !== null ? (self::offered()[$id] ?? null) : null);
    }

    /** @return array{rate: string, ref: ?string}|null */
    private static function shape(?array $rate): ?array
    {
        return $rate === null
            ? null
            : ['rate' => $rate['percent'], 'ref' => $rate['ref'] !== '' ? $rate['ref'] : null];
    }

    /**
     * The document follows its new client: a client with a rate of
     * their own brings it. One without takes the default only where
     * the document still holds the rate the old client brought, so a
     * rate somebody chose by hand stays.
     */
    private static function followClient(Invoice|AbstractProposal $doc, ?int $oldClientId): void
    {
        $own = self::ownRate(self::clientId($doc->client_id ?? null));
        if ($own !== null) {
            self::set($doc, $own);
            return;
        }

        $old = self::ownRate($oldClientId);
        if ($old !== null
            && self::samePercent($old['rate'], $doc->tax_rate ?? 0)
            && (string) ($old['ref'] ?? '') === trim((string) ($doc->tax_rate_ref ?? ''))
        ) {
            self::set($doc, self::defaultRate());
        }
    }

    /** @param array{rate: string, ref: ?string} $rate */
    private static function set(Invoice|AbstractProposal $doc, array $rate): void
    {
        $doc->tax_rate     = $rate['rate'];
        $doc->tax_rate_ref = $rate['ref'];
    }

    /** Not sent yet: an invoice still unsent, a proposal still a draft. */
    private static function isUnissued(Invoice|AbstractProposal $doc): bool
    {
        return $doc instanceof Invoice
            ? ($doc->status ?? Invoice::STATUS_UNSENT) === Invoice::STATUS_UNSENT
            : ($doc->status ?? AbstractProposal::STATUS_DRAFT) === AbstractProposal::STATUS_DRAFT;
    }

    private static function clientId(mixed $value): ?int
    {
        return (int) $value > 0 ? (int) $value : null;
    }

    private static function samePercent(mixed $a, mixed $b): bool
    {
        return CalculationUtils::percentString($a) === CalculationUtils::percentString($b);
    }

    /** Whether the line already holds these tax columns, compared as the database returns them. */
    private static function holds(AbstractLineItem $item, array $want): bool
    {
        return CalculationUtils::percentString($item->tax_rate ?? 0) === $want['tax_rate']
            && trim((string) ($item->tax_rate_ref ?? '')) === (string) ($want['tax_rate_ref'] ?? '')
            && number_format((float) ($item->tax_base ?? 0), 2, '.', '') === $want['tax_base']
            && number_format((float) ($item->tax_amount ?? 0), 2, '.', '') === $want['tax_amount'];
    }
}

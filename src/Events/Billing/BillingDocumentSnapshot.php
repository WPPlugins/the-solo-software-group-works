<?php
// src/Events/Billing/BillingDocumentSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * An invoice as the ledger sees it: who owes it, when, in which
 * currency, the lines and the totals. Dates are 'Y-m-d', money is
 * a decimal string. Each line is an array with kind, description,
 * quantity, rate, amount, taxable, tax_rate, tax_amount and
 * item_id. updatedAt is the walk's cursor and is not part of the
 * fingerprint; depositApplied is, because the ledger relieves
 * Customer Deposits by it when the parent invoice posts (the Books
 * repo's POSTING.md 3), while creditsApplied is not, because the
 * credit note's own state posts that movement. Version 2 (5 November
 * 2026) adds parentInvoiceId and parentReference, the invoice a
 * deposit is applied to, so the ledger can tell a deposit waiting on
 * its invoice from one no invoice will clear. Both stay out of the
 * fingerprint: the deposit's own entry is the same whichever invoice
 * it is applied to, and adding a key would move every document's
 * revision. Version 3 (6 November 2026) adds writtenOff, the refunds
 * that returned a deposit's money and closed its debt, so the ledger
 * posts a deposit at what it still holds; it is '0.00' on every other
 * document and joins the fingerprint only when it is not, so no other
 * revision moves. consolidatedFrom, the ids of the invoices a merge
 * folded into this one, stays out of the fingerprint: it is fixed when
 * the merge creates the invoice. Version 4 (10 November 2026) is per-line
 * tax: a line carries line_kind when it is not a typed line (a late
 * fee, a billable cost), tax_rate_ref when it names a rate and
 * tax_base, the amount it was taxed on, when it is taxed; its
 * tax_amount is its stored share of the document's tax and a taxed
 * line's tax_rate carries four decimals. A key joins a line only when
 * it carries a value and an untaxed line reads as it did, so an
 * untaxed document of typed lines keeps its revision. Version 5 (the
 * same day) is the carry forward: a Previous Balance line is line_kind
 * carry_forward and, while the invoice it comes from says this one
 * carries its balance, also holds carried_from, that invoice's
 * reference, so the ledger books no sale for it and moves the
 * receivable. The key joins only such a line. Version 6 (13 November
 * 2026) is the Items catalog: jobId is the job the invoice bills, its
 * service or the job made from its proposal, and a line's item_id,
 * null until now, is the item the line was picked from. jobId joins
 * the fingerprint only when it is set and item_id was always a key of
 * a line, so an invoice with no job and no item keeps its revision.
 * Version 7 (the same day) names the invoice a Previous Balance line
 * carries by id as well: carried_from_id rides the line beside
 * carried_from. A ledger resolves a reference through the invoice's
 * own posting, and an invoice dated before the ledger's start that
 * owes nothing has none, so only the id can name the receivable leg
 * that came off it. The key is left out of the fingerprint
 * (fingerprintLines()): it names the invoice the reference already
 * names, so no document's revision moves and nothing posts again.
 */
final class BillingDocumentSnapshot extends AbstractSnapshot
{
    public const VERSION = 7;

    /**
     * @param list<array{kind: string, description: string, quantity: string, rate: string, amount: string, taxable: bool, tax_rate: string, tax_amount: string, item_id: ?int, line_kind?: string, tax_rate_ref?: string, tax_base?: string, carried_from?: string, carried_from_id?: int}> $lines
     * @param list<int> $consolidatedFrom
     */
    public function __construct(
        public readonly string $sourceType,
        public readonly int $id,
        public readonly string $reference,
        public readonly int $clientId,
        public readonly ?int $contactId,
        public readonly string $status,
        public readonly ?string $issueDate,
        public readonly ?string $dueDate,
        public readonly string $currency,
        public readonly array $lines,
        public readonly string $subtotal,
        public readonly string $discount,
        public readonly string $tax,
        public readonly string $total,
        public readonly string $depositApplied,
        public readonly string $creditsApplied,
        public readonly string $balanceDue,
        public readonly bool $isRecurring,
        public readonly bool $isDeposit,
        public readonly ?string $consolidatedInto,
        public readonly string $updatedAt,
        public readonly ?int $parentInvoiceId = null,
        public readonly ?string $parentReference = null,
        public readonly string $writtenOff = '0.00',
        public readonly array $consolidatedFrom = [],
        public readonly ?int $jobId = null,
    ) {
    }

    public function fingerprint(): array
    {
        $fields = [
            'client_id'       => $this->clientId,
            'issue_date'      => $this->issueDate,
            'due_date'        => $this->dueDate,
            'currency'        => $this->currency,
            'lines'           => $this->fingerprintLines(),
            'subtotal'        => $this->subtotal,
            'discount'        => $this->discount,
            'tax'             => $this->tax,
            'total'           => $this->total,
            'deposit_applied' => $this->depositApplied,
            'is_recurring'    => $this->isRecurring,
            'is_deposit'      => $this->isDeposit,
        ];

        if ($this->writtenOff !== '0.00') {
            $fields['written_off'] = $this->writtenOff;
        }

        if ($this->jobId !== null) {
            $fields['job_id'] = $this->jobId;
        }

        return $fields;
    }

    /**
     * The lines as the fingerprint reads them: every key that changes
     * what a ledger would post, and not carried_from_id, which names
     * the invoice carried_from already names.
     *
     * @return list<array<string, mixed>>
     */
    private function fingerprintLines(): array
    {
        return array_map(
            static function (array $line): array {
                unset($line['carried_from_id']);

                return $line;
            },
            $this->lines
        );
    }
}

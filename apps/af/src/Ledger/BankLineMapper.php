<?php
// src/Ledger/BankLineMapper.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the account or the figures that hold it and is thrown
// to code, caught by the dispatch envelope or logged; none is written
// into HTML.

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\BankAccount;
use TSSG\Works\Af\Model\BankLine;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Utils\Money;

/**
 * The debit and credit table of modules/banking.md 5 for one statement
 * line, POSTING.md 7 for a line, kept with the ledger since the
 * document walk reaches it. A categorised money-out line debits the
 * chosen account per row and credits the bank account; money in the
 * other way round; a split has one leg per row; a transfer's first
 * side posts the receiving account against the sending one; a deposit,
 * a match to an Undeposited Funds leg, moves the money out of the
 * holding account and into the bank account on the line's side. The
 * accounts come from the decision by id and from system_key for the
 * holding account, never from a title; the entry is dated posted_on
 * with the line's name as its memo, every leg the decision gives a
 * vendor, client or job carries them, and the draft is not movable:
 * a line dated on or before the lock date is refused, never moved. A
 * line that carries no entry of its own (a plain match, an exclusion,
 * a new line) maps to null, and the poster reverses whatever stood.
 */
final class BankLineMapper
{
    private ChartService $chart;

    public function __construct(?ChartService $chart = null)
    {
        $this->chart = $chart ?? new ChartService();
    }

    public function draftFor(BankLine $line): ?EntryDraft
    {
        $kind = $line->postingKind();
        if ($kind === '') {
            return null;
        }

        $account = $line->account();
        if (!$account instanceof BankAccount) {
            throw new LedgerException('The line belongs to no account.');
        }

        $ledger = $account->ledgerAccount();
        if (!$ledger instanceof Account) {
            throw new LedgerException($account->displayTitle() . ' has no ledger account yet.');
        }

        $currency = $line->currency();
        $amount   = $line->absoluteAmount();
        if ($amount->isZero()) {
            throw new LedgerException('A line of 0.00 posts nothing.');
        }

        $draft = new EntryDraft(JournalEntry::KIND_POSTING, $line->postingDate(), $currency, $line->displayTitle(), null, false);
        $bank  = (int) $ledger->id;
        $text  = trim((string) ($line->description ?? ''));

        return match ($kind) {
            BankLine::PROPOSAL_CATEGORISE,
            BankLine::PROPOSAL_SPLIT    => $this->categorised($draft, $line, $bank, $amount, $text),
            BankLine::PROPOSAL_TRANSFER => $this->transfer($draft, $line, $bank, $amount, $text),
            'deposit'                   => $this->deposit($draft, $line, $bank, $amount, $text),
            default                     => null,
        };
    }

    // -- The three shapes

    /** One leg per row against the bank account for the total; the rows have to come to the line. */
    private function categorised(EntryDraft $draft, BankLine $line, int $bank, Money $amount, string $text): EntryDraft
    {
        $rows  = $line->rows();
        $total = Money::ofMinor(0, $amount->currency());

        if ($rows === []) {
            throw new LedgerException('Choose a category for the line first.');
        }

        foreach ($rows as $row) {
            if ($row['account_id'] <= 0) {
                throw new LedgerException('Every row of the split names a category.');
            }
            $share = Money::fromDecimal($row['amount'], $amount->currency());
            if ($share->isZero() || $share->isNegative()) {
                throw new LedgerException('Every row of the split carries an amount above zero.');
            }
            $total = $total->plus($share);

            $description = $row['description'] ?? $text;
            if ($line->isMoneyIn()) {
                $draft->add(LineDraft::credit($row['account_id'], $share, $description, $row['client_ref'], $row['job_ref'], null, $row['vendor_id']));
            } else {
                $draft->add(LineDraft::debit($row['account_id'], $share, $description, $row['client_ref'], $row['job_ref'], null, $row['vendor_id']));
            }
        }

        if ($total->compare($amount) !== 0) {
            throw new LedgerException('The rows come to ' . $total->toDecimal() . '; the line is ' . $amount->toDecimal() . '.');
        }

        $vendor = count($rows) === 1 ? $rows[0]['vendor_id'] : null;
        if ($line->isMoneyIn()) {
            $draft->add(LineDraft::debit($bank, $amount, $text, null, null, null, $vendor));
        } else {
            $draft->add(LineDraft::credit($bank, $amount, $text, null, null, null, $vendor));
        }

        return $draft;
    }

    /** Money out on A to B debits B against A; money in on A from B debits A against B (BANKING.md 10). */
    private function transfer(EntryDraft $draft, BankLine $line, int $bank, Money $amount, string $text): EntryDraft
    {
        $other = $line->transferAccountId();
        if ($other <= 0) {
            throw new LedgerException('Choose the other account of the transfer.');
        }
        if ($other === $bank) {
            throw new LedgerException('A transfer goes to another account.');
        }

        $target = Account::find($other);
        if (!$target instanceof Account || $target->isArchived()) {
            throw new LedgerException('The other account of the transfer is not a live account.');
        }

        if ($line->isMoneyIn()) {
            $draft->add(LineDraft::debit($bank, $amount, $text));
            $draft->add(LineDraft::credit($other, $amount, $text));
        } else {
            $draft->add(LineDraft::debit($other, $amount, $text));
            $draft->add(LineDraft::credit($bank, $amount, $text));
        }

        return $draft;
    }

    /**
     * A match to an Undeposited Funds leg: the bank account against the
     * holding account on the line's side, which is how a payment
     * recorded with method other reaches the real account in one
     * confirmation (POSTING.md 3). The client the leg carried rides
     * both legs.
     */
    private function deposit(EntryDraft $draft, BankLine $line, int $bank, Money $amount, string $text): EntryDraft
    {
        $holding   = (int) $this->chart->systemAccount(SystemAccounts::UNDEPOSITED)->id;
        $candidate = $line->proposal()['candidate'] ?? [];
        $client    = (int) ($candidate['client_ref'] ?? 0) > 0 ? (int) $candidate['client_ref'] : null;

        if ($line->isMoneyIn()) {
            $draft->add(LineDraft::debit($bank, $amount, $text, $client));
            $draft->add(LineDraft::credit($holding, $amount, $text, $client));
        } else {
            $draft->add(LineDraft::debit($holding, $amount, $text, $client));
            $draft->add(LineDraft::credit($bank, $amount, $text, $client));
        }

        return $draft;
    }
}

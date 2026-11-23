<?php
// src/Move/AccountMappings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\AccountMapping;
use TSSG\Works\Af\Repository\AccountMappingRepository;
use TSSG\Works\ImportExport\Move\Fold;

/**
 * What an account of another product's chart is in Books
 * (modules/setup.md 3 and 5): the one reader and the one writer of
 * tssg_af_account_mappings.
 *
 * A mapping is the Chart of accounts card's record of what it brought
 * in and a decision a person edits, which is why it is no import
 * link. Every later card reads a QuickBooks account name through
 * accountFor(): the opening balances and the comparison read a trial
 * balance by it, and an item takes its income account by it. A name
 * is known by its fold, so "Job  Materials" and "job materials" are
 * one account.
 *
 * map() and skip() are the two things a row can say; forget() takes
 * a decision back, so the card proposes for the row again. Every
 * refusal is a LedgerException with the sentence the person reads.
 */
final class AccountMappings
{
    private AccountMappingRepository $rows;

    /** @var array<string, array<string, ?AccountMapping>> source => key => row, read once */
    private array $read = [];

    public function __construct()
    {
        $this->rows = new AccountMappingRepository();
    }

    // -- Reading

    public function find(string $source, string $name): ?AccountMapping
    {
        $key = Fold::key($name);

        if (!array_key_exists($key, $this->read[$source] ?? [])) {
            $this->read[$source][$key] = $this->rows->findByKey($source, $key);
        }

        return $this->read[$source][$key];
    }

    /** The live Books account a name stands for, or null where it is skipped, undecided or its account has gone. */
    public function accountFor(string $source, string $name): ?Account
    {
        $account = $this->find($source, $name)?->account();

        return $account instanceof Account && !$account->isArchived() ? $account : null;
    }

    /**
     * Every row of a source, in the order the file gave them.
     *
     * @return AccountMapping[]
     */
    public function all(string $source): array
    {
        return $this->rows->findBySource($source);
    }

    /** Whether a source's chart has been brought in: at least one of its accounts stands for one of Books'. */
    public function any(string $source): bool
    {
        return $this->rows->countDecided($source) > 0;
    }

    // -- Writing

    /**
     * The name stands for this account.
     *
     * @param array{code?: string, type?: string, detail?: string} $about what the file said of the account
     */
    public function map(string $source, string $name, Account $account, array $about = [], string $origin = AccountMapping::ORIGIN_USER): AccountMapping
    {
        if ($account->isArchived()) {
            throw new LedgerException('That account is archived. Choose a live account, or restore it under Accounting first.');
        }

        $row             = $this->rowFor($source, $name, $about);
        $row->action     = AccountMapping::ACTION_MAP;
        $row->account_id = (int) $account->id;
        $row->reason     = null;
        $row->origin     = $origin === AccountMapping::ORIGIN_ASSISTANT ? AccountMapping::ORIGIN_ASSISTANT : AccountMapping::ORIGIN_USER;

        return $this->write($row);
    }

    /**
     * The name is left out of Books, for the reason given.
     *
     * @param array{code?: string, type?: string, detail?: string} $about
     */
    public function skip(string $source, string $name, string $reason, array $about = [], string $origin = AccountMapping::ORIGIN_USER): AccountMapping
    {
        $reason = trim($reason);
        if (mb_strlen($reason) > 255) {
            throw new LedgerException('A reason runs to 255 characters.');
        }

        $row             = $this->rowFor($source, $name, $about);
        $row->action     = AccountMapping::ACTION_SKIP;
        $row->account_id = null;
        $row->reason     = $reason !== '' ? $reason : null;
        $row->origin     = $origin === AccountMapping::ORIGIN_ASSISTANT ? AccountMapping::ORIGIN_ASSISTANT : AccountMapping::ORIGIN_USER;

        return $this->write($row);
    }

    /** The decision is taken back: the row goes, and the card proposes for the name again. */
    public function forget(string $source, string $name): void
    {
        $row = $this->find($source, $name);

        if ($row instanceof AccountMapping) {
            $this->rows->hardDelete((int) $row->id);
        }

        $this->read[$source][Fold::key($name)] = null;
    }

    /** The row a name has, or a new one carrying what the file said of the account. */
    private function rowFor(string $source, string $name, array $about): AccountMapping
    {
        $name = trim($name);
        if ($name === '') {
            throw new LedgerException('An account needs its name.');
        }

        $row = $this->find($source, $name);

        if (!$row instanceof AccountMapping) {
            $row               = new AccountMapping();
            $row->source       = $source;
            $row->external_key = Fold::key($name);
        }

        $row->external_name = mb_substr($name, 0, 255);

        foreach (['code' => 50, 'type' => 60, 'detail' => 100] as $key => $length) {
            $value = trim((string) ($about[$key] ?? ''));
            if ($value !== '') {
                $row->{'external_' . $key} = mb_substr($value, 0, $length);
            }
        }

        return $row;
    }

    private function write(AccountMapping $row): AccountMapping
    {
        if (!$row->save()) {
            throw new LedgerException('The mapping could not be saved.');
        }

        $this->read[(string) $row->source][(string) $row->external_key] = $row;

        return $row;
    }
}

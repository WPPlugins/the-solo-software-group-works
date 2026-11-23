<?php
// src/Move/QuickBooksTypes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\BankAccount;
use TSSG\Works\ImportExport\Move\Fold;

/**
 * What a QuickBooks account type is in Books (QUICKBOOKS_MIGRATION.md
 * 3.1, the type map; modules/setup.md 5, Chart of accounts): the
 * type and subtype a new account takes, the account of Books' own a
 * type or a detail type always is, and the kind of paying account a
 * bank or a card is.
 *
 * QuickBooks Online writes a type in words ("Other Current Asset")
 * with a detail type beside it; a Desktop list file writes a code
 * (OCASSET) and no detail type, so there the account's name stands
 * in for the handful of accounts every QuickBooks file has. Every
 * lookup is on the fold of what the file wrote, and nothing here
 * reads a balance or decides for the person: the card offers what
 * this answers and the person confirms it.
 */
final class QuickBooksTypes
{
    /** A type as either product writes it => the Books type and subtype of a new account. */
    private const TYPES = [
        'bank'                            => [Account::TYPE_ASSET, 'bank'],
        'accounts receivable'             => [Account::TYPE_ASSET, 'receivable'],
        'accounts receivable (a/r)'       => [Account::TYPE_ASSET, 'receivable'],
        'ar'                              => [Account::TYPE_ASSET, 'receivable'],
        'other current asset'             => [Account::TYPE_ASSET, 'current_asset'],
        'other current assets'            => [Account::TYPE_ASSET, 'current_asset'],
        'ocasset'                         => [Account::TYPE_ASSET, 'current_asset'],
        'fixed asset'                     => [Account::TYPE_ASSET, 'fixed_asset'],
        'fixed assets'                    => [Account::TYPE_ASSET, 'fixed_asset'],
        'fixasset'                        => [Account::TYPE_ASSET, 'fixed_asset'],
        'other asset'                     => [Account::TYPE_ASSET, 'other_asset'],
        'other assets'                    => [Account::TYPE_ASSET, 'other_asset'],
        'oasset'                          => [Account::TYPE_ASSET, 'other_asset'],
        'accounts payable'                => [Account::TYPE_LIABILITY, 'payable'],
        'accounts payable (a/p)'          => [Account::TYPE_LIABILITY, 'payable'],
        'ap'                              => [Account::TYPE_LIABILITY, 'payable'],
        'credit card'                     => [Account::TYPE_LIABILITY, 'credit_card'],
        'ccard'                           => [Account::TYPE_LIABILITY, 'credit_card'],
        'other current liability'         => [Account::TYPE_LIABILITY, 'current_liability'],
        'other current liabilities'       => [Account::TYPE_LIABILITY, 'current_liability'],
        'ocliab'                          => [Account::TYPE_LIABILITY, 'current_liability'],
        'long term liability'             => [Account::TYPE_LIABILITY, 'long_term_liability'],
        'long term liabilities'           => [Account::TYPE_LIABILITY, 'long_term_liability'],
        'long-term liability'             => [Account::TYPE_LIABILITY, 'long_term_liability'],
        'ltliab'                          => [Account::TYPE_LIABILITY, 'long_term_liability'],
        'equity'                          => [Account::TYPE_EQUITY, 'equity'],
        'income'                          => [Account::TYPE_INCOME, 'sales'],
        'inc'                             => [Account::TYPE_INCOME, 'sales'],
        'other income'                    => [Account::TYPE_INCOME, 'other_income'],
        'exinc'                           => [Account::TYPE_INCOME, 'other_income'],
        'cost of goods sold'              => [Account::TYPE_COST_OF_SALES, 'cost_of_sales'],
        'cogs'                            => [Account::TYPE_COST_OF_SALES, 'cost_of_sales'],
        'expense'                         => [Account::TYPE_EXPENSE, 'expense'],
        'expenses'                        => [Account::TYPE_EXPENSE, 'expense'],
        'exp'                             => [Account::TYPE_EXPENSE, 'expense'],
        'other expense'                   => [Account::TYPE_EXPENSE, 'other_expense'],
        'exexp'                           => [Account::TYPE_EXPENSE, 'other_expense'],
    ];

    /** A type that is one of Books' own accounts whatever its name, and never a second one. */
    private const SYSTEM_BY_TYPE = [
        'receivable' => SystemAccounts::AR,
        'payable'    => SystemAccounts::AP,
    ];

    /** A detail type that is one of Books' own accounts. */
    private const SYSTEM_BY_DETAIL = [
        'undeposited funds'       => SystemAccounts::UNDEPOSITED,
        'sales tax payable'       => SystemAccounts::TAX_PAYABLE,
        'opening balance equity'  => SystemAccounts::OPENING_EQUITY,
        'retained earnings'       => SystemAccounts::RETAINED_EARNINGS,
        "owner's equity"          => SystemAccounts::OWNER_INVESTMENT,
        "owner's draw"            => SystemAccounts::OWNER_DRAWS,
        'discounts/refunds given' => SystemAccounts::DISCOUNTS,
    ];

    /** Where a file gives no detail type, the names every QuickBooks file has for the same accounts. */
    private const SYSTEM_BY_NAME = [
        'undeposited funds'      => SystemAccounts::UNDEPOSITED,
        'sales tax payable'      => SystemAccounts::TAX_PAYABLE,
        'opening balance equity' => SystemAccounts::OPENING_EQUITY,
        'opening bal equity'     => SystemAccounts::OPENING_EQUITY,
        'retained earnings'      => SystemAccounts::RETAINED_EARNINGS,
        "owner's equity"         => SystemAccounts::OWNER_INVESTMENT,
        'owners equity'          => SystemAccounts::OWNER_INVESTMENT,
        "owner's draw"           => SystemAccounts::OWNER_DRAWS,
        'owners draw'            => SystemAccounts::OWNER_DRAWS,
        "owner's draws"          => SystemAccounts::OWNER_DRAWS,
    ];

    /** A detail type => the Schedule C line an account of it usually reports on. */
    private const LINES_BY_DETAIL = [
        'advertising/promotional'                => '8',
        'auto'                                   => '9',
        'bank charges'                           => '27a',
        'commissions & fees'                     => '10',
        'cost of labor - cos'                    => '11',
        'dues & subscriptions'                   => '27a',
        'entertainment meals'                    => '24b',
        'equipment rental'                       => '20a',
        'insurance'                              => '15',
        'interest paid'                          => '16b',
        'legal & professional fees'              => '17',
        'office/general administrative expenses' => '18',
        'payroll expenses'                       => '26',
        'rent or lease of buildings'             => '20b',
        'repair & maintenance'                   => '21',
        'supplies & materials'                   => '22',
        'supplies & materials - cogs'            => '4',
        'taxes paid'                             => '23',
        'travel'                                 => '24a',
        'travel meals'                           => '24b',
        'utilities'                              => '25',
    ];

    /** A Books subtype => the line an account of it reports on where its detail type names none. */
    private const LINES_BY_SUBTYPE = [
        'sales'         => '1',
        'other_income'  => '6',
        'cost_of_sales' => '4',
        'expense'       => '27a',
    ];

    /** A bank account's detail type => the kind of paying account it is; anything else is checking. */
    private const BANK_KINDS = [
        'savings'      => BankAccount::KIND_SAVINGS,
        'money market' => BankAccount::KIND_SAVINGS,
        'cash on hand' => BankAccount::KIND_CASH,
    ];

    /**
     * The Books type and subtype a new account of this QuickBooks
     * type takes, or null for a type Books has no place for (a
     * non-posting account, which holds no balance).
     *
     * @return array{0: string, 1: string}|null
     */
    public static function booksType(string $type): ?array
    {
        return self::TYPES[Fold::name($type)] ?? null;
    }

    /**
     * The account of Books' own this row always is, by its type, its
     * detail type or, with no detail type, its name; null for an
     * account that is the business's own to name.
     */
    public static function systemKey(string $type, string $detail, string $name): ?string
    {
        $books = self::booksType($type);

        if ($books !== null && isset(self::SYSTEM_BY_TYPE[$books[1]])) {
            return self::SYSTEM_BY_TYPE[$books[1]];
        }

        $detail = Fold::name($detail);
        if ($detail !== '') {
            return self::SYSTEM_BY_DETAIL[$detail] ?? null;
        }

        return self::SYSTEM_BY_NAME[Fold::name(self::leaf($name))] ?? null;
    }

    /** The kind of paying account a bank or a card account is, or null for any other. */
    public static function payingKind(string $type, string $detail): ?string
    {
        $books = self::booksType($type);

        if ($books === null) {
            return null;
        }
        if ($books[1] === 'credit_card') {
            return BankAccount::KIND_CARD;
        }
        if ($books[1] !== 'bank') {
            return null;
        }

        return self::BANK_KINDS[Fold::name($detail)] ?? BankAccount::KIND_CHECKING;
    }

    /**
     * The Schedule C line an account of this Books subtype usually
     * reports on, by its QuickBooks detail type where that names one:
     * what the card offers for the person to confirm. '' where there
     * is no usual one, which is every balance sheet account and a
     * non-operating expense.
     */
    public static function usualLine(string $subtype, string $detail): string
    {
        if (!isset(self::LINES_BY_SUBTYPE[$subtype])) {
            return '';
        }

        return self::LINES_BY_DETAIL[Fold::name($detail)] ?? self::LINES_BY_SUBTYPE[$subtype];
    }

    /** "Utilities:Gas" names a sub-account: what sits over it, '' for an account with no parent. */
    public static function parentOf(string $name): string
    {
        $parts = self::parts($name);

        return count($parts) > 1 ? $parts[0] : '';
    }

    /** The name itself, with the names over it taken off. */
    public static function leaf(string $name): string
    {
        $parts = self::parts($name);

        return (string) end($parts);
    }

    /** The name as Books writes one that sits under another: "Utilities: Gas". */
    public static function whole(string $name): string
    {
        return implode(': ', self::parts($name));
    }

    /**
     * A sub-account sits one level down in Books. One level in
     * QuickBooks keeps its own name under its parent; a deeper one
     * hangs under the top parent with the names between kept in its
     * own, "Gas: Propane" under Utilities.
     */
    public static function nameUnder(string $name): string
    {
        return implode(': ', array_slice(self::parts($name), 1));
    }

    /** @return list<string> the name split on the colon QuickBooks keeps for a sub-account */
    private static function parts(string $name): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(':', $name)), static fn(string $part): bool => $part !== ''));

        return $parts === [] ? [trim($name)] : $parts;
    }
}

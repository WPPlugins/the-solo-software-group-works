<?php
// src/Expenses/AccountOptions.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Settings\UserSettings;

/**
 * The account lists the Vendors and Expenses screens pick from
 * (modules/vendors.md 4, modules/expenses.md 4), as value => label
 * maps for x-tssg.select: the categories, which are the live expense
 * and cost of sales accounts, a sub-account named after its parent
 * the way the chart's flat list names it, under a heading a type
 * where a picker shows them (categoryGroups()); and the paying accounts,
 * the bank, cash and credit card accounts an expense or a payment
 * comes out of. Each list is read once per request.
 */
final class AccountOptions
{
    /** The subtypes money is paid out of: a bank or cash account, or a card. */
    public const PAYING_SUBTYPES = ['bank', 'current_asset', 'credit_card'];

    /** The Paid from picker's headings by subtype, in the order it shows them (payingAccountGroups()). */
    private const PAYING_GROUPS = ['bank' => 'Bank accounts', 'credit_card' => 'Cards', 'current_asset' => 'Cash and other'];

    /** @var array<int, string>|null */
    private static ?array $categories = null;

    /** @var array<string, array<int, string>> account type => (id => label), the types that have a category; filled with $categories */
    private static array $categoriesByType = [];

    /** @var array<int, string>|null */
    private static ?array $paying = null;

    /** @var array<string, array<int, string>> subtype => (id => name), the kinds that have an account; filled with $paying */
    private static array $payingBySubtype = [];

    /**
     * The Category picker's accounts, cost of sales first, then
     * expenses, each type by the label shown, so a sub-account sits
     * under its parent and not where its own name would file it.
     *
     * @return array<int, string> account id => label
     */
    public static function categories(): array
    {
        if (self::$categories !== null) {
            return self::$categories;
        }

        $repo    = new AccountRepository();
        $options = [];
        $byType  = [];

        foreach ([Account::TYPE_COST_OF_SALES, Account::TYPE_EXPENSE] as $type) {
            $accounts = $repo->findByType($type);
            $names    = [];
            $labels   = [];
            foreach ($accounts as $account) {
                $names[(int) $account->id] = (string) $account->name;
            }
            foreach ($accounts as $account) {
                $parent = empty($account->parent_id) ? '' : ($names[(int) $account->parent_id] ?? '');
                $labels[(int) $account->id] = ($parent === '' ? '' : $parent . ' / ') . $account->name;
            }

            asort($labels, SORT_NATURAL | SORT_FLAG_CASE);
            $options += $labels;
            if ($labels !== []) {
                $byType[$type] = $labels;
            }
        }

        self::$categoriesByType = $byType;

        return self::$categories = $options;
    }

    /**
     * categories() for a picker, under a heading a type
     * (Account::TYPE_LABELS): Cost of sales, then Expenses. A chart
     * whose categories are all one type answers the plain list, since
     * one heading tells nobody anything. Core's select draws a nested
     * array as groups (COMPONENTS.md); a template that writes its own
     * select includes admin.modules.expenses.partials.category-options.
     *
     * @return array<int|string, string|array<int, string>> id => label, or heading => (id => label)
     */
    public static function categoryGroups(): array
    {
        $plain  = self::categories();
        $byType = self::categoriesByType();

        if (count($byType) < 2) {
            return $plain;
        }

        $groups = [];
        foreach ($byType as $type => $labels) {
            $groups[Account::TYPE_LABELS[$type]] = $labels;
        }

        return $groups;
    }

    /**
     * categories() by account type, the types that have one: what
     * categoryGroups() heads, and what a picker that adds a type of
     * its own (a bank rule's, which may name income) builds from.
     *
     * @return array<string, array<int, string>> account type => (id => label)
     */
    public static function categoriesByType(): array
    {
        self::categories();

        return self::$categoriesByType;
    }

    /**
     * The Paid from picker's accounts: live bank, cash and credit card
     * accounts, the banks first, each type by name. The names stand
     * alone, since the assistant matches a spoken account against them.
     *
     * @return array<int, string> account id => name
     */
    public static function payingAccounts(): array
    {
        if (self::$paying !== null) {
            return self::$paying;
        }

        $repo    = new AccountRepository();
        $options = [];
        $groups  = array_fill_keys(array_keys(self::PAYING_GROUPS), []);

        foreach ([Account::TYPE_ASSET, Account::TYPE_LIABILITY] as $type) {
            foreach ($repo->findByType($type) as $account) {
                $subtype = (string) $account->subtype;

                if (in_array($subtype, self::PAYING_SUBTYPES, true)) {
                    $options[(int) $account->id]          = (string) $account->name;
                    $groups[$subtype][(int) $account->id] = (string) $account->name;
                }
            }
        }

        self::$payingBySubtype = array_filter($groups);

        return self::$paying = $options;
    }

    /**
     * payingAccounts() for a picker, under a heading a kind
     * (PAYING_GROUPS): Bank accounts, then Cards, then Cash and
     * other, each by name, a kind with no account left out. A chart
     * whose paying accounts are all one kind answers the plain list,
     * since one heading tells nobody anything. Core's select draws a
     * nested array as groups (COMPONENTS.md).
     *
     * @return array<int|string, string|array<int, string>> id => name, or heading => (id => name)
     */
    public static function payingAccountGroups(): array
    {
        $plain = self::payingAccounts();

        if (count(self::$payingBySubtype) < 2) {
            return $plain;
        }

        $groups = [];
        foreach (self::$payingBySubtype as $subtype => $accounts) {
            $groups[self::PAYING_GROUPS[$subtype]] = $accounts;
        }

        return $groups;
    }

    /**
     * The account a new expense's Paid from starts on for a person
     * (modules/expenses.md 4): their last used, while it still pays;
     * else the one paying account the chart has, so a business with a
     * single bank account never starts on Not sure yet; else none,
     * which Not sure yet names.
     */
    public static function defaultPayingAccount(int $userId): ?int
    {
        $paying = self::payingAccounts();
        $last   = $userId > 0 ? (int) UserSettings::get(ExpenseService::LAST_PAID_FROM, 0, $userId) : 0;

        if ($last > 0 && isset($paying[$last])) {
            return $last;
        }

        return count($paying) === 1 ? (int) array_key_first($paying) : null;
    }
}

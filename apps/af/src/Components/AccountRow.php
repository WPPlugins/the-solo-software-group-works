<?php
// src/Components/AccountRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Repository\AccountRepository;

/**
 * One row of the chart of accounts (modules/ledger.md 4): the group
 * tables of the overview, the type's own page and the search list
 * draw the same row, and the quick-add modal's answer is one too, so
 * a row placed by hand matches the table it joins. The columns come
 * from the table's config as keys; Code is drawn only once any
 * account carries one, and the figure is the chart's (LedgerQuery::
 * chartFigureOf(): as of today for a balance sheet account, this
 * fiscal year for a profit and loss one), which on a parent row takes
 * its sub-accounts in (familyFigureOf()) and says so: Total before the
 * figure, so the rows beneath read as its parts and not as more of
 * the same money, and the title for a pointer.
 * The sums, the sub-account map and the coded check are read once per
 * request, whatever the number of rows.
 */
class AccountRow extends Component
{
    private static ?LedgerQuery $query = null;

    private static ?bool $coded = null;

    /** @var array<int, string> parent id => name, per request */
    private static array $parents = [];

    public Account $account;

    /** @var list<string> the column keys, in the table's order */
    public array $keys;

    public int $depth;
    public bool $isNew;
    public bool $showCode;
    public string $parentName;
    public string $url;
    public string $figure;
    public string $figureLabel;
    public string $figureTitle;
    public bool $family;
    public string $sortKey;

    /**
     * @param list<array<string, mixed>|string> $columns the table's column configs, or their keys
     * @param bool $flat on a flat list a sub-account names its parent, since no indent places it
     */
    public function __construct(Account $account, array $columns = [], int $depth = 0, bool $isNew = false, bool $flat = false)
    {
        $query = self::query();
        $code  = trim((string) ($account->code ?? ''));

        $this->account     = $account;
        $this->keys        = self::keysOf($columns);
        $this->depth       = $depth;
        $this->isNew       = $isNew;
        $this->showCode    = self::anyCoded();
        $this->url         = admin_url('admin.php?page=tssg-account-edit&id=' . (int) $account->id);
        $this->parentName  = $flat && !empty($account->parent_id) ? self::parentName((int) $account->parent_id) : '';
        $family            = $query->hasSubAccounts($account);
        $this->family      = $family;
        $this->figureLabel = $account->isProfitAndLoss() ? 'This year' : 'Balance';
        $this->figureTitle = ($account->isProfitAndLoss() ? 'This fiscal year to date' : 'As of today') . ($family ? ', with sub-accounts' : '');
        $this->figure      = $query->format($family ? $query->familyFigureOf($account) : $query->chartFigureOf($account));
        $this->sortKey     = $code !== '' ? '0' . $code : '1' . (string) $account->name;
    }

    /** @return list<string> */
    private static function keysOf(array $columns): array
    {
        $keys = [];
        foreach ($columns as $column) {
            $key = is_array($column) ? (string) ($column['key'] ?? '') : (string) $column;
            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys === [] ? ['name', 'code', 'subtype', 'balance'] : $keys;
    }

    private static function query(): LedgerQuery
    {
        return self::$query ??= new LedgerQuery();
    }

    private static function anyCoded(): bool
    {
        return self::$coded ??= (new AccountRepository())->anyCoded();
    }

    private static function parentName(int $parentId): string
    {
        if (!array_key_exists($parentId, self::$parents)) {
            $parent = Account::find($parentId);

            self::$parents[$parentId] = $parent instanceof Account ? (string) $parent->name : '';
        }

        return self::$parents[$parentId];
    }

    public function render(): string
    {
        return 'admin.components.account-row';
    }
}

<?php
// src/Components/ItemAccountsPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Items\ItemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\ItemAccount;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\Items;

/**
 * The Income account panel on the CRM's item page (modules/reports.md
 * 4 and 7), reached through AfApp::sidebarPanels() and drawn only
 * for a holder of the Books grant: which income account a line
 * picked from this item credits. A Works Admin picks one from the
 * live income accounts that take sales, the default first; everyone
 * else the page opens to reads the choice as a sentence. Nothing is
 * drawn before the chart exists. On a draft's page, which no line
 * can name yet, the panel is drawn hidden behind core's draft gate
 * and shown by the save that names the item ($draft, from the host
 * page, since the contract answers no item for a draft).
 *
 * An account archived after it was picked stays on the row, and the
 * panel says so, since lines post to the default until another is
 * chosen. Core's classes alone: the CRM's page loads no Books
 * stylesheet. item-accounts.js posts the choice.
 */
class ItemAccountsPanel extends Component
{
    public int $itemId;
    public bool $draft;
    public bool $ready = false;
    public bool $canSet = false;
    /** What x-tssg.select reads the chosen account from. */
    public object $mapping;
    /** @var array<string, string> account id => label */
    public array $options = [];
    public string $defaultLabel = '';
    /** "Lines picked from this item post to Installation Income." */
    public string $line = '';
    public string $note = '';

    public function __construct(int $itemId = 0, bool $draft = false)
    {
        $this->itemId  = $itemId;
        $this->draft   = $draft;
        $this->mapping = new ItemAccount();

        if (!$this->shouldRender()) {
            return;
        }

        // A draft is no item yet as the contract answers, so the host
        // page says it is one: the panel is drawn hidden and waits for
        // the save that names the item.
        $chart = new ChartService();
        $items = Apps::provider(Items::class);
        if (!BooksSetup::isLive() || !$items instanceof Items || (!$draft && $items->find($itemId) === null)) {
            return;
        }

        $this->ready  = true;
        $this->canSet = Access::can(Access::capabilityForModel(ItemAccount::class));

        $default            = $chart->defaultIncomeAccount();
        $this->defaultLabel = self::label($default) . ', the default';

        foreach ((new AccountRepository())->findLive() as $account) {
            if (ItemAccounts::takesSales($account) && (int) $account->id !== (int) $default->id) {
                $this->options[(string) $account->id] = self::label($account);
            }
        }

        $accounts = new ItemAccounts();
        $mapped   = $accounts->mappedAccountFor($itemId);
        $live     = $accounts->incomeAccountFor($itemId);

        if ($mapped instanceof Account && $live === null) {
            // Archived, or no longer an account that takes sales: it
            // stays the row's choice, shown so the person can see
            // what to replace.
            $this->options[(string) $mapped->id] = self::label($mapped) . ($mapped->isArchived() ? ' (archived)' : ' (not in use)');
            $this->note = self::label($mapped) . ' no longer takes postings, so lines post to ' . self::label($default) . ' until another account is picked.';
        }

        $this->mapping->income_account_id = $mapped instanceof Account ? (int) $mapped->id : '';
        $this->line = 'Lines picked from this item post to ' . self::label($live ?? $default) . '.';
    }

    public function shouldRender(): bool
    {
        return $this->itemId > 0 && Access::hasApp('af');
    }

    /** 'Installation Income (4100)': the name, with the code where the chart uses codes. */
    private static function label(Account $account): string
    {
        $code = trim((string) ($account->code ?? ''));

        return $account->displayTitle() . ($code === '' ? '' : ' (' . $code . ')');
    }

    public function render(): string
    {
        return 'admin.components.item-accounts-panel';
    }
}

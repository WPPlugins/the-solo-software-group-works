<?php
// src/Components/ClientBalancePanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Bootstrap\Access;

/**
 * The Balance panel on the two client edit pages (modules/ledger.md 4
 * and 7), reached through AfApp::sidebarPanels() and drawn only for
 * a holder of the Books grant: the receivable open against the
 * client, the credits they hold on account and the lifetime total
 * their invoices posted, from LedgerQuery::clientBalances() over the
 * lines carrying their ref and the refs merged into them. Core's
 * classes alone, as the CRM's page loads no Books stylesheet.
 */
class ClientBalancePanel extends Component
{
    public int $clientId;
    public bool $ready = false;
    public bool $hasActivity = false;
    public string $receivable = '';
    public string $credits = '';
    public string $billed = '';

    public function __construct(int $clientId = 0)
    {
        $this->clientId = $clientId;

        if (!$this->shouldRender()) {
            return;
        }

        $this->ready = BooksSetup::isLive();
        if (!$this->ready) {
            return;
        }

        $query    = new LedgerQuery();
        $balances = $query->clientBalances($clientId);

        $this->receivable  = $query->format($balances['receivable']);
        $this->credits     = $query->format($balances['credits']);
        $this->billed      = $query->format($balances['billed']);
        $this->hasActivity = !$balances['receivable']->isZero()
            || !$balances['credits']->isZero()
            || !$balances['billed']->isZero();
    }

    public function shouldRender(): bool
    {
        return $this->clientId > 0 && Access::hasApp('af');
    }

    public function render(): string
    {
        return 'admin.components.client-balance-panel';
    }
}

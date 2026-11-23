<?php
// src/Controllers/Admin/Taxes/TaxPeriodEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Taxes;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\TaxActivityLog;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Tax\Figures;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;

/**
 * The period page (modules/taxes.md 4): one filing period of one
 * agency, a Works Manager's. Its figures are locked: live from the
 * journal while the period is open and the row's own once it is
 * filed, drawn and never typed. What is behind them is the journal's
 * lines on the agency's account in the period, each with its
 * document. The confirmation number and the notes autosave through
 * core's ModelSaveHandler (TaxPeriod::editableFields()); the return or
 * its confirmation page attaches as a staff file. The sidebar carries
 * the state, the due date, the agency's filing site and the actions
 * the state allows: Mark filed and Record payment open the filing
 * modal, Undo payment asks first, Reopen takes a reason; each is
 * TaxPeriodHandler's and FilingService holds the rules.
 *
 * A period is made by PeriodBuilder from its agency's schedule, never
 * by hand, so there is no draft and no Add New: a visit without an id
 * lands on the Taxes page.
 */
class TaxPeriodEditController extends AbstractEditController
{
    public const SLUG = 'tssg-tax-period-edit';

    /** How many of the period's journal lines the page draws before it points at the journal. */
    private const LINE_LIMIT = 200;

    protected function modelClass(): string
    {
        return TaxPeriod::class;
    }

    protected function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.taxes.tax-period-edit';
    }

    protected function pageTitle(): string
    {
        return 'Filing period';
    }

    protected function menuTitle(): string
    {
        return 'Filing period';
    }

    protected function menuSlug(): string
    {
        return self::SLUG;
    }

    protected function listMenuSlug(): ?string
    {
        return TaxesController::SLUG;
    }

    /** No period is made by hand: a signed link, which nothing mints, is refused before anything is written. */
    protected function newModel(array $prefill): never
    {
        wp_die('A filing period comes from its agency\'s schedule. Open one from Taxes.', 'Not available', ['response' => 400]);
        exit;
    }

    /** Nothing is trashed, so the header carries Done on a picker's round trip and nothing else. */
    protected function getHeaderActions(AbstractModel $model, bool $isDeleted): array
    {
        return $this->doneAction($model);
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var TaxPeriod $model */
        $today   = current_time('Y-m-d');
        $agency  = $model->agency();
        $ledger  = new LedgerQuery();
        $figures = (new PeriodFigures($ledger))->for($model);
        $periods = new TaxPeriodRepository();
        $canAct  = Access::can(Access::CAP_FEATURES);
        $paid    = $model->isPaid() && !$model->paid()->isZero();

        $earliest = $model->isOpen() ? $periods->earliestOpen((int) $model->agency_id) : null;
        $latest   = $model->isOpen() ? null : $periods->latestFiled((int) $model->agency_id);
        $isFirst  = $earliest instanceof TaxPeriod && (int) $earliest->id === (int) $model->id;
        $isLatest = $latest instanceof TaxPeriod && (int) $latest->id === (int) $model->id;

        return [
            'agency'      => $agency,
            'agencyUrl'   => $agency instanceof TaxAgency && Access::can(Access::CAP_FEATURES) ? $agency->adminEditUrl() : '',
            'portalUrl'   => $agency instanceof TaxAgency ? trim((string) ($agency->portal_url ?? '')) : '',
            'state'       => $model->state($today),
            'stateLabel'  => $model->stateLabel($today),
            // The Info panel labels the line Due, so the date stands alone until it is late.
            'dueLabel'    => $model->isOverdue($today) ? $model->dueLabel($today) : FormatUtils::date((string) $model->due_on),
            'isOverdue'   => $model->isOverdue($today),
            'periodDates' => FormatUtils::date((string) $model->period_start) . ' to ' . FormatUtils::date((string) $model->period_end),
            'figureRows'  => $this->figureRows($figures, $ledger),
            'isFrozen'    => $figures->frozen,
            'payment'     => $paid ? $this->payment($model, $ledger) : null,
            'lines'       => $this->lines($model, $agency, $ledger),
            'filedLabel'  => $this->filedLabel($model),
            'canFile'     => $canAct && $model->isOpen() && $model->hasEnded($today) && $isFirst,
            'canPay'      => $canAct && $model->isFiled() && !$model->isPaid(),
            'canUndo'     => $canAct && $paid,
            'canReopen'   => $canAct && !$model->isOpen() && !$paid && $isLatest,
            'actionHint'  => $this->actionHint($model, $today, $isFirst, $isLatest, $paid, $earliest, $latest),
            'activity'    => TaxActivityLog::forModel(TaxPeriod::class, (int) $model->id),
        ];
    }

    // -- Figures

    /**
     * The Figures section's lines (modules/taxes.md 4): total sales,
     * each part's taxable sales and tax, then the four the return is
     * filed at.
     *
     * @return list<array{label: string, value: string, kind: string}>
     */
    private function figureRows(Figures $figures, LedgerQuery $ledger): array
    {
        $rows = [['label' => 'Total sales', 'value' => $ledger->format($figures->totalSales), 'kind' => '']];

        foreach ($figures->parts as $part) {
            $rows[] = [
                'label' => $part['name'] . ' ' . Percent::label($part['percent']),
                'value' => 'Taxable sales ' . $ledger->format($part['taxable']) . ', tax ' . $ledger->format($part['collected']->minus($part['adjustments'])),
                'kind'  => 'part',
            ];
        }

        $rows[] = ['label' => 'Collected', 'value' => $ledger->format($figures->collected), 'kind' => ''];
        $rows[] = ['label' => 'Adjustments', 'value' => $ledger->format($figures->adjustments), 'kind' => ''];
        $rows[] = ['label' => 'Carried forward', 'value' => $ledger->format($figures->carried), 'kind' => ''];
        $rows[] = ['label' => 'Net due', 'value' => $ledger->format($figures->netDue()), 'kind' => 'total'];

        return $rows;
    }

    /**
     * The payment as the Figures section lists it once the period is
     * paid: the amount, the difference in words with the account it
     * was counted as, where it was paid from, the date, the method,
     * the reference and the entry.
     *
     * @return array{rows: list<array{label: string, value: string}>, entryUrl: string, entryReference: string}
     */
    private function payment(TaxPeriod $period, LedgerQuery $ledger): array
    {
        $rows = [['label' => 'Amount paid', 'value' => $ledger->format($period->paid())]];

        $difference = $period->difference();
        if (!$difference->isZero()) {
            $account = Account::find((int) ($period->difference_account_id ?? 0));
            $rows[]  = [
                'label' => $difference->isNegative() ? 'Paid less' : 'Paid more',
                'value' => $ledger->format($difference->isNegative() ? $difference->negate() : $difference)
                    . ($account instanceof Account ? ', counted as ' . $account->name : ''),
            ];
        }

        $from   = Account::find((int) ($period->paid_from_account_id ?? 0));
        $rows[] = ['label' => 'Paid from', 'value' => $from instanceof Account ? (string) $from->name : 'Not sure yet'];
        $rows[] = ['label' => 'Paid on', 'value' => FormatUtils::date((string) $period->paid_on)];

        if ($period->methodLabel() !== '') {
            $rows[] = ['label' => 'Method', 'value' => $period->methodLabel()];
        }
        if (trim((string) ($period->reference ?? '')) !== '') {
            $rows[] = ['label' => 'Reference', 'value' => (string) $period->reference];
        }

        $entry = JournalEntry::find((int) ($period->payment_entry_id ?? 0));

        return [
            'rows'           => $rows,
            'entryUrl'       => $entry instanceof JournalEntry ? admin_url('admin.php?page=tssg-journal-view&id=' . (int) $entry->id) : '',
            'entryReference' => $entry instanceof JournalEntry ? (string) $entry->reference : '',
        ];
    }

    // -- What is behind it

    /**
     * The journal's lines on the agency's account in the period, the
     * first LINE_LIMIT of them: the date, the document (its page where
     * it has one, the entry otherwise), the part, the taxable amount
     * and the tax. The Journal tab filters by account, so the link
     * under a longer list carries the account.
     *
     * @return array{rows: list<array<string, string>>, more: bool, journalUrl: string, limit: int}
     */
    private function lines(TaxPeriod $period, ?TaxAgency $agency, LedgerQuery $ledger): array
    {
        $accountId = (int) ($agency?->liability_account_id ?? 0);
        if ($accountId <= 0) {
            return ['rows' => [], 'more' => false, 'journalUrl' => '', 'limit' => self::LINE_LIMIT];
        }

        $read  = $ledger->taxLines($accountId, (string) $period->period_start, (string) $period->period_end, self::LINE_LIMIT);
        $parts = [];
        $rows  = [];

        foreach ($read['lines'] as $line) {
            $partId = (int) ($line['component_id'] ?? 0);
            if ($partId > 0 && !array_key_exists($partId, $parts)) {
                $part           = TaxRateComponent::find($partId);
                $parts[$partId] = $part instanceof TaxRateComponent ? $part->label() : '';
            }

            $entryUrl = admin_url('admin.php?page=tssg-journal-view&id=' . $line['entry_id']);
            $docUrl   = Posting::documentUrl($line['source_type'], $line['source_id'], $line['reference']);
            $label    = $line['source_type'] === ''
                ? $line['entry_reference']
                : trim(Posting::sourceLabelFor($line['source_type']) . ' ' . $line['reference']);

            $rows[] = [
                'date'     => FormatUtils::date($line['date']),
                'document' => $label !== '' ? $label : $line['entry_reference'],
                'url'      => $docUrl !== '' ? $docUrl : $entryUrl,
                'part'     => $partId > 0 ? ($parts[$partId] !== '' ? $parts[$partId] : 'A part since removed') : 'No part',
                'base'     => $line['base']->isZero() ? '' : $ledger->format($line['base']),
                'tax'      => $ledger->format($line['tax']),
            ];
        }

        return [
            'rows'       => $rows,
            'more'       => $read['more'],
            'journalUrl' => admin_url('admin.php?page=tssg-accounting&tab=journal&account=' . $accountId),
            'limit'      => self::LINE_LIMIT,
        ];
    }

    // -- Filing

    /** "Filed Nov 10, 2026 by Dana Park", or '' while the period is open. */
    private function filedLabel(TaxPeriod $period): string
    {
        if ($period->isOpen() || empty($period->filed_on)) {
            return '';
        }

        $user = get_userdata((int) ($period->filed_by ?? 0));

        return 'Filed ' . FormatUtils::date((string) $period->filed_on) . ($user ? ' by ' . $user->display_name : '');
    }

    /**
     * What the Actions panel says under its buttons, or in their
     * place: why the next step is not here yet, in FilingService's own
     * order (periods file from the earliest and reopen from the
     * latest).
     */
    private function actionHint(TaxPeriod $period, string $today, bool $isFirst, bool $isLatest, bool $paid, ?TaxPeriod $earliest, ?TaxPeriod $latest): string
    {
        if (!Access::can(Access::CAP_FEATURES)) {
            return 'A Works Manager files and pays.';
        }

        if ($period->isOpen()) {
            if (!$period->hasEnded($today)) {
                return 'This period ends ' . FormatUtils::date((string) $period->period_end) . '. It can be marked filed after that.';
            }

            return $isFirst || !$earliest instanceof TaxPeriod ? '' : 'Periods are filed in order. Mark ' . $earliest->label() . ' filed first.';
        }

        if ($paid) {
            return 'Undo the payment to change it or to reopen the period.';
        }

        return $isLatest || !$latest instanceof TaxPeriod ? '' : 'Periods reopen from the latest filed one back: ' . $latest->label() . ' first.';
    }
}

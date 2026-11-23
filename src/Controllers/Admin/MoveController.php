<?php
// src/Controllers/Admin/MoveController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Handlers\MoveHandler;
use TSSG\Works\ImportExport\ImportUpload;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FilterCollection;

/**
 * Move from QuickBooks (MOVE.md), a container as Reports is: core
 * registers the page and each installed app hands it cards through
 * moveCards(), so it belongs to no app and sits in no bar. It is
 * reached from Settings > System, the install wizard's last step,
 * and the pages an app leads a person to it from.
 *
 * One page for the whole of Works: a drop zone that takes one file
 * or several, the cards in the order each later one may name what
 * an earlier one brought, and a checklist ticked from what Works
 * holds. The page writes nothing on GET; every step posts to
 * MoveHandler from move.js. ?from= names the page a person came
 * from, with ?tab= where that page has tabs, and the two only draw
 * the way back.
 *
 * A Works Admin's, as every import is. The legal gate page's mould
 * for a page with no model.
 */
final class MoveController extends AbstractController
{
    public const SLUG = Move::PAGE;

    /** The file types the page's zone offers; MoveHandler checks the same list. */
    private const EXTENSIONS = ['csv', 'xlsx', 'ods', 'iif'];

    protected function capability(): string
    {
        return Access::capabilityForNavSlug(self::SLUG);
    }

    /** No model: the page stages files and its capability is stated above. */
    protected function modelClass(): string
    {
        return '';
    }

    protected function viewPath(): string
    {
        return 'admin.modules.move.move';
    }

    protected function pageTitle(): string
    {
        return 'Move from QuickBooks';
    }

    protected function menuTitle(): string
    {
        return 'Move from QuickBooks';
    }

    protected function menuSlug(): string
    {
        return self::SLUG;
    }

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the request is read.
        if (!current_user_can($this->capability())) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $source    = Move::QUICKBOOKS;
        $checklist = self::checklist($source);

        // The page a person came from and the tab they stood on, read
        // the way a list reads its filters; they draw the way back and
        // nothing else.
        $came = FilterCollection::fromGlobals(['from' => 'from', 'tab' => 'tab']);
        $from = sanitize_key((string) $came->getValue('from', ''));
        $tab  = sanitize_key((string) $came->getValue('tab', ''));

        tssg_works_display_view($this->viewPath(), [
            'pageTitle'   => $this->pageTitle(),
            'source'      => $source,
            'sourceLabel' => Move::label($source),
            'lists'       => array_map(static fn(string $card): string => $card::listKey(), Move::cards($source)),
            'reminders'   => self::reminders($source),
            'checklist'   => $checklist,
            'checksDone'  => count(array_filter($checklist, static fn(array $row): bool => $row['complete'])),
            'backUrl'     => self::backUrl($from, $tab),
            // The files this person uploaded earlier and has neither
            // used nor taken away: move.js puts each back on its
            // card. Read, never written, on GET.
            'stagedJson'  => (string) wp_json_encode(MoveHandler::staged($source)),
            'accept'      => '.' . implode(',.', self::EXTENSIONS),
            'typesLabel'  => 'Excel, CSV, ODS or IIF',
            'maxMb'       => (int) (ImportUpload::MAX_BYTES / 1048576),
            'maxRows'     => ImportUpload::MAX_ROWS,
            'flashNotice' => $this->resolveFlashNotice(),
        ]);
    }

    /**
     * What stands above the checklist with no tick, since only the
     * person knows it: core's one line, then each card's.
     *
     * @return list<string>
     */
    private static function reminders(string $source): array
    {
        $reminders = [
            'export' => 'Export the lists and the as-of reports from ' . Move::label($source)
                . '. Each section says which it reads and where to find it.',
        ];

        foreach (Move::cards($source) as $card) {
            $reminders += $card::reminders();
        }

        return array_values($reminders);
    }

    /**
     * The checklist's rows, from the cards: each ticked from what
     * Works holds. Two cards that answer one key share a row, which
     * takes the later card's words and is done when both are. A row
     * may carry a line under its label, a card's note of why it is
     * open where that is not plain from the label: Books' Opening
     * balances row, open again once the gap a person called Works'
     * own has moved.
     *
     * @return list<array{key: string, label: string, complete: bool, note: string}>
     */
    public static function checklist(string $source): array
    {
        $rows = [];

        foreach (Move::cards($source) as $card) {
            foreach ($card::checklist() as $key => $row) {
                $rows[$key] = [
                    'key'      => (string) $key,
                    'label'    => (string) $row['label'],
                    'complete' => !empty($row['complete']) && ($rows[$key]['complete'] ?? true),
                    'note'     => (string) ($row['note'] ?? '') ?: (string) ($rows[$key]['note'] ?? ''),
                    'order'    => (int) ($row['order'] ?? 0),
                ];
            }
        }

        uasort($rows, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_values($rows);
    }

    /**
     * Where the way back leads: the page named, when it is a Works
     * page the person may open, else the dashboard. Settings opens
     * on the tab the way in stood on; without one it would open on
     * My Profile, which is not where the person came from.
     */
    private static function backUrl(string $from, string $tab): string
    {
        $page = str_starts_with($from, 'tssg-') && $from !== self::SLUG && Apps::opens($from)
            ? $from
            : 'tssg-works';

        if ($page === SettingsController::SLUG && $tab !== '') {
            return Settings::sectionUrl($tab);
        }

        return admin_url('admin.php?page=' . $page);
    }
}

<?php
// src/Controllers/Admin/ReportsController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\AI\Reports\ExplainReport;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Handlers\ReportExplainHandler;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportExportService;
use TSSG\Works\Reports\ReportFormat;
use TSSG\Works\Reports\ReportRun;
use TSSG\Works\Reports\ReportRunner;
use TSSG\Works\Reports\Reports;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use WP_Error;

/**
 * The Reports page (REPORTS.md), a container: core registers it and
 * it shows the active app's catalog. It belongs to no app, so core
 * places it in no bar; an app that has reports places the slug in
 * its own nav().
 *
 * Two states, chosen by ?report=. With none, the index: the reports
 * the person may open, under the tabs their groups make. With a key,
 * that report, run through ReportRunner, which is where the app
 * grant, the tier and the license feature are checked; the page's
 * own capability is only the door.
 *
 * Registered as CalendarController is. A report the person may not
 * open is refused on admin_init, before the admin header has sent
 * its 200, so the refusal is a real 403 with a way back, the way
 * AbstractController::refuseWithoutApp() answers; render() restates
 * it through the runner. The printed sheet (&print=1) is answered
 * on admin_init too, as a whole document of its own, so nothing of
 * WordPress's admin page is around it.
 *
 * Nothing here writes. Every argument is in the address, read in
 * arguments() alone, and a report never reads request input.
 */
final class ReportsController
{
    public const SLUG = Reports::PAGE;

    /** Arguments that steer the page and are not a report's own. */
    private const PAGE_ARGUMENTS = ['page', 'report', 'tab', 'print', 'full'];

    public function register(): void
    {
        add_submenu_page(
            AbstractController::HIDDEN_PARENT,
            'Reports',
            'Reports',
            Access::capabilityForNavSlug(self::SLUG),
            self::SLUG,
            [$this, 'render']
        );

        add_action('admin_init', [$this, 'intercept']);
    }

    /** The slug register() answers, so an app's nav entry can be placed behind it. */
    public function pageSlug(): string
    {
        return self::SLUG;
    }

    /**
     * This page's own request, on admin_init: a report that does not
     * exist or that the person may not open is answered before
     * WordPress has begun the admin page, and so is the printed
     * sheet, which is a document of its own.
     */
    public function intercept(): void
    {
        if (!is_admin() || wp_doing_ajax() || ($GLOBALS['plugin_page'] ?? '') !== self::SLUG) {
            return;
        }
        if (!current_user_can(Access::capabilityForNavSlug(self::SLUG))) {
            return;
        }

        $arguments = self::arguments();
        $key       = (string) ($arguments['report'] ?? '');
        if ($key === '') {
            return;
        }

        $error = ReportRunner::check($key);
        if ($error !== null) {
            self::refuse($error);
        }

        // The page belongs to no app, so nothing flips the shell when
        // two apps place it: a report opened from the other app's
        // dress would keep that app's bar, and its back link would
        // land on that app's tab. A report names its app, the check
        // above has passed, so the shell takes it before anything
        // reads the active app.
        $app = (string) Reports::find($key)::app();
        if ($app !== '' && $app !== Apps::active()) {
            Apps::switchTo($app);
        }

        if (($arguments['print'] ?? '') === '1') {
            $this->printSheet($key, $arguments);
        }
    }

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the request is read.
        if (!current_user_can(Access::capabilityForNavSlug(self::SLUG))) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $arguments = self::arguments();
        $key       = (string) ($arguments['report'] ?? '');

        if ($key === '') {
            $this->index((string) ($arguments['tab'] ?? ''));

            return;
        }

        $run = ReportRunner::run($key, array_diff_key($arguments, array_flip(self::PAGE_ARGUMENTS)));
        if ($run instanceof WP_Error) {
            self::refuse($run);
        }

        $this->report($run);
    }

    // -- The two states

    /**
     * The active app's reports the person may open, under their tabs.
     * A tab is there only while it holds one, and the first opens
     * when the address names none that is.
     */
    private function index(string $requested): void
    {
        $tabs   = Reports::tabsFor(Apps::active());
        $active = isset($tabs[$requested]) ? $requested : (string) array_key_first($tabs);

        $cards = [];
        foreach ($tabs[$active]['reports'] ?? [] as $key => $class) {
            $cards[] = [
                'title'       => $class::title(),
                'description' => $class::description(),
                'icon'        => $class::icon(),
                'facts'       => self::facts($class),
                'url'         => Reports::url($key),
            ];
        }

        tssg_works_display_view('admin.modules.reports.reports-index', [
            'pageTitle' => 'Reports',
            'tabs'      => array_map(static fn(array $tab): array => ['label' => $tab['label']], $tabs),
            'tabCounts' => array_map(static fn(array $tab): int => count($tab['reports']), $tabs),
            'activeTab' => $active,
            'cards'     => $cards,
        ]);
    }

    /**
     * What a report takes, in the words its card says under its one
     * line: how it is dated, the two bases where it reads both,
     * a comparison where it offers one, and a package for what it
     * is. Read from the contract, so a card cannot promise a control
     * its page does not draw.
     *
     * @param class-string<AbstractReport> $class
     * @return list<string>
     */
    private static function facts(string $class): array
    {
        $facts = [match ($class::period()) {
            AbstractReport::PERIOD_AS_OF => 'Any date',
            AbstractReport::PERIOD_YEAR  => 'By year',
            AbstractReport::PERIOD_NONE  => 'As of today',
            default                      => 'Any period',
        }];

        if (count($class::bases()) > 1) {
            $facts[] = 'Cash or accrual';
        }
        if ($class::comparison()) {
            $facts[] = 'Compares periods';
        }
        if (in_array('zip', $class::formats(), true)) {
            $facts[] = 'A zip of files';
        }

        return $facts;
    }

    private function report(ReportRun $run): void
    {
        $class = $run->class;

        // A package is a file of files: its one action is its own
        // download, and a printed list of file names is no sheet.
        $package   = in_array('zip', $class::formats(), true);
        $downloads = array_map(
            static fn(string $format): array => [
                'label' => 'Download ' . strtoupper($format),
                'icon'  => 'dashicons-download',
                'url'   => ReportExportService::url($run, $format),
            ],
            ReportExportService::formatsFor($class)
        );
        if ($package && $class::packageUrl($run->request) !== '') {
            $downloads[] = ['label' => 'Download package', 'icon' => 'dashicons-media-archive', 'url' => $class::packageUrl($run->request)];
        }

        tssg_works_display_view('admin.modules.reports.report-page', [
            'pageTitle' => $class::title(),
            'run'       => $run,
            'backUrl'   => Reports::url('', ['tab' => Reports::tabKey($class)]),
            'backLabel' => $class::group() !== '' ? $class::group() : 'Reports',
            'stats'     => ReportFormat::stats($run),
            'chartForm' => $run->result->chart === [] ? '' : (string) $class::chart(),
            'notes'     => $run->result->notes,
            'downloads' => $downloads,
            'printUrl'  => $package ? '' : $run->url(['print' => '1']),
            'explain'   => $package ? null : self::explain($run),
            'panel'     => $class::panel($run->request),
        ]);
    }

    /**
     * What the Explain region under the notes is drawn with, or null
     * where there is none: a build without the AI tree, the assistant
     * off, on connectors alone or with no provider ready, a person
     * below the handler's tier,
     * a report of records, whose rows no model is sent. A package has
     * none either; its page lists files, and what a model may say
     * about a package is its app's own to offer.
     *
     * @return array{report: string, args: string, hint: array{what: string, spend: string}, note: ?array}|null
     */
    private static function explain(ReportRun $run): ?array
    {
        if (!class_exists(ExplainReport::class)
            || !class_exists(ReportExplainHandler::class)
            || !ExplainReport::available()
            || !ExplainReport::reads($run->class)
            || !Access::can(Access::capabilityForHandler(ReportExplainHandler::class))
        ) {
            return null;
        }

        return [
            'report' => $run->class::key(),
            'args'   => (string) wp_json_encode((object) $run->request->query()),
            'hint'   => ExplainReport::hint(),
            'note'   => ExplainReport::kept($run),
        ];
    }

    /**
     * The report as a sheet that is printed, a whole document in
     * admin.layouts.print: the same run as the page, with the fonts
     * and the report's stylesheets printed by handle and one script,
     * which opens the print dialog. Ends the request.
     *
     * @param array<string, string> $arguments
     */
    private function printSheet(string $key, array $arguments): never
    {
        $run = ReportRunner::run($key, array_diff_key($arguments, array_flip(self::PAGE_ARGUMENTS)));
        if ($run instanceof WP_Error) {
            self::refuse($run);
        }

        $class   = $run->class;
        $request = $run->request;

        $period = $class::period() === $class::PERIOD_RANGE || $class::period() === $class::PERIOD_YEAR
            ? $request->periodLabel()
            : 'As of ' . $request->periodLabel();
        if ($request->basis !== '') {
            $period .= ', ' . $request->basis . ' basis';
        }
        if ($request->compareTo !== null) {
            $period .= ', compared with ' . $request->compareLabel();
        }

        // The sheet's own stylesheets and script: registered here, since
        // admin_enqueue_scripts never fires for it, and printed by
        // handle so nothing else queued reaches the document.
        AssetConfig::registerStyle('tssg-admin', 'admin.css');
        AssetConfig::registerStyle('tssg-fonts', 'fonts.css', [], 'shared');
        AssetConfig::registerStyle('tssg-components', 'components.css', ['tssg-admin']);
        AssetConfig::registerStyle('tssg-lists', 'list.css', ['tssg-components']);
        AssetConfig::registerStyle('tssg-stat-strip', 'stat-strip.css', ['tssg-components']);
        AssetConfig::registerStyle('tssg-report', 'report.css', ['tssg-components', 'tssg-stat-strip']);
        AssetConfig::registerScript('tssg-report-print', 'report-print.js');

        status_header(200);
        header('Content-Type: text/html; charset=utf-8');
        nocache_headers();

        tssg_works_display_view('admin.modules.reports.report-print', [
            'pageTitle'    => $class::title(),
            'run'          => $run,
            'businessName' => Settings::companyName() !== '' ? Settings::companyName() : Settings::siteTitle(),
            'periodLine'   => $period,
            'printedOn'    => FormatUtils::date(current_time('Y-m-d')),
            'stats'        => array_map(
                static fn(array $stat): array => ['href' => ''] + $stat,
                ReportFormat::stats($run)
            ),
            'chartForm'    => $run->result->chart === [] ? '' : (string) $class::chart(),
            'notes'        => $run->result->notes,
            // Seven columns or more go across the sheet (report.css, On paper).
            'wide'         => count($run->result->columns) >= 7,
            'headAssets'   => new HtmlString(AssetConfig::printStyles(['tssg-fonts', 'tssg-lists', 'tssg-report'])),
            'footerAssets' => new HtmlString(AssetConfig::printScripts(['tssg-report-print'])),
        ]);

        exit;
    }

    // -- Reading and refusing

    /**
     * The page's arguments, every one from the address.
     *
     * The page's one superglobal read. It is a read-only screen read,
     * listed in bin/review-gate.php's residue as the list controllers'
     * ?tab= read is: it picks which report a capability-gated screen
     * shows and how, and writes nothing. Each key passes
     * sanitize_key() and each value sanitize_text_field(wp_unslash());
     * a value that is not a single one is left out. What a report does
     * not declare is dropped by ReportRequest::fromQuery() before a
     * query sees it.
     *
     * @return array<string, string>
     */
    private static function arguments(): array
    {
        $arguments = [];

        foreach ($_GET as $name => $value) {
            $name = sanitize_key((string) $name);
            if ($name !== '' && is_scalar($value)) {
                $arguments[$name] = sanitize_text_field(wp_unslash((string) $value));
            }
        }

        if (isset($arguments['report'])) {
            $arguments['report'] = sanitize_key($arguments['report']);
        }
        if (isset($arguments['tab'])) {
            $arguments['tab'] = sanitize_key($arguments['tab']);
        }

        return $arguments;
    }

    /**
     * A refusal as every list controller answers one, with the way
     * back to the index: a 404 for a report that does not exist, a 403
     * for one the person may not open.
     */
    private static function refuse(WP_Error $error): never
    {
        if ($error->get_error_code() === ReportRunner::ERROR_MISSING) {
            wp_die(esc_html($error->get_error_message()), 'Not found', [
                'response'  => 404,
                'link_url'  => esc_url(Reports::url()),
                'link_text' => 'Back to Reports',
            ]);
        }

        wp_die(esc_html($error->get_error_message()), 'Access denied', [
            'response'  => 403,
            'link_url'  => esc_url(Reports::url()),
            'link_text' => 'Back to Reports',
        ]);

        exit;
    }
}

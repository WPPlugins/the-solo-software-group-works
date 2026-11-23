<?php
// src/Controllers/Admin/Abstract/AbstractListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Abstract;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\PaginatedResult;
use TSSG\Works\Utils\Pagination\Paginator;
use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Components\ListDisplay;
use TSSG\Works\Crm\Model\AbstractClient;

/**
 * Base for admin list pages.
 *
 * Single-tab: override modelClass(), getSupportedFilters(),
 * getColumns(), getEditSlugPrefix(), getAddNewOptions().
 *
 * Multi-tab: override tabs() with a keyed config array.
 * Active tab resolves from $_GET['tab']; config accessors
 * delegate to the active tab automatically.
 */
abstract class AbstractListController extends AbstractController
{
    use GatesLicensedModules;
  
    private ?string $resolvedTabKey = null;

    /** Override to false for read-only lists (logs, receipts). */
    protected bool $hasDrafts = true;
    protected bool $hasTrash  = true;

    // ---------------------------------------------------------
    //  Tab system
    // ---------------------------------------------------------

    /** @return array<string, array<string, mixed>> */
    protected function tabs(): array
    {
        return [];
    }

    protected function isTabbed(): bool
    {
        return !empty($this->tabs());
    }

    protected function activeTabKey(): string
    {
        if ($this->resolvedTabKey !== null) {
            return $this->resolvedTabKey;
        }

        if (!$this->isTabbed()) {
            return $this->resolvedTabKey = '';
        }

        $tabs      = $this->tabs();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $requested = sanitize_key($_GET['tab'] ?? '');

        $this->resolvedTabKey = isset($tabs[$requested])
            ? $requested
            : (string) array_key_first($tabs);

        return $this->resolvedTabKey;
    }

    /** @return array<string, mixed> */
    protected function activeTab(): array
    {
        return $this->isTabbed()
            ? ($this->tabs()[$this->activeTabKey()] ?? [])
            : [];
    }

    protected function extraQuery(): string
    {
        return $this->isTabbed()
            ? 'tab=' . rawurlencode($this->activeTabKey())
            : '';
    }

    // ---------------------------------------------------------
    //  Render
    // ---------------------------------------------------------

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the request is read.
        if (!current_user_can($this->capability())) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        if (!$this->licenseAllows()) {
            $this->renderLicenseLocked();
            return;
        }

        $result = $this->getPaginatedData();
        $this->primeRelatedCaches($result);

        $viewCounts = $this->getViewCounts();
        $columns    = $this->getColumns();
        $filtersMap = $this->validatedFilterMap();

        // The column and filter configs travel to the browser and
        // come back on every paginated request; ListHandler accepts
        // them only with these signatures. The list-display component
        // computes its own; a template that prints its own table
        // (the logs hub) reads them from here.
        $viewData = [
            'result'         => $result,
            'editSlugPrefix' => $this->getEditSlugPrefix(),
            'modelClass'     => $this->modelClass(),
            'columns'        => $columns,
            'filtersMap'     => $filtersMap,
            'clientColumns'  => ListDisplay::normalizeColumns($columns),
            'columnsSig'     => ListDisplay::signColumns($columns),
            'filtersSig'     => ListDisplay::signFilterMap($filtersMap),
            'filterOptions'  => $this->getFilterOptions(),
            'viewMode'       => $result->viewMode,
            'viewCounts'     => $viewCounts,
            'logPills'       => $this->getLogPills($viewCounts),
            'pageTitle'      => $this->pageTitle(),
            'addNewOptions'  => $this->getAddNewOptions(),
            'headerAction'   => $this->getHeaderAction(),
            'listActions'    => $this->getListActions(),
            'showDrafts'     => $this->hasDrafts,
            'showTrash'      => $this->hasTrash,
            'canDelete'      => Access::can(Access::deleteCapabilityForModel($this->modelClass()))
                && Apps::holds($this->modelClass()),
            'canHardDelete'  => Access::canHardDelete(),
            'flashNotice'    => $this->resolveFlashNotice(),
        ];

        if ($this->isTabbed()) {
            $active = $this->activeTab();

            $viewData['tabs']              = $this->tabs();
            $viewData['activeTab']         = $this->activeTabKey();
            $viewData['tabCounts']         = $this->getTabCounts();
            $viewData['rowTemplate']       = $active['rowTemplate'] ?? null;
            $viewData['emptyMessage']      = $active['emptyMessage'] ?? null;
            $viewData['showDrafts']        = $active['showDrafts'] ?? $this->hasDrafts;
            $viewData['showTrash']         = $active['showTrash'] ?? $this->hasTrash;
            $viewData['searchPlaceholder'] = $active['searchPlaceholder']
                ?? ('Search ' . strtolower($active['label'] ?? 'items') . '...');
            $viewData['extraQuery']        = $this->extraQuery();
        }

        tssg_works_display_view($this->viewPath(), array_merge(
            $viewData,
            $this->afterDataLoaded($result, $viewData)
        ));
    }

    /**
     * Hook to inject extra view data without overriding render().
     *
     * @return array<string, mixed>
     */
    protected function afterDataLoaded(
        PaginatedResult $result,
        array $viewData
    ): array {
        return [];
    }

    /**
     * Prime client resolve cache to prevent N+1 during row rendering.
     */
    protected function primeRelatedCaches(PaginatedResult $result): void
    {
        if (empty($result->items)) {
            return;
        }

        $clientIds = array_unique(array_filter(
            array_map(
                fn($m) => (int) ($m->client_id ?? 0),
                $result->items
            ),
            fn($id) => $id > 0
        ));

        if (!empty($clientIds)) {
            AbstractClient::primeResolveCache($clientIds);
        }
    }

    // ---------------------------------------------------------
    //  Tier-2 header action
    // ---------------------------------------------------------

    /** @return array<string, string>|null */
    protected function getHeaderAction(): ?array
    {
        return null;
    }

    /**
     * Secondary header actions beside Add New on list pages.
     * Shape per action: id, label, icon (dashicon class),
     * optional cap filtered by AdminHeader.
     */
    protected function getListActions(): array
    {
        return [];
    }

    /**
     * Scoped ActivityLog subclass for the activity pill.
     */
    protected function activityLogClass(): ?string
    {
        return null;
    }

    // ---------------------------------------------------------
    //  Log pills
    // ---------------------------------------------------------

    /**
     * Activity pill config for this list, or null for no pill.
     * Controllers with an activity log return label + slug;
     * the count attaches in getLogPills().
     *
     * @return array{label: string, slug: string}|null
     */
    protected function activityPill(): ?array
    {
        return null;
    }

    /**
     * Pills rendered by list-nav beside the view tabs. Default is the activity
     * pill alone; override to add module-specific pills around
     * it (receipts, pending review, etc.).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getLogPills(array $viewCounts): array
    {
        $pill = $this->activityPill();

        if (!$pill) {
            return [];
        }

        $pill['count'] = $viewCounts['activity'] ?? 0;

        return [$pill];
    }

    // ---------------------------------------------------------
    //  Data + counts
    // ---------------------------------------------------------

    /**
     * Default sort applied when the request carries no explicit
     * sort. Return null to use the framework default
     * (created_at DESC). Tabbed controllers resolve it from the
     * active tab's 'defaultSort' key; single-tab controllers can
     * override this method directly.
     */
    protected function defaultSort(): ?SortCriteria
    {
        if (!$this->isTabbed()) {
            return null;
        }

        $cfg = $this->activeTab()['defaultSort'] ?? null;

        return $cfg
            ? new SortCriteria((string) $cfg['field'], (string) ($cfg['dir'] ?? 'ASC'))
            : null;
    }

    protected function getPaginatedData(): PaginatedResult
    {
        return Paginator::fromGlobals(
            modelClass:     $this->modelClass(),
            filterMap:      $this->validatedFilterMap(),
            defaultPerPage: $this->perPage(),
            defaultSort:    $this->defaultSort()
        );
    }

    protected function getViewCounts(): array
    {
        $modelClass = $this->modelClass();
        $repo       = $modelClass::repo();

        if (!$repo) {
            return ['default' => 0, 'drafts' => 0, 'trash' => 0];
        }

        // The viewer's own rows where the model scopes its lists by
        // person, as the rows themselves are (Paginator::fromGlobals()).
        $emptyFilters = Paginator::scopeToViewer($modelClass, new FilterCollection());

        $counts = [
            'default' => $repo->countFiltered($emptyFilters, 'default'),
            'drafts'  => $this->hasDrafts
                ? $repo->countFiltered($emptyFilters, 'drafts')
                : 0,
            'trash'   => $this->hasTrash
                ? $repo->countFiltered($emptyFilters, 'trash')
                : 0,
        ];

        $actLogClass = $this->activityLogClass();
        if ($actLogClass) {
            $counts['activity'] = $actLogClass::countAll();
        }

        return $counts;
    }

    /** @return array<string, int> */
    protected function getTabCounts(): array
    {
        if (!$this->isTabbed()) {
            return [];
        }

        $counts = [];

        foreach ($this->tabs() as $key => $cfg) {
            $modelClass = $cfg['modelClass'] ?? null;
            if (!$modelClass) {
                $counts[$key] = 0;
                continue;
            }

            // A tab the person may not read, or of an app they do not
            // hold, counts as empty, as the strip's AJAX refresh counts it
            // (ListHandler::handleTabCounts()); the first render had
            // counted every row (security pass 5, R4 P10).
            if (!current_user_can(Access::readCapabilityForModel($modelClass)) || !Apps::holds($modelClass)) {
                $counts[$key] = 0;
                continue;
            }

            // Each tab counts its own model, narrowed to the viewer's
            // rows where that model scopes its lists by person.
            $repo = $modelClass::repo();
            $counts[$key] = $repo
                ? $repo->countFiltered(Paginator::scopeToViewer($modelClass, new FilterCollection()), 'default')
                : 0;
        }

        return $counts;
    }

    // ---------------------------------------------------------
    //  Filters + columns
    // ---------------------------------------------------------

    protected function getFilterOptions(): array
    {
        $modelClass       = $this->modelClass();
        $supportedFilters = $this->validatedFilterMap();
        $options          = [];

        foreach (array_keys($supportedFilters) as $filterKey) {
            if ($filterKey === 'search') {
                continue;
            }
            $options[$filterKey] = $modelClass::getFilterOptions($filterKey);
        }

        return $options;
    }

    protected function perPage(): int
    {
        return 25;
    }

    /**
     * Resolve model class from the active tab or require
     * the subclass to override.
     */
    protected function modelClass(): string
    {
        if ($this->isTabbed()) {
            $modelClass = $this->activeTab()['modelClass'] ?? null;
            if ($modelClass) {
                return $modelClass;
            }
        }

        throw new \LogicException(
            static::class . ' must either override modelClass()'
            . ' or define tabs() with modelClass in each entry.'
        );
    }

    protected function getColumns(): array
    {
        if ($this->isTabbed()) {
            return $this->activeTab()['columns']
                ?? [['key' => 'title', 'label' => 'Title']];
        }

        return [['key' => 'title', 'label' => 'Title']];
    }

    protected function getSupportedFilters(): array
    {
        if ($this->isTabbed()) {
            return $this->activeTab()['filters'] ?? ['search' => 'search'];
        }

        return ['search' => 'search'];
    }

    /**
     * Enforces the log_action rule: 'action' is reserved
     * by WordPress AJAX routing.
     */
    final protected function validatedFilterMap(): array
    {
        $map = $this->getSupportedFilters();

        foreach ($map as $filterKey => $paramName) {
            if ($paramName === 'action') {
                throw new \LogicException(
                    static::class . '::getSupportedFilters() maps "'
                    . $filterKey . '" to reserved param "action". '
                    . 'Use "log_action" instead.'
                );
            }
        }

        return $map;
    }

    protected function getEditSlugPrefix(): string
    {
        if ($this->isTabbed()) {
            return $this->activeTab()['editSlugPrefix'] ?? 'tssg';
        }

        return 'tssg';
    }

    /** @return array<int, array{label: string, slug: string}> */
    protected function getAddNewOptions(): array
    {
        if ($this->isTabbed()) {
            return $this->activeTab()['addNewOptions'] ?? [];
        }

        return [];
    }

    abstract protected function viewPath(): string;
    abstract protected function pageTitle(): string;
    abstract protected function menuTitle(): string;
    abstract protected function menuSlug(): string;
}

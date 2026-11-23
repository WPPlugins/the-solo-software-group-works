<?php
// src/Components/AdminHeader.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\HeaderRegistry;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Controllers\Admin\ProOverviewController;
use TSSG\Works\Utils\Vendor;

/**
 * Two-tier admin header for every The Solo Software Group Works page.
 *
 * Tier 1: Nav bar (the brand tile, which opens the app grid,
 *         the active app's nav, utility icons).
 * Tier 2: Context bar (page-type specific: list title,
 *         edit back-link + model info, or plain title).
 *
 * Nav items are filtered by each module's Access tier, so a
 * user only sees the modules they can open. The access badge
 * shows the current tier so reduced access is never mistaken
 * for a broken install.
 *
 * A dashboard or settings page hands its own controls to the context
 * bar's right through the actions slot: the dashboard's Arrange and
 * Reset (APPS.md, Dashboard).
 *
 * Header actions for edit pages are passed via headerActions.
 * Controllers own the decision; the header renders each type.
 * Action types: 'trash', 'restore', 'reset-stock', 'resend'.
 * Trash and restore are additionally gated on the model's
 * delete tier and, for a record scoped to its assignee, on the
 * manage ability.
 *
 * $modelClass, $modelUpdatedTimestamp, and the Add New target
 * URLs are pre-resolved here so the blade carries no
 * get_class(), strtotime(), or admin_url() calls.
 *
 * The signed-in account, its tier badge included, belongs to
 * x-tssg.account-menu rather than to this component.
 */
class AdminHeader extends Component
{
    public string $pageType;
    public string $title;
    public string $subtitle;
    public $model;
    public ?string $listUrl;
    public bool $isDeleted;
    public array $addNewOptions;
    public ?array $singleAddNewOption;
    public array $resolvedListActions;
    public ?array $headerAction;
    public string $activeNavSlug;
    public string $brandLogoUrl;
    public string $productName;
    /** Plain half of the brand lockup: the company name. */
    public string $wordmarkLead;
    /** Italic half: what follows the company name in the product name (Works, or Works Pro). */
    public string $wordmarkTail;
    /** The active app's label after the wordmark (Works · CRM); '' with no app. */
    public string $activeAppLabel;
    public string $settingsUrl;
    public ?string $modelUpdatedAt;
    public int $modelUpdatedTimestamp;
    public string $modelClass;
    public string $titleIcon;

    protected array $headerActions;
    protected ?string $backLabelOverride;
    protected array $navItems;
    protected string $currentSlug;

    public function __construct(
        string  $pageType       = 'dashboard',
        string  $title          = '',
        string  $subtitle       = '',
                $model          = null,
        ?string $listUrl        = null,
        bool    $isDeleted      = false,
        array   $addNewOptions  = [],
        array   $headerActions  = [],
        array   $listActions    = [],
        ?array  $headerAction   = null,
        ?string $backLabel      = null
    ) {
        $this->pageType      = $pageType;
        $this->model         = $model;
        $this->listUrl       = $listUrl;
        $this->isDeleted     = $isDeleted;
        $this->currentSlug   = (string) ($GLOBALS['plugin_page'] ?? '');
        $this->addNewOptions = $this->resolveAddNewOptions($addNewOptions);
        $this->headerActions = $headerActions;
        $this->resolvedListActions = $this->resolveListActions($listActions);
        $this->headerAction      = $headerAction;
        $this->backLabelOverride = $backLabel;

        $this->singleAddNewOption = count($this->addNewOptions) === 1
            ? $this->addNewOptions[0]
            : null;

        $this->title    = $title ?: $this->resolveTitle();
        $this->subtitle = $subtitle ?: $this->resolveSubtitle();

        $this->navItems      = $this->resolveNavItems();
        $this->activeNavSlug = HeaderRegistry::resolveActiveSlug($this->currentSlug, $listUrl);

        $this->brandLogoUrl = AssetConfig::brandMark();
        $this->productName  = Edition::name();

        $company = Vendor::COMPANY;
        $name    = Edition::name();

        $this->wordmarkLead = str_starts_with($name, $company . ' ') ? $company : '';
        $this->wordmarkTail = trim(substr($name, strlen($this->wordmarkLead)));

        $app = Apps::get(Apps::active());

        $this->activeAppLabel = $app !== null ? $app::LABEL : '';
        $this->settingsUrl    = admin_url('admin.php?page=tssg-settings');

        $this->modelUpdatedAt        = $model?->updated_at ?? null;
        $this->modelUpdatedTimestamp = ($this->modelUpdatedAt
            && $this->modelUpdatedAt !== '0000-00-00 00:00:00')
            // updated_at is the site's clock; "Last saved" counts from
            // a real timestamp.
            ? (int) get_gmt_from_date($this->modelUpdatedAt, 'U')
            : 0;
        $this->modelClass = $model ? get_class($model) : '';

        $this->titleIcon = $this->resolveTitleIcon();
    }

    /**
     * The active app's nav items the current user can open. Each
     * module's tier comes from the Access nav map.
     */
    protected function resolveNavItems(): array
    {
        return array_values(array_filter(
            HeaderRegistry::getNavItems(Apps::active()),
            fn ($item) => Access::can(Access::capabilityForNavSlug($item['slug']))
        ));
    }

    /**
     * Add New options with their target resolved, so the blade
     * prints a link instead of assembling one. Controllers pass
     * [label, slug]; an option that already carries a url keeps it.
     * The target is the signed new-record URL, since opening an
     * edit page with no id writes a draft.
     *
     * An option belongs to the app whose page it opens (its app
     * key, else the owner of its slug). One whose app is not
     * installed, or not granted to the person, is dropped. On a
     * page two apps share, the page's own options go with the page
     * and stay under every app that places it, so Invoices under
     * Books offers Invoice; an option written for one app says so
     * in its app key and stays under that app alone, so the same
     * list offers nothing from Proposals there (APPS.md).
     *
     * An option may name the license feature its record type
     * needs. On a license that lacks it the option stays in the
     * menu, marked locked: the link still opens the module's
     * locked page (the edit controller writes no draft first),
     * so the click converts instead of confusing. On a build that
     * does not carry the module at all the option is dropped: the
     * one Pro page does the selling there. The lock itself is
     * drawn by a partial the free build strips, so the flag is
     * only ever true where that partial exists.
     */
    protected function resolveAddNewOptions(array $options): array
    {
        $shared = count(Apps::ownersOf($this->currentSlug)) > 1;
        $active = Apps::active();

        $options = array_filter(
            $options,
            static function (array $option) use ($shared, $active) {
                $slug = (string) ($option['slug'] ?? '');

                if (ProOverviewController::handles($slug)) {
                    return false;
                }

                $named = (string) ($option['app'] ?? '');
                $app   = $named !== '' ? $named : (Apps::ownerOf($slug) ?? '');

                if ($app === '') {
                    return true;
                }

                if (!Apps::has($app) || !Access::hasApp($app)) {
                    return false;
                }

                return !$shared || $named === '' || $named === $active;
            }
        );

        return array_values(array_map(
            function (array $option) {
                $feature = (string) ($option['feature'] ?? '');

                return $option + [
                    'url'    => AbstractEditController::newRecordUrl($option['slug']),
                    'locked' => $feature !== '' && Access::carries($feature) && !Access::allows($feature),
                ];
            },
            $options
        ));
    }

    /**
     * List actions the current user can invoke. Each action is
     * [id, label, icon, cap]; controllers own the list, the
     * header only filters by tier, mirroring resolveNavItems.
     */
    protected function resolveListActions(array $listActions): array
    {
        return array_values(array_filter(
            $listActions,
            fn ($action) => empty($action['cap']) || Access::can($action['cap'])
        ));
    }

    /**
     * Nav items with a pre-computed showSep flag for section dividers
     * and the module's inline icon name.
     *
     * Eliminates the need for @php tracking variables in the blade.
     * titleIcon is the same line icon the context bar and row badges
     * use, so a module reads the same everywhere it appears; the
     * dashicon on the registry entry drives nothing here. An
     * unregistered slug yields an empty name and the blade skips it.
     */
    public function navItemsWithSeparators(): array
    {
        $result = [];
        $prevSection = null;

        foreach ($this->navItems as $item) {
            $item['showSep'] = $prevSection !== null
                && $prevSection !== $item['section'];
            $item['titleIcon'] = HeaderRegistry::titleIcon($item['slug']);
            $result[] = $item;
            $prevSection = $item['section'];
        }

        return $result;
    }

    /**
     * Resolve header actions for the edit context bar. Trash
     * and restore render only when the user holds the model's
     * delete tier and may manage the record (Access::canActOn(),
     * which answers true for unscoped models), so a service log's
     * trash shows only to managers and its service lead. Other
     * action types pass through.
     */
    public function resolvedActions(): array
    {
        if (!$this->model || !$this->model->id) {
            return [];
        }

        if ($this->isDeleted) {
            $actions = [['type' => 'restore']];
        } elseif (!empty($this->headerActions)) {
            $actions = $this->headerActions;
        } else {
            $actions = [['type' => 'trash']];
        }

        return array_values(array_filter($actions, function ($action) {
            if (!in_array($action['type'] ?? '', ['trash', 'restore'], true)) {
                return true;
            }

            return $this->modelClass !== ''
                && Access::can(Access::deleteCapabilityForModel($this->modelClass))
                && (!is_object($this->model) || Access::canActOn($this->model, 'manage'));
        }));
    }

    protected function resolveTitle(): string
    {
        if ($this->model) {
            if (method_exists($this->model, 'displayTitle')) {
                return $this->model->displayTitle();
            }
            return $this->model->title ?: 'New Record';
        }

        return match ($this->pageType) {
            'dashboard' => 'Dashboard',
            'settings'  => 'Settings',
            default     => '',
        };
    }

    /**
     * Inline-icon name for the context title. Settings and
     * dashboard are fixed; edit pages prefer a per-model override
     * (e.g. commercial clients), then fall back to the active nav
     * module's icon, which also covers list pages.
     */
    protected function resolveTitleIcon(): string
    {
        if ($this->pageType === 'settings')  return 'settings';
        if ($this->pageType === 'dashboard') return 'dashboard';

        if ($this->modelClass !== '') {
            $byModel = HeaderRegistry::iconForModelClass($this->modelClass);
            if ($byModel !== '') {
                return $byModel;
            }
        }

        return HeaderRegistry::titleIcon($this->activeNavSlug);
    }

    protected function resolveSubtitle(): string
    {
        if (!$this->model) {
            return '';
        }

        $short = substr(get_class($this->model), strrpos(get_class($this->model), '\\') + 1);
        return trim(preg_replace('/([A-Z])/', ' $1', $short));
    }

    public function navUrl(string $slug): string
    {
        return admin_url('admin.php?page=' . $slug);
    }

    public function isActiveItem(array $item): bool
    {
        return $item['slug'] === $this->activeNavSlug;
    }

    public function hasAddNewDropdown(): bool
    {
        return count($this->addNewOptions) > 1;
    }

    public function backLabel(): string
    {
        if ($this->backLabelOverride !== null && $this->backLabelOverride !== '') {
            return $this->backLabelOverride;
        }

        if (!$this->listUrl) {
            return 'Back';
        }

        parse_str(wp_parse_url($this->listUrl, PHP_URL_QUERY) ?? '', $params);
        $listSlug = $params['page'] ?? '';

        $item = HeaderRegistry::get($listSlug);
        return $item ? $item['label'] : 'Back';
    }

    public function showSettingsIcon(): bool
    {
        return $this->pageType !== 'settings';
    }

    public function render()
    {
        return 'admin.components.admin-header';
    }
}

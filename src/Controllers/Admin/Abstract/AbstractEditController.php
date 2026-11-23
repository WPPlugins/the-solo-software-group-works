<?php
// src/Controllers/Admin/Abstract/AbstractEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Abstract;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Traits\LinksNewRecord;
use TSSG\Works\Model\AbstractModel;

/**
 * Base for admin edit pages.
 *
 * Creates a draft on a first visit (no ID, reached through the
 * signed link newRecordUrl() builds), then redirects to the edit
 * URL. Concrete subclasses override afterModelLoaded() for extra
 * view data.
 *
 * Layout-level view vars (modelClass, deletedAgo) are
 * resolved here so blade templates carry no PHP function
 * calls (get_class, human_time_diff, strtotime).
 */
abstract class AbstractEditController extends AbstractController
{
    use GatesLicensedModules;
    use LinksNewRecord;
  
    public function register(): void
    {
        parent::register();
        add_action('admin_init', [$this, 'preLoad']);
    }

    /**
     * Create a draft and redirect when no ID is present, and close
     * out an Add New round trip when one comes back.
     *
     * Both branches redirect, so both belong here on admin_init
     * rather than in render: render is the submenu page callback and
     * WordPress has already sent the admin head by then, which would
     * leave a refused Location header and a half-written page.
     *
     * WordPress enforces the page capability itself before admin_init
     * on admin.php, and admin_menu never fires on admin-ajax.php, so
     * the gate on entry restates what already holds. It puts the
     * guard here, beside the writes it protects, where a reader can
     * see it.
     */
    public function preLoad(): void
    {
        if (!is_admin() || wp_doing_ajax() || !current_user_can($this->capability())) {
            return;
        }

        // Core resolved the page slug from the request before
        // admin_init fired (wp-admin/admin.php sets $plugin_page first).
        if (($GLOBALS['plugin_page'] ?? '') !== $this->menuSlug()) {
            return;
        }

        // A page of an app the person may not enter writes nothing
        // either; refuseWithoutApp() has refused the request.
        if (!$this->appAllowed()) {
            return;
        }

        // A locked module writes nothing. Without this an Add New
        // click on a Free license inserted the draft here and only
        // then met the locked page in render(), leaving an orphan
        // record behind every visit.
        if (!$this->licenseAllows()) {
            return;
        }

        // Read-only here: with an id the visit opens a record (the
        // inbound link it may apply verifies its own nonce in
        // inboundLink()); without one it creates a draft, below,
        // behind the signed link's nonce.
        $id = absint($_GET['id'] ?? 0);

        if ($id > 0) {
            if ($this->hasInboundLink()) {
                $model = $this->loadModel($id);

                if ($model) {
                    $this->applyInboundLink($model);
                }
            }

            return;
        }

        $this->createDraftFromSignedLink();
    }

    /**
     * No id: this visit creates a draft, so the link that brought it
     * here has to be one newRecordUrl() minted. A bare URL (a
     * bookmark, a guessed address, a forged link) opens the list and
     * writes nothing. The nonce is the first thing read; the prefill
     * values ride the same signed link and are read beside the check
     * that admits them, and newModel() only receives them.
     */
    private function createDraftFromSignedLink(): void
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), self::newRecordNonceAction($this->menuSlug()))) {
            wp_safe_redirect(admin_url('admin.php?page=' . ($this->listMenuSlug() ?? self::PARENT_SLUG)));
            exit;
        }

        $prefill = [];

        foreach ($this->prefillParams() as $param) {
            if (isset($_GET[$param]) && $_GET[$param] !== '') {
                $prefill[$param] = sanitize_text_field(wp_unslash((string) $_GET[$param]));
            }
        }

        $model = $this->newModel($prefill);

        if (!$model->id) {
            wp_die('Failed to create new model.');
        }

        // A picker that sent us here to create a record needs its
        // round-trip params to survive this redirect, or the new page
        // lands with no way back.
        wp_safe_redirect(add_query_arg(
            array_merge(
                ['page' => $this->menuSlug(), 'id' => $model->id],
                $this->returnParams()
            ),
            admin_url('admin.php')
        ));
        exit;
    }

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

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $id = absint($_GET['id'] ?? 0);

        if ($id === 0) {
            wp_die('No ID provided.');
        }

        $model = $this->loadModel($id);

        if (!$model) {
            wp_die('Record not found.');
        }

        $isDeleted  = $model->isDeleted();
        $listUrl    = $this->resolveBackUrl($model);
        $modelClass = get_class($model);

        $viewData = array_merge([
            'model'         => $model,
            'modelClass'    => $modelClass,
            'pageTitle'     => $this->pageTitle(),
            'isDeleted'     => $isDeleted,
            'deletedAgo'    => $this->resolveDeletedAgo($model, $isDeleted),
            'listUrl'       => $listUrl,
            'headerActions' => $this->getHeaderActions($model, $isDeleted),
            'canRestore'    => Access::can(Access::deleteCapabilityForModel($modelClass))
                && Access::canActOn($model, 'manage'),
            'canHardDelete' => Access::canHardDelete(),
            'flashNotice'   => $this->resolveFlashNotice(),
            'appPanels'     => $this->appSidebarPanels(),
        ], $this->afterModelLoaded($model));

        tssg_works_display_view($this->viewPath(), $viewData);
    }

    /** @return array<string, mixed> */
    protected function afterModelLoaded(AbstractModel $model): array
    {
        return [];
    }

    /**
     * Header action buttons. Override for model-specific
     * actions (reset-stock, resend, etc.).
     */
    protected function getHeaderActions(
        AbstractModel $model,
        bool $isDeleted
    ): array {
        $actions = $isDeleted ? [] : [['type' => 'trash']];

        return array_merge($this->doneAction($model), $actions);
    }

    /**
     * Done button for a record opened from another page's picker.
     * Empty when this page was not opened that way.
     *
     * Merged ahead of the record's own actions, though a subclass
     * that unshifts its own (the client pages add vCard or import)
     * will sit ahead of it.
     *
     * @return array<int, array<string, string>>
     */
    protected function doneAction(AbstractModel $model): array
    {
        $url = $this->doneUrl($model);

        return $url === ''
            ? []
            : [['type' => 'done', 'url' => $url]];
    }

    /**
     * Back URL for the header. Override for controllers
     * needing context-aware navigation (e.g. promo codes
     * returning to their linked campaign).
     */
    protected function resolveBackUrl(AbstractModel $model): ?string
    {
        $slug = $this->listMenuSlug();
        return $slug ? admin_url('admin.php?page=' . $slug) : null;
    }

    protected function loadModel(int $id): ?AbstractModel
    {
        $class = $this->modelClass();
        return $class::find($id);
    }

    /**
     * The URL that opens an edit page with no id, which creates a
     * draft. It is signed because the click writes a record:
     * preLoad() verifies the nonce before it creates anything, and
     * an unsigned URL lands on the list instead. Every Add New link
     * (the header menu, a picker's Add New, a client's Create
     * Proposal) is built here so minting and checking sit together.
     *
     * Built with add_query_arg rather than wp_nonce_url(), which
     * esc_html()s its result; the templates print the URL through
     * esc_url() and would double-escape it.
     *
     * @param string                    $slug The edit page's menu slug
     * @param array<string, int|string> $args Prefill and round-trip params
     */
    public static function newRecordUrl(string $slug, array $args = []): string
    {
        return add_query_arg(
            ['page' => $slug] + $args + ['_wpnonce' => wp_create_nonce(self::newRecordNonceAction($slug))],
            admin_url('admin.php')
        );
    }

    private static function newRecordNonceAction(string $slug): string
    {
        return 'tssg_new_' . $slug;
    }

    /**
     * Create the draft a no-id visit lands on. $prefill holds the
     * request values preLoad() read for prefillParams(), sanitized
     * to text; each is then held to the model's own rules, as the
     * autosave would hold it (accepted()).
     *
     * @param array<string, string> $prefill param => value
     */
    protected function newModel(array $prefill): AbstractModel
    {
        $class        = $this->modelClass();
        $model        = new $class();
        $model->draft = true;

        foreach ($this->accepted($class, $prefill) as $param => $value) {
            $model->{$param} = $value;
        }

        $this->afterPrefill($model);

        $model->save();
        return $model;
    }

    /**
     * The prefill values the model's own rules take, each sanitized and
     * validated as the autosave would, on a draft that holds all of them,
     * so a rule that reads another field (a job of the client named)
     * sees it. One refused is dropped and the draft starts without it.
     * The signed link admits the page, not the values riding on it:
     * until pass 5 of the security review a value added to it by hand
     * reached the table unchecked, a bill to a team member, an expense
     * for an archived vendor, a job of another client, a second account
     * of one name (R3 F10).
     *
     * @param class-string<AbstractModel> $class
     * @param array<string, string>       $prefill
     * @return array<string, mixed>
     */
    private function accepted(string $class, array $prefill): array
    {
        $probe        = new $class();
        $probe->draft = true;

        $clean = [];
        foreach ($prefill as $param => $value) {
            $clean[$param]   = $probe->sanitizeField($param, $value);
            $probe->{$param} = $clean[$param];
        }

        foreach ($clean as $param => $value) {
            if ($probe->validateField($param, $value) !== true) {
                unset($clean[$param]);
            }
        }

        return $clean;
    }

    /**
     * Hook for derived defaults after GET prefill, before the
     * draft's first save (e.g. seeding contact_id from a
     * prefilled client). No-op by default.
     */
    protected function afterPrefill(AbstractModel $model): void
    {
    }

    /**
     * Query params applied to a fresh draft before save. Lets
     * other pages deep-link into a new record with context,
     * e.g. client_id=N from a client's action panel, carried by
     * the signed link newRecordUrl() builds. Values pass through
     * the model's own sanitizer pipeline on set.
     *
     * @return string[]
     */
    protected function prefillParams(): array
    {
        return [];
    }

    protected function listMenuSlug(): ?string
    {
        return null;
    }

    /** An edit page sits under the list its back link leads to. */
    public function underSlug(): string
    {
        return (string) ($this->listMenuSlug() ?? '');
    }
}

<?php
// src/Controllers/Admin/Abstract/AbstractViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Abstract;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;

/**
 * Base for read-only single-record view pages.
 * No draft creation, no header actions.
 *
 * The page tier is WordPress's check, made before render().
 * Records scoped to their assignee (visits and logs, whose
 * controllers answer gatesRecordAccess()) are checked again once
 * loaded, through Access::canActOn(); it answers true for every
 * other model, so their pages open on the tier alone.
 *
 * That check runs on admin_init (refuseUnviewable()), before the
 * admin header has sent its 200, so a refusal is a real 403. A
 * missing id and a forbidden one get the same answer there, so the
 * page cannot be used to learn which visit or log ids exist. The
 * check in render() stays as a backstop.
 */
abstract class AbstractViewController extends AbstractController
{
    use GatesLicensedModules;

    /** The one refusal for a scoped record that is missing or not the viewer's. */
    private const UNVIEWABLE = 'This record does not exist, or you do not have permission to view it.';

    public function register(): void
    {
        parent::register();
        add_action('admin_init', [$this, 'refuseUnviewable']);
    }

    /**
     * Whether this page's model is scoped by Access::canActOn(), so
     * a missing record and a forbidden one must read alike. Off by
     * default: the other view pages keep "not found".
     */
    protected function gatesRecordAccess(): bool
    {
        return false;
    }

    /**
     * Refuse a scoped record the viewer may not see, with a 403,
     * while headers can still be sent. Entry gates as
     * AbstractEditController::preLoad(): this page, its tier, its
     * license. render() reports a missing id itself.
     */
    public function refuseUnviewable(): void
    {
        if (!$this->gatesRecordAccess()) {
            return;
        }

        if (!is_admin() || wp_doing_ajax() || !current_user_can($this->capability())) {
            return;
        }

        if (($GLOBALS['plugin_page'] ?? '') !== $this->menuSlug()) {
            return;
        }

        // refuseWithoutApp() refuses a page of an app the person may
        // not enter; nothing to decide here.
        if (!$this->appAllowed()) {
            return;
        }

        if (!$this->licenseAllows()) {
            return;
        }

        $id = absint($_GET['id'] ?? 0);

        if (!$id) {
            return;
        }

        $class = $this->modelClass();
        $model = $class::find($id);

        if (!$model || !Access::canActOn($model, 'view')) {
            self::dieUnviewable();
        }
    }

    /**
     * The 403 for a scoped record. It carries a way back: a Servicer
     * has no toolbar, and a reminder link opened in a fresh tab has
     * no history to go back to. The dashboard opens for every tier.
     */
    private static function dieUnviewable(): void
    {
        wp_die(esc_html(self::UNVIEWABLE), 'Access denied', [
            'response'  => 403,
            'link_url'  => esc_url(admin_url('admin.php?page=tssg-works')),
            'link_text' => 'Back to the dashboard',
        ]);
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

        if (!$id) {
            wp_die(esc_html($this->modelLabel() . ' ID not provided.'));
        }

        $class = $this->modelClass();
        $model = $class::find($id);

        // Backstop for refuseUnviewable(), which has already
        // answered both of these with a 403 on a scoped page.
        if (!$model && $this->gatesRecordAccess()) {
            self::dieUnviewable();
        }

        if (!$model) {
            wp_die(esc_html($this->modelLabel() . ' not found.'));
        }

        if (!Access::canActOn($model, 'view')) {
            self::dieUnviewable();
        }

        // A trashed log or task opens here too (its Servicer or
        // lead is sent to it), and the layout's trash banner reads
        // deletedAgo.
        $viewData = array_merge([
            'model'      => $model,
            'modelClass' => get_class($model),
            'pageTitle'  => $this->pageTitle(),
            'listUrl'    => $this->resolveBackUrl($model),
            'deletedAgo' => $this->resolveDeletedAgo($model, $model->isDeleted()),
            'appPanels'  => $this->appSidebarPanels(),
        ], $this->afterModelLoaded($model));

        tssg_works_display_view($this->viewPath(), $viewData);
    }

    /** @return array<string, mixed> */
    protected function afterModelLoaded(AbstractModel $model): array
    {
        return [];
    }

    /** Override for context-aware back navigation. */
    protected function resolveBackUrl(AbstractModel $model): string
    {
        return admin_url('admin.php?page=' . $this->backSlug());
    }

    abstract protected function backSlug(): string;

    /** A view sits under the page its back link leads to. */
    public function underSlug(): string
    {
        return $this->backSlug();
    }

    protected function modelLabel(): string
    {
        return 'Record';
    }
}

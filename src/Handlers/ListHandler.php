<?php
// src/Handlers/ListHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\AbstractMessage;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailboxMember;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Model\MailThread;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Components\RecordList;
use TSSG\Works\Crm\Repository\ServiceLogRepository;
use TSSG\Works\Crm\Repository\ServiceVisitRepository;
use TSSG\Works\Utils\Pagination\PaginationRequest;
use TSSG\Works\Utils\Pagination\Paginator;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Service\FlashNotices;
use TSSG\Works\Components\ListDisplay;
use TSSG\Works\Utils\Log;

/**
 * Shared AJAX handler for all list pages.
 *
 * Handles pagination, search, delete, restore, hard delete,
 * bulk operations, and view-count refreshes. Supports custom
 * row templates (whitelisted) for non-standard list layouts.
 *
 * Mutations resolve each id with findAny() rather than the
 * type-scoped find(), so unified lists (clients, proposals,
 * jobs, notifiers) can act on every subtype in their shared
 * table. Bulk results report okIds and failedIds so the
 * client can remove only confirmed rows and surface failures.
 *
 * Service visits and logs are scoped to the viewer in every read
 * (pagination and both count paths), and each mutation checks
 * Access::canActOn() on the record it loaded before it writes.
 *
 * A model an app owns (Apps::ownerOfClass()) is behind that app's
 * grant, the door the app's pages and handlers stand behind; every
 * action here takes the posted class, so each asks after its tier
 * check (ROLES.md, App grants). A bulk trash or Delete Forever
 * answers each refused record's deleteRefusal() sentence beside
 * the ids, so the bulk bar can say why a row stayed (LISTS.md,
 * Bulk Actions Bar).
 */
class ListHandler
{
    public const NONCE_PARTIAL     = 'tssg_list_partial';
    public const NONCE_DELETE      = 'tssg_list_delete';
    public const NONCE_BULK        = 'tssg_list_bulk_delete';
    public const NONCE_BOT         = 'tssg_bot_search';
    public const NONCE_RESTORE     = 'tssg_list_restore';
    public const NONCE_HARD_DELETE = 'tssg_list_hard_delete';
    public const NONCE_COUNTS      = 'tssg_list_counts';

    /**
     * Seconds a bulk restore spends bringing restored services'
     * schedules back inline; services reached after it owe theirs to
     * the next tick.
     */
    private const RESTORE_VISIT_BUDGET = 5.0;

    /**
     * Core's custom row templates; with each installed app's
     * rowTemplates() they are the only blade paths a posted
     * row_template may name (rowTemplates()), which prevents
     * arbitrary template injection from POST.
     */
    private const ROW_TEMPLATES = [
        'admin.modules.messaging.sent-log-rows',
        'admin.modules.messaging.inbound-log-rows',
        'admin.modules.messaging.consent-log-rows',
        'admin.partials.activity-log-rows',
        'admin.modules.messaging.queue-log-rows',
        'admin.modules.ai.ai-log-rows',
    ];

    /** The wp_ajax actions and the methods that serve them. */
    private const ACTIONS = [
        'tssg_list_partial'     => 'handlePartial',
        'tssg_list_delete'      => 'handleDelete',
        'tssg_list_bulk_delete' => 'handleBulkDelete',
        'tssg_list_bot_search'  => 'handleBotSearch',
        'tssg_list_restore'     => 'handleRestore',
        'tssg_list_hard_delete' => 'handleHardDelete',
        'tssg_list_counts'      => 'handleGetCounts',
        'tssg_list_tab_counts'  => 'handleTabCounts',
    ];

    /** @return string[] */
    public static function registeredActions(): array
    {
        return array_keys(self::ACTIONS);
    }

    public static function register(): void
    {
        foreach (self::ACTIONS as $action => $method) {
            add_action('wp_ajax_' . $action, [self::class, $method]);
        }
    }

    protected static function nonceKey(string $action): string
    {
        return match ($action) {
            'partial'     => self::NONCE_PARTIAL,
            'delete'      => self::NONCE_DELETE,
            'bulk'        => self::NONCE_BULK,
            'bot'         => self::NONCE_BOT,
            'restore'     => self::NONCE_RESTORE,
            'hard_delete' => self::NONCE_HARD_DELETE,
            'counts'      => self::NONCE_COUNTS,
            default       => 'tssg_list',
        };
    }

    /**
     * The posted filter map, only if it is the one the server
     * rendered.
     *
     * FilterCollection::fromPost walks this map and treats each
     * key as a column name, so an unverified map lets the caller
     * filter on any column the regex accepts, public_token
     * included. The controller already computed the legitimate
     * map and ListDisplay signed it; this checks the signature
     * and returns an empty map on any mismatch. Filtering stops
     * working, which is visible, rather than widening, which is
     * not.
     *
     * @param  mixed  $filters   The posted map: an array, or its JSON
     * @param  string $signature The posted signature
     * @return array<string, string>
     */
    private static function verifiedFilterMap(mixed $filters, string $signature): array
    {
        $raw = is_array($filters)
            ? $filters
            : (json_decode((string) $filters, true) ?? []);

        if (!is_array($raw) || $raw === []) {
            return [];
        }

        if ($signature === '' || !hash_equals(ListDisplay::signFilterMap($raw), $signature)) {
            Log::debug('[ListHandler] filter map signature mismatch, filters dropped');
            return [];
        }

        return $raw;
    }

    /**
     * The posted column config, only if it is the one the server
     * rendered.
     *
     * RecordList calls the callback and badge_value entries as
     * model methods, so an unverified config lets the caller run
     * any public zero-argument method on every row. ListDisplay
     * signed the config it printed; a mismatch here yields an
     * empty config, which RecordList replaces with its defaults.
     */
    private static function verifiedColumns(array $posted, string $signature): array
    {
        $columns = ListDisplay::normalizeColumns($posted);

        if ($columns === [] || $signature === '') {
            return [];
        }

        if (!hash_equals(ListDisplay::signColumns($columns), $signature)) {
            Log::debug('[ListHandler] columns signature mismatch, default columns used');
            return [];
        }

        return $columns;
    }

    /**
     * Narrow a read to the viewer's own rows for the models that
     * carry a row scope: service visits and service logs (Part 5),
     * and any model that answers for itself through ScopesLists (an
     * app's field-tier records). Every other model passes through.
     * The controller's forced filter is not enough on its own, since
     * a partial re-paginates from posted values. Takes only the
     * validated class and the current user, so the entry point that
     * read the request keeps its own nonce check.
     */
    private static function scopeFilters(string $modelClass, FilterCollection $filters): FilterCollection
    {
        if (is_a($modelClass, ServiceVisit::class, true)) {
            return (new ServiceVisitRepository())->scopeToAssignee($filters, get_current_user_id());
        }

        if (is_a($modelClass, ServiceLog::class, true)) {
            return (new ServiceLogRepository())->scopeToAssignee($filters, get_current_user_id());
        }

        return Paginator::scopeToViewer($modelClass, $filters);
    }

    /**
     * Paginated list partial. Renders either a whitelisted
     * custom row template or the generic RecordList rows.
     */
    public static function handlePartial(): void
    {
        check_ajax_referer(self::nonceKey('partial'), 'nonce');
        $modelClass = self::getValidatedModelClass(sanitize_text_field(wp_unslash($_POST['model_class'] ?? '')));
        if (!current_user_can(Access::readCapabilityForModel($modelClass))) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }
        self::assertAppGrant($modelClass);

        $filterMap = self::verifiedFilterMap(
            isset($_POST['filters']) ? map_deep(wp_unslash($_POST['filters']), 'sanitize_text_field') : [],
            sanitize_text_field(wp_unslash($_POST['filters_sig'] ?? ''))
        );

        $post    = map_deep(wp_unslash($_POST), 'sanitize_text_field');
        $request = PaginationRequest::fromPost($post, $filterMap);
        self::scopeFilters($modelClass, $request->filters);
        $result  = Paginator::paginate($modelClass, $request);

        // Visit rows read each visit's service and log: load them
        // for the whole page at once, not per row
        if ($modelClass === ServiceVisit::class) {
            ServiceVisit::primeRelations($result->items);
        }

        $columns = [];
        if (!empty($_POST['columns'])) {
            $posted = is_array($_POST['columns'])
                ? map_deep(wp_unslash($_POST['columns']), 'sanitize_text_field')
                : map_deep(
                    (array) json_decode(sanitize_text_field(wp_unslash($_POST['columns'])), true),
                    'sanitize_text_field'
                );

            $columns = self::verifiedColumns(
                $posted,
                sanitize_text_field(wp_unslash($_POST['columns_sig'] ?? ''))
            );
        }

        $rowTemplate = sanitize_text_field(wp_unslash($_POST['row_template'] ?? ''));

        if ($rowTemplate !== '' && in_array($rowTemplate, self::rowTemplates(), true)) {
            $backSlug = sanitize_key(wp_unslash($_POST['back_slug'] ?? ''));

            $partialHtml = tssg_works_render_view($rowTemplate, [
                'items'    => $result->items,
                'columns'  => $columns,
                'backSlug' => $backSlug,
            ]);
        } else {
            $editSlugPrefix = sanitize_key(wp_unslash($_POST['edit_slug_prefix'] ?? 'tssg-'));

            $component = new RecordList(
                items:          $result->items,
                result:         $result,
                modelClass:     $modelClass,
                editSlugPrefix: $editSlugPrefix,
                columns:        $columns
            );

            $partialHtml = tssg_works_render_view('admin.partials.list-rows', $component->data());
        }

        echo wp_json_encode([
            'html'        => $partialHtml,
            'hasMore'     => $result->hasMorePages(),
            'totalPages'  => $result->totalPages(),
            'currentPage' => $result->currentPage,
            'totalItems'  => $result->total,
            'perPage'     => $result->perPage,
            'viewMode'    => $result->viewMode,
        ]);

        wp_die();
    }

    /**
     * Fresh view counts for default/drafts/trash tabs.
     */
    public static function handleGetCounts(): void
    {
        check_ajax_referer(self::nonceKey('counts'), 'nonce');
        $modelClass = self::getValidatedModelClass(sanitize_text_field(wp_unslash($_POST['model_class'] ?? '')));
        if (!current_user_can(Access::readCapabilityForModel($modelClass))) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }
        self::assertAppGrant($modelClass);

        $repo    = $modelClass::repo();
        $filters = self::scopeFilters($modelClass, new FilterCollection());

        wp_send_json_success([
            'default' => $repo->countFiltered($filters, 'default'),
            'drafts'  => $repo->countFiltered($filters, 'drafts'),
            'trash'   => $repo->countFiltered($filters, 'trash'),
        ]);
    }

    /**
     * Per-tab counts for tabbed list pages.
     *
     * POST 'tabs' is a JSON map of tab key to model class.
     * Response has the same keys with counts as values.
     */
    public static function handleTabCounts(): void
    {
        check_ajax_referer(self::nonceKey('counts'), 'nonce');
        if (!current_user_can(Access::CAP_CORE)) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }

        $tabs = json_decode(sanitize_text_field(wp_unslash($_POST['tabs'] ?? '{}')), true);

        if (!is_array($tabs) || empty($tabs)) {
            wp_send_json_error(['message' => 'Invalid or empty tabs payload']);
        }

        $out = [];

        foreach ($tabs as $key => $modelClass) {
            $key   = sanitize_key((string) $key);
            $clean = str_replace('\\\\', '\\', sanitize_text_field((string) $modelClass));

            if (!self::isListableModelClass($clean)) {
                $out[$key] = 0;
                continue;
            }

            $clean = self::declaredName($clean);

            // Tabs the user cannot open count as empty, and so does a
            // tab of an app the person holds no grant for.
            if (!current_user_can(Access::readCapabilityForModel($clean)) || !self::hasAppGrantFor($clean)) {
                $out[$key] = 0;
                continue;
            }

            $repo = $clean::repo();
            $out[$key] = $repo
                ? (int) $repo->countFiltered(self::scopeFilters($clean, new FilterCollection()), 'default')
                : 0;
        }

        wp_send_json_success($out);
    }

    // TODO: AI module bot search
    public static function handleBotSearch(): void
    {
        check_ajax_referer(self::nonceKey('bot'), 'nonce');
        if (!current_user_can(Access::CAP_CORE)) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }

        $userQuery = sanitize_text_field(wp_unslash($_POST['query'] ?? ''));

        if ($userQuery === '') {
            wp_send_json_error(['message' => 'No query provided']);
        }
    }

    /**
     * Soft-delete a single record (edit-page header trash).
     * Guards system notifiers. Returns a loud error the client
     * surfaces directly when the record can't be deleted.
     */
    public static function handleDelete(): void
    {
        check_ajax_referer(self::nonceKey('delete'), 'nonce');
        $modelClass = self::getValidatedModelClass(sanitize_text_field(wp_unslash($_POST['model_class'] ?? '')));
        if (!current_user_can(Access::deleteCapabilityForModel($modelClass))) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }
        self::assertAppGrant($modelClass);
        $id = absint($_POST['id'] ?? 0);

        if ($id <= 0) {
            wp_send_json_error(['message' => 'Invalid ID']);
        }

        $model = $modelClass::findAny($id);

        if (!$model) {
            wp_send_json_error(['message' => 'Record not found']);
        }

        if ($model instanceof AbstractMessage && $model->isSystem()) {
            wp_send_json_error([
                'message'   => 'System notifiers cannot be deleted.',
                'is_system' => true,
            ]);
        }

        if (!Access::canActOn($model, 'manage')) {
            wp_send_json_error(
                ['message' => 'You do not have permission to do that.'],
                403
            );
        }

        $refusal = $model->deleteRefusal();
        if ($refusal !== null) {
            wp_send_json_error(['message' => $refusal]);
        }

        if ($model->delete()) {
            wp_send_json_success(['id' => $id]);
        }

        wp_send_json_error(['message' => 'Failed to delete record.']);
    }

    /**
     * Restore one or more soft-deleted records. Each id loads with
     * findAny(), so it spans every subtype in a shared table and
     * restores through the model's own restore(). An id that does
     * not load, or whose restore() refuses, counts as failed.
     *
     * A restore is never confirmed up front, so the result has to
     * carry the whole message. Callers that update in place read
     * okIds and raise their own toast. Callers that reload send
     * flash=1, because a toast would not survive the navigation,
     * and pick the notice up on the far side.
     */
    public static function handleRestore(): void
    {
        check_ajax_referer(self::nonceKey('restore'), 'nonce');
        $modelClass = self::getValidatedModelClass(sanitize_text_field(wp_unslash($_POST['model_class'] ?? '')));
        if (!current_user_can(Access::deleteCapabilityForModel($modelClass))) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }
        self::assertAppGrant($modelClass);

        $ids = array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])));

        if (empty($ids)) {
            wp_send_json_error(['message' => 'No IDs provided']);
        }

        if (!$modelClass::repo()) {
            wp_send_json_error(['message' => 'Invalid model class']);
        }

        $okIds     = [];
        $failedIds = [];

        // A restored service brings its schedule back: it drops the
        // visits whose day passed in the trash, revives the reminders
        // still ahead and fills its horizon, up to a year of visits.
        // One id does that inline; a bulk restore does it only while
        // RESTORE_VISIT_BUDGET lasts and owes the rest to the next
        // tick (Service::restoreOwingVisits()), so the request stays
        // short. An owed service is restored all the same, and
        // reported so.
        $visitsBy = count($ids) > 1 ? microtime(true) + self::RESTORE_VISIT_BUDGET : null;

        // Through the model, so its restore() runs: schedules
        // reconcile, a service log moves its visit, and a log
        // whose visit already holds another live log is refused
        // and reported as not restored. A record the user may not
        // manage is reported the same way.
        foreach ($ids as $id) {
            $model = $modelClass::findAny($id);

            if (!$model || !Access::canActOn($model, 'manage')) {
                $failedIds[] = $id;
                continue;
            }

            $restored = $model instanceof Service && $visitsBy !== null && microtime(true) >= $visitsBy
                ? $model->restoreOwingVisits()
                : $model->restore();

            if ($restored) {
                $okIds[] = $id;
            } else {
                $failedIds[] = $id;
            }
        }

        if (!empty($_POST['flash'])) {
            self::pushRestoreNotice(count($okIds), count($failedIds));
        }

        wp_send_json_success([
            'okIds'     => $okIds,
            'failedIds' => $failedIds,
            'skipped'   => 0,
        ]);
    }

    /**
     * Leave a one-shot notice describing a completed restore, for
     * callers that reload rather than update in place.
     */
    private static function pushRestoreNotice(int $restored, int $failed): void
    {
        if ($restored === 0 && $failed === 0) {
            return;
        }

        $headline = $restored === 1
            ? 'Record restored'
            : $restored . ' records restored';

        $details = $failed > 0
            ? [$failed . ' could not be restored']
            : [];

        FlashNotices::push(
            $headline,
            $details,
            null,
            $failed > 0 ? 'warning' : 'success'
        );
    }

    /**
     * Permanently delete one or more records. Guards system notifiers.
     */
    public static function handleHardDelete(): void
    {
        check_ajax_referer(self::nonceKey('hard_delete'), 'nonce');
        $modelClass = self::getValidatedModelClass(sanitize_text_field(wp_unslash($_POST['model_class'] ?? '')));
        if (!current_user_can(Access::hardDeleteCapability())) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }
        self::assertAppGrant($modelClass);
        $ids = array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])));

        if (empty($ids)) {
            wp_send_json_error(['message' => 'No IDs provided']);
        }

        wp_send_json_success(self::runMutation($modelClass, $ids, true));
    }

    /**
     * Bulk soft-delete. Guards system notifiers.
     */
    public static function handleBulkDelete(): void
    {
        check_ajax_referer(self::nonceKey('bulk'), 'nonce');
        $modelClass = self::getValidatedModelClass(sanitize_text_field(wp_unslash($_POST['model_class'] ?? '')));
        if (!current_user_can(Access::deleteCapabilityForModel($modelClass))) {
            wp_send_json_error(['message' => 'You do not have permission to do that.'], 403);
        }
        self::assertAppGrant($modelClass);

        $ids = array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])));

        if (empty($ids)) {
            wp_send_json_success(['okIds' => [], 'failedIds' => [], 'skipped' => 0, 'refusals' => []]);
        }

        wp_send_json_success(self::runMutation($modelClass, $ids, false));
    }

    /**
     * Soft- or hard-delete a set of ids and report the outcome.
     *
     * Each id is resolved with findAny() so any subtype in a
     * shared table is handled, not just the page's entry model.
     * System notifiers are skipped (not failed); missing rows,
     * records the user may not manage (canActOn) and false
     * returns are failures. A record that refuses to go is a
     * failure too, and its deleteRefusal() sentence comes back
     * under its id, so the bar can say why ("EXP-000031 was billed
     * on INV-000042. Remove the invoice line first.").
     *
     * @return array{okIds: int[], failedIds: int[], skipped: int, refusals: array<int, string>}
     */
    private static function runMutation(string $modelClass, array $ids, bool $hard): array
    {
        $okIds     = [];
        $failedIds = [];
        $refusals  = [];
        $skipped   = 0;

        foreach ($ids as $id) {
            $model = $modelClass::findAny($id);

            if (!$model) {
                $failedIds[] = $id;
                continue;
            }

            if ($model instanceof AbstractMessage && $model->isSystem()) {
                $skipped++;
                continue;
            }

            // The row first, then the reason: a person who may not
            // manage a record is told nothing about it, where the
            // refusal's sentence once named another driver's trip and
            // the lock date to them.
            if (!Access::canActOn($model, 'manage')) {
                $failedIds[] = $id;
                continue;
            }

            // Delete Forever is the Trash view's and the Drafts view's.
            // A record that stands live goes to the trash first, which
            // is where its own rules are met: a posted document is
            // voided there. By request it could be deleted where it
            // stood, and its entry was left with no document behind it.
            $refusal = $hard && self::standsLive($model)
                ? 'This is not in the trash. Move it to the trash first; only a trashed record or a draft is deleted for good.'
                : $model->deleteRefusal();

            if ($refusal !== null) {
                $failedIds[] = $id;
                $refusals[$id] = $refusal;
                continue;
            }

            $done = $hard ? $model->forceDelete() : $model->delete();

            if ($done) {
                $okIds[] = $id;
            } else {
                $failedIds[] = $id;
            }
        }

        return [
            'okIds'     => $okIds,
            'failedIds' => $failedIds,
            'skipped'   => $skipped,
            'refusals'  => $refusals,
        ];
    }

    /**
     * Whether a record has a trash it is not in: its table carries
     * deleted_at, and the row is neither trashed nor a draft. A table
     * with no trash has only the one delete, which stays the model's
     * own to refuse (deleteRefusal()).
     */
    private static function standsLive(AbstractModel $model): bool
    {
        return array_key_exists('deleted_at', $model->toArray())
            && !$model->isDeleted()
            && !$model->isDraft();
    }

    /**
     * Whether the person holds the grant of the app that owns a
     * model class; core's own models have no owner and pass.
     */
    private static function hasAppGrantFor(string $modelClass): bool
    {
        $app = Apps::ownerOfClass($modelClass);

        return $app === null || Access::hasApp($app);
    }

    /** Refuse a class of an app the person may not enter, after the tier check has passed. */
    private static function assertAppGrant(string $modelClass): void
    {
        if (!self::hasAppGrantFor($modelClass)) {
            wp_send_json_error(['message' => 'You do not have access to the app this list belongs to.'], 403);
        }
    }

    /**
     * Validate and return the model class the action read from POST.
     */
    private static function getValidatedModelClass(string $raw): string
    {
        if (empty($raw)) {
            wp_send_json_error(['message' => 'Missing model class']);
        }

        $clean = str_replace('\\\\', '\\', $raw);

        if (!self::isListableModelClass($clean)) {
            wp_send_json_error(['message' => 'Invalid model class']);
        }

        return self::declaredName($clean);
    }

    /**
     * A class's name as it is declared. PHP takes a class name in any
     * letter case, and the tier maps and the app's namespace are read
     * by the exact one, so every action reads its class through here
     * before it asks either: a name in lower case once counted another
     * app's rows for a person without that app.
     */
    private static function declaredName(string $class): string
    {
        return (new \ReflectionClass($class))->getName();
    }

    /**
     * Whether a list action may name this class: a model, and not
     * a calendar entry or anything of Mail's. Only CalendarReconciler
     * writes calendar rows, and their lists and counts are the
     * calendar's own, so no list action reaches one. A mailbox's row
     * holds a password and is trashed by Mail\Mailboxes alone, which
     * empties it first. Its members, its conversations and its
     * emails are read through Mail's own handlers, which ask the
     * mailbox who may see them: a list action asks a tier alone, and
     * these sit at the lowest. So no list action trashes, restores
     * or reads any of them. The tab counts ask this too, since they
     * skip getValidatedModelClass().
     */
    private static function isListableModelClass(string $class): bool
    {
        if (!class_exists($class) || !is_subclass_of($class, AbstractModel::class)) {
            return false;
        }

        foreach ([CalendarEntry::class, Mailbox::class, MailboxMember::class, MailThread::class, MailItem::class] as $closed) {
            if (is_a($class, $closed, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> core's row templates, then each installed app's, built once */
    private static function rowTemplates(): array
    {
        static $templates = null;

        return $templates ??= Apps::merged('rowTemplates', self::ROW_TEMPLATES);
    }
}

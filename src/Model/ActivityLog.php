<?php
// src/Model/ActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Repository\ActivityLogRepository;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\ActivityLinkResolver;
use TSSG\Works\Utils\ClientIp;
use TSSG\Works\Crm\Model\AbstractClient;

/**
 * Polymorphic activity log entry.
 *
 * Records key events for any model. Used by proposals
 * first, reusable for invoices, projects, clients later.
 *
 * Client actors are snapshotted at write time: record()
 * resolves any client actor once and stores its name and
 * type in meta_json['actor'], so log entries keep the name
 * the client had when they acted and rendering needs no
 * lookups.
 *
 * Usage:
 *   ActivityLog::record($proposal, ProposalActivityLog::ACTION_SENT, 'Sent QUO-0003 to john@example.com for Acme Corp', [
 *       'links' => [
 *           ActivityLog::link('proposal', $proposal->id, 'QUO-0003', ['proposal_type' => 'quote']),
 *           ActivityLog::link('client', $client->id, 'Acme Corp', ['client_type' => 'commercial']),
 *       ],
 *   ]);
 */
class ActivityLog extends AbstractModel implements RowScoped
{
    // -- Cross-module action constants

    public const ACTION_CREATED        = 'created';
    public const ACTION_PRESET_APPLIED = 'preset_applied';
    public const ACTION_PRESET_UNDONE  = 'preset_undone';

    // -- Who may read an entry

    /**
     * An entry is its record's, so it is read by whoever may read
     * that record's module: the tier of the scoped log that lists
     * the entry's loggable class (activityScopes()) and the grant of
     * that log's app, which is what the module's own activity page
     * asks. Every ability answers alike: an entry is written by the
     * code alone, and the tier of anything else done to one (the
     * hub's delete) stays the caller's.
     *
     * The detail page opened on the core tier alone until pass 5 of
     * the security review, so an id read any entry: a ledger row to
     * a person the ledger's own page refuses, a vendor's entry to a
     * person without Books.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        return self::typeReadableBy((string) ($this->loggable_type ?? ''), $userId);
    }

    /**
     * Whether a person may read the entries of one loggable class:
     * its scoped log's tier and app where a scope lists it, the
     * read tier and app of the class itself where none does, and
     * the admin tier for a class this build no longer carries.
     */
    public static function typeReadableBy(string $loggableClass, int $userId): bool
    {
        $gate = self::scopedLogOf($loggableClass) ?? ltrim($loggableClass, '\\');

        if ($gate === '' || !class_exists($gate)) {
            return user_can($userId, Access::CAP_ADMIN);
        }

        return user_can($userId, Access::readCapabilityForModel($gate))
            && Apps::holds($gate, $userId);
    }

    /** The scoped log whose activityScopes() row lists a loggable class, or null. */
    private static function scopedLogOf(string $loggableClass): ?string
    {
        $loggableClass = ltrim($loggableClass, '\\');

        foreach (self::scopes() as $log => $classes) {
            if (in_array($loggableClass, $classes, true)) {
                return $log;
            }
        }

        return null;
    }

    public function formattedCreatedAt(): string
    {
        return $this->created_at
            ? gmdate('M j, Y g:i A', strtotime($this->created_at))
            : '--';
    }

    public function actionLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->action ?? ''));
    }

    // -- Link builder

    /**
     * Build a linkable entity reference for meta_json storage.
     *
     * @param string $type  Entity type (client, proposal, job, etc.)
     * @param int    $id    Entity ID
     * @param string $label Display text that appears in the description
     * @param array  $ctx   Type-specific context for URL resolution
     * @return array Structured link data for meta_json['links']
     */
    public static function link(string $type, int $id, string $label, array $ctx = []): array
    {
        return [
            'type'  => $type,
            'id'    => $id,
            'label' => $label,
            'ctx'   => $ctx,
        ];
    }

    // -- Static factory

    /**
     * Record an activity event for a model.
     *
     * Client actors with an ID are snapshotted into
     * meta_json['actor'] (name + client_type) so entries stay
     * accurate even if the client is later renamed or removed.
     *
     * @param AbstractModel $model     The model being logged
     * @param string        $action    Action key (created, sent, viewed, etc.)
     * @param string        $desc      Human-readable description
     * @param array|null    $meta      Optional metadata (stored as JSON)
     * @param string        $actorType Who performed it: admin, client, or system
     * @param int|null      $actorId   WP user ID or client ID
     */
    public static function record(
        AbstractModel $model,
        string $action,
        string $desc = '',
        ?array $meta = null,
        string $actorType = 'system',
        ?int $actorId = null
    ): ?self {
        if ($actorType === 'client' && $actorId && !isset($meta['actor'])) {
            $client = AbstractClient::resolveById($actorId);

            if ($client) {
                $meta = array_merge($meta ?? [], [
                    'actor' => [
                        'name'        => (string) ($client->title ?? ''),
                        'client_type' => (string) ($client->type ?? 'residential'),
                    ],
                ]);
            }
        }

        $entry = new self();
        $entry->loggable_type = get_class($model);
        $entry->loggable_id  = $model->id;
        $entry->action       = $action;
        $entry->description  = $desc;
        $entry->actor_type   = $actorType;
        $entry->actor_id     = $actorId;
        $entry->ip_address   = self::clientIp();
        $entry->meta_json    = $meta ? wp_json_encode($meta) : null;

        return $entry->save() ? $entry : null;
    }

    /**
     * Record an admin-initiated event using the current WP user.
     */
    public static function recordAdmin(
        AbstractModel $model,
        string $action,
        string $desc = '',
        ?array $meta = null
    ): ?self {
        $userId = get_current_user_id() ?: null;

        // Cron, webhooks, and public-action triggers land here
        // with no logged-in user; those are system events.
        return self::record(
            $model, $action, $desc, $meta,
            $userId ? 'admin' : 'system', $userId
        );
    }

    /**
     * Record a client-initiated event.
     */
    public static function recordClient(
        AbstractModel $model,
        string $action,
        string $desc = '',
        ?int $clientId = null,
        ?array $meta = null
    ): ?self {
        return self::record(
            $model, $action, $desc, $meta,
            'client', $clientId
        );
    }

    // -- Display helpers

    /**
     * Get the actor display name for the timeline.
     */
    public function actorName(): string
    {
        return match ($this->actor_type) {
            'admin'  => $this->adminName(),
            'client' => $this->clientActorName(),
            'system' => 'System',
            default  => 'Unknown',
        };
    }

    /**
     * Actor name wrapped in an admin link when the actor is a
     * client with a stored snapshot. Admin and system actors,
     * entries without a snapshot, and public-context renders
     * fall back to the plain escaped name.
     */
    public function linkedActorName(): HtmlString
    {
        $name = $this->actorName();

        if ($this->actor_type !== 'client' || !$this->actor_id || !is_admin()) {
            return new HtmlString(esc_html($name));
        }

        $clientType = $this->meta()['actor']['client_type'] ?? null;

        // Entries recorded before actor snapshots: resolve live.
        if ($clientType === null) {
            $client = AbstractClient::resolveById((int) $this->actor_id);

            if (!$client) {
                return new HtmlString(esc_html($name));
            }

            $clientType = $client->type ?? 'residential';
        }

        $url = ActivityLinkResolver::resolve('client', (int) $this->actor_id, [
            'client_type' => $clientType,
        ]);

        if (!$url) {
            return new HtmlString(esc_html($name));
        }

        return new HtmlString(
            '<a href="' . esc_url($url) . '" class="tssg-activity-link">'
            . esc_html($name) . '</a>'
        );
    }

    /**
     * Render the description with entity labels wrapped in admin links.
     *
     * Reads the links array from meta_json, finds each label in the
     * description text, and wraps the first occurrence in an <a> tag.
     * Only generates links in wp-admin context.
     *
     * Falls back to plain escaped description when no links are stored
     * or when rendering outside wp-admin.
     */
    public function linkedDescription(): HtmlString
    {
        $desc = $this->description ?: ($this->action ?? '');

        $links = $this->meta()['links'] ?? [];

        if (empty($links) || !is_admin()) {
            return new HtmlString(esc_html($desc));
        }

        // Escape the full string first, then replace labels with anchor tags.
        // Process longest labels first to avoid partial matches.
        usort($links, fn($a, $b) =>
            strlen($b['label'] ?? '') - strlen($a['label'] ?? '')
        );

        $escaped = esc_html($desc);

        foreach ($links as $link) {
            $label = $link['label'] ?? '';
            $type  = $link['type'] ?? '';
            $id    = (int) ($link['id'] ?? 0);
            $ctx   = $link['ctx'] ?? [];

            if (!$label || !$type || !$id) {
                continue;
            }

            $url = ActivityLinkResolver::resolve($type, $id, $ctx);
            if (!$url) {
                continue;
            }

            $escapedLabel = esc_html($label);
            $anchor = '<a href="' . esc_url($url) . '" class="tssg-activity-link">'
                    . $escapedLabel . '</a>';

            // Replace first occurrence only
            $pos = strpos($escaped, $escapedLabel);
            if ($pos !== false) {
                $escaped = substr_replace($escaped, $anchor, $pos, strlen($escapedLabel));
            }
        }

        return new HtmlString($escaped);
    }

    /**
     * Look up the admin display name for the timeline.
     * Cascades: CRM user setting -> WP display_name -> 'Admin'.
     */
    private function adminName(): string
    {
        if (!$this->actor_id) {
            return 'Admin';
        }

        $name = UserSettings::displayName((int) $this->actor_id);
        return $name !== '' ? $name : 'Admin';
    }

    /**
     * Client name from the write-time snapshot. Entries recorded
     * before snapshots existed resolve the live client, falling
     * back to the generic label when the client is gone.
     */
    private function clientActorName(): string
    {
        $name = (string) ($this->meta()['actor']['name'] ?? '');

        if ($name !== '') {
            return $name;
        }

        // Entries recorded before actor snapshots: resolve live.
        $client = AbstractClient::resolveById((int) $this->actor_id);

        return $client?->title ?: 'Client';
    }

    /**
     * Decoded meta data.
     */
    public function meta(): array
    {
        if (empty($this->meta_json)) {
            return [];
        }

        $decoded = json_decode($this->meta_json, true);
        return is_array($decoded) ? $decoded : [];
    }

    // -- Helpers

    private static function clientIp(): ?string
    {
        return ClientIp::get();
    }

    // -- ActivityLog entries don't use draft/delete workflow
    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /**
     * Count all entries for this scope.
     */
    public static function countAll(): int
    {
        $repo = static::repo();
        return $repo ? $repo->countAll() : 0;
    }

    // -- Filters for list page

    public static function getAvailableFilters(): array
    {
        return ['action'];
    }

    public static function getFilterOptions(string $filterName): array {
        return [];
    }

    /**
     * Recent activity entries for a given model.
     *
     * @return array<int, static>
     */
    public static function forModel(string $modelClass, int $modelId, int $limit = 10): array
    {
        return static::repo()?->findForModelPaginated($modelClass, $modelId, $limit) ?? [];
    }

    // -- Repo

    /**
     * The repository scoped to the loggable classes the app declares
     * for this log in activityScopes() (the CRM's six module logs);
     * unscoped for ActivityLog itself, the hub's omni view. One
     * instance per log class, as AbstractModel keeps one per
     * repository class, and each hydrates its rows as the log class
     * that asked, so a scoped log's own labels apply to its rows.
     */
    public static function repo(): ActivityLogRepository
    {
        static $repos = [];

        return $repos[static::class] ??= new ActivityLogRepository(self::scopes()[static::class] ?? [], static::class);
    }

    /**
     * Core's own scoped log, Mail's, then each app's.
     *
     * @return array<class-string, list<class-string>> scoped log class => its loggable classes, built once
     */
    private static function scopes(): array
    {
        static $scopes = null;

        return $scopes ??= Apps::merged('activityScopes', [
            MailActivityLog::class => [Mailbox::class],
        ]);
    }

    protected static function repositoryClass(): string
    {
        return ActivityLogRepository::class;
    }
}

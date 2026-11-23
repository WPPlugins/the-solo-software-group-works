<?php
// src/Components/RecordList.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;

/**
 * Record list component for all The Solo Software Group Works list pages.
 *
 * Handles:
 * - Checkbox column
 * - Title column (default: uses $model->title)
 * - Custom columns passed from blade
 * - Edit/Delete actions (hover reveal)
 * - Each column's place on the phone's card (cardRoles())
 *
 * Usage in blade:
 * <x-tssg.list-partial
 *     :items="$result->items"
 *     :result="$result"
 *     :model-class="$modelClass"
 *     :edit-slug-prefix="'tssg-client'"
 *     :columns="[ ... your custom columns ... ]"
 * />
 */
class RecordList extends Component
{
    /**
     * Where a column sits on the phone's card (LISTS.md, Cards on a
     * phone): the name on the first line; beside it at the right the
     * one thing the list is scanned for, a state pill or an amount;
     * a key value at the left or the right of a line below; a value
     * on a line of its own; or not on the card. A column declares
     * one as 'card'; cardRoles() gives the rest theirs.
     */
    public const CARD_PRIMARY = 'primary';
    public const CARD_ASIDE   = 'aside';
    public const CARD_START   = 'start';
    public const CARD_END     = 'end';
    public const CARD_WIDE    = 'wide';
    public const CARD_HIDE    = 'hide';

    /** The key values a card shows when its columns declare none. */
    private const CARD_VALUES = 4;

    /** Bookkeeping a card leaves off while it has two values that say more. */
    private const CARD_LAST = ['created_at', 'updated_at'];

    /** Columns whose values run past half a card's line, so they take a line of their own. */
    private const CARD_LONG = ['email'];

    public $items;
    public $result;
    public $modelClass;
    public $editSlugPrefix;
    public $columns;
    public string $viewMode;

    /** @var array<string, bool> edit page slug => whether the person may open it (opens()) */
    private array $opened = [];

    public function __construct(
        array $items,
        $result = null,
        string $modelClass = '',
        string $editSlugPrefix = 'tssg-',
        array $columns = []
    ) {
        $this->items          = $items;
        $this->result         = $result;
        $this->modelClass     = $modelClass;
        $this->editSlugPrefix = $editSlugPrefix;
        $this->columns        = $columns ?: $this->getDefaultColumns();
        $this->viewMode       = $result?->viewMode ?? 'default';
    }

    public function render()
    {
        return 'admin.components.record-list';
    }

    /**
     * Data passed to the blade template.
     * Includes viewMode so list-rows.blade.php can conditionally render
     * restore buttons or adjust delete button behavior if needed, and
     * modelType, the model's short class name (ResidentialClient for
     * TSSG\Works\Models\ResidentialClient), which the rows use for
     * their ids and classes. Computed here rather than in the template
     * because the template must not call a vendored helper: the
     * release build renames every one of them (bin/prefix-gate.php).
     */
    public function data(): array
    {
        return array_merge(parent::data(), [
            'viewMode'  => $this->viewMode,
            'modelType' => $this->modelClass === ''
                ? ''
                : substr((string) strrchr('\\' . $this->modelClass, '\\'), 1),
            'canDelete' => $this->modelClass !== ''
                && Access::can(Access::deleteCapabilityForModel($this->modelClass))
                && Apps::holds($this->modelClass),
            'cardClasses' => self::cardClasses($this->columns),
        ]);
    }

    /**
     * Whether a row leads to its record: the person may open the
     * page the row would open (Apps::opens()). A list an app places
     * from another app (Invoices under Books) is read by people who
     * do not hold the records' own app, and for them a row is a row,
     * not a link to a refusal. Asked once per page slug.
     */
    public function opens(AbstractModel $model): bool
    {
        $slug = $this->editSlug($model);

        return $this->opened[$slug] ??= Apps::opens($slug);
    }

    private static function isLong(string $key): bool
    {
        foreach (self::CARD_LONG as $word) {
            if (str_contains($key, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Each column's place on the phone's card, by key. What a column
     * declares stands. Of the rest: the name is the title column,
     * else the first; beside it goes the status badge, else the first
     * badge; the next four take the lines below in pairs, left then
     * right, an email address on a line of its own, who made the
     * record and when it was made or saved waiting behind every
     * other column; and any further column stays off the card, where
     * the record's own page shows it. A list whose best four are not
     * its first four declares them.
     *
     * @return array<string, string> column key => self::CARD_*
     */
    public static function cardRoles(array $columns): array
    {
        $declared = [];
        foreach ($columns as $col) {
            $role = (string) ($col['card'] ?? '');
            if ($role !== '' && isset($col['key'])) {
                $declared[(string) $col['key']] = $role;
            }
        }

        $keys    = array_map(static fn(array $col): string => (string) ($col['key'] ?? ''), $columns);
        $primary = array_search(self::CARD_PRIMARY, $declared, true);
        if ($primary === false) {
            $primary = in_array('title', $keys, true) ? 'title' : ($keys[0] ?? '');
        }

        $aside = array_search(self::CARD_ASIDE, $declared, true);
        if ($aside === false) {
            $aside = '';
            foreach ($columns as $col) {
                $key = (string) ($col['key'] ?? '');
                if (($col['render'] ?? '') !== 'badge' || $key === $primary || isset($declared[$key])) {
                    continue;
                }
                if ($key === 'status') {
                    $aside = $key;
                    break;
                }
                $aside = $aside === '' ? $key : $aside;
            }
        }

        $open = array_values(array_filter(
            $keys,
            static fn(string $key): bool => $key !== '' && $key !== $primary && $key !== $aside && !isset($declared[$key])
        ));
        $last = static fn(string $key): bool => in_array($key, self::CARD_LAST, true) || str_ends_with($key, '_by');
        $kept = array_slice(array_values(array_filter($open, static fn(string $key): bool => !$last($key))), 0, self::CARD_VALUES);
        if (count($kept) < 2) {
            $kept = array_merge($kept, array_slice(array_values(array_filter($open, $last)), 0, 2 - count($kept)));
        }

        $roles = [];
        $shown = 0;
        foreach ($keys as $key) {
            if ($key === '') {
                continue;
            }
            if ($key === $primary) {
                $roles[$key] = self::CARD_PRIMARY;
            } elseif ($key === $aside) {
                $roles[$key] = self::CARD_ASIDE;
            } elseif (isset($declared[$key])) {
                $roles[$key] = $declared[$key];
            } elseif (in_array($key, $kept, true)) {
                $roles[$key] = self::isLong($key)
                    ? self::CARD_WIDE
                    : ($shown++ % 2 === 0 ? self::CARD_START : self::CARD_END);
            } else {
                $roles[$key] = self::CARD_HIDE;
            }
        }

        return $roles;
    }

    /**
     * The class each column's cells carry for its place on the card:
     * column-primary for the name, as WordPress's own lists mark it,
     * and tssg-card-{role} for the rest (list.css).
     *
     * @return array<string, string> column key => class
     */
    public static function cardClasses(array $columns): array
    {
        $classes = [];
        foreach (self::cardRoles($columns) as $key => $role) {
            $classes[$key] = $role === self::CARD_PRIMARY ? 'column-primary' : 'tssg-card-' . $role;
        }

        return $classes;
    }

    /**
     * Default columns when none passed from blade.
     */
    protected function getDefaultColumns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Title'],
            ['key' => 'created_at', 'label' => 'Created'],
            ['key' => 'updated_at', 'label' => 'Updated'],
        ];
    }

    /**
     * Generates the edit URL, polymorphic when typeField is set.
     *
     * The type-suffix convention is used by polymorphic edit
     * controllers (Client: residential/commercial, Message:
     * email/mms) where each type has its own dedicated edit page.
     * These controllers declare a bare slug prefix like
     * 'tssg-client' and the row's $model->type rounds it out.
     *
     * Controllers that already declare a fully-qualified edit
     * slug ending in '-edit' (e.g. 'tssg-promo-code-edit',
     * 'tssg-invoice-edit') are single-page editors -- their
     * model may still carry a 'type' attribute that is a value,
     * not a polymorphic route. Skip the suffix for those.
     */
    public function getEditUrl(AbstractModel $model): string
    {
        $id = method_exists($model, 'editId') ? $model->editId() : $model->id;

        return admin_url('admin.php?page=' . $this->editSlug($model) . '&id=' . $id);
    }

    /** The slug of the page a row opens, by the rule above. */
    private function editSlug(AbstractModel $model): string
    {
        $slug = rtrim($this->editSlugPrefix, '-');

        if (!str_ends_with($slug, '-edit')) {
            $type = $model->type ?? null;
            if ($type !== null && $type !== '') {
                // Underscored types map to hyphenated page slugs
                // (service_plan -> -service-plan); identity for the rest.
                $slug .= '-' . str_replace('_', '-', $type);
            }
        }

        return $slug;
    }

    /**
     * Get rendered column value, optionally wrapped.
     *
     * Supports:
     *   'callback'     => 'method' -- calls model method
     *   'format'       => 'currency'|'date'|'phone'
     *   'render'       => 'badge'  -- wraps in tssg-badge span
     *   'badge_prefix' => 'status' -- class: tssg-badge-{prefix}-{rawValue}
     *   'badge_value'  => 'method' -- badge class suffix from
     *                                 a model method; 'key'
     *                                 stays the sortable column
     *   'align'        => 'right'  -- handled in blade
     *
     * For runtime-computed badge classes (e.g. PromoCode
     * effective status that can be expired/exhausted even
     * when the stored status is 'active'), expose a computed
     * attribute on the model via __get and use that as the
     * column 'key'. The raw value then naturally reflects
     * the runtime state.
     *
     * Returns an HtmlString: every untrusted part is escaped here
     * (esc_html for the text, esc_attr for the badge class), so
     * the template prints it with {{ }} and e() passes it through.
     */
    public function getColumnValue(AbstractModel $model, array $col): HtmlString
    {
        $key = $col['key'] ?? null;

        if (!$key) {
            return new HtmlString("\xE2\x80\x94");
        }

        $rawValue    = $model->{$key} ?? null;
        $display     = null;
        $hasCallback = !empty($col['callback']) && method_exists($model, $col['callback']);

        // Callback support (model method name)
        if ($hasCallback) {
            $display = (string) $model->{$col['callback']}();

            // Callback returned empty: show em-dash
            if ($display === '') {
                return new HtmlString("\xE2\x80\x94");
            }
        }

        // No callback: use raw value
        if ($display === null) {
            if ($rawValue === null || $rawValue === '') {
                return new HtmlString("\xE2\x80\x94");
            }
            $display = (string) $rawValue;
        }

        // Format support
        $format = $col['format'] ?? null;

        if ($format === 'currency') {
            $display = FormatUtils::currency($rawValue);
        } elseif ($format === 'date') {
            $display = FormatUtils::date($display) ?: "\xE2\x80\x94";
        } elseif ($format === 'phone') {
            $display = FormatUtils::phone($display) ?: "\xE2\x80\x94";
        }

        // Render support
        $render = $col['render'] ?? null;

        if ($render === 'badge') {
            $prefix = $col['badge_prefix'] ?? '';

            // Badge class suffix: a runtime value from a model
            // method when 'badge_value' is set, otherwise the
            // raw column value. Lets the badge class reflect a
            // computed state while 'key' stays a real, sortable
            // column.
            if (
                !empty($col['badge_value'])
                && method_exists($model, $col['badge_value'])
            ) {
                $suffix = (string) $model->{$col['badge_value']}();
            } else {
                $suffix = $rawValue ?? 'unknown';
            }

            $cssClass = $prefix
                ? 'tssg-badge tssg-badge-' . $prefix . '-' . $suffix
                : 'tssg-badge tssg-badge-' . $suffix;
            return new HtmlString(
                '<span class="' . esc_attr($cssClass) . '">'
                . esc_html($display) . '</span>'
            );
        }

        return new HtmlString(esc_html($display));
    }
}

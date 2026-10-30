<?php
// src/Components/RecordList.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Vendor\Illuminate\View\Component;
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
    public $items;
    public $result;
    public $modelClass;
    public $editSlugPrefix;
    public $columns;
    public string $viewMode;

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
                && Access::can(Access::deleteCapabilityForModel($this->modelClass)),
        ]);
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
        $slug = rtrim($this->editSlugPrefix, '-');

        if (!str_ends_with($slug, '-edit')) {
            $type = $model->type ?? null;
            if ($type !== null && $type !== '') {
                // Underscored types map to hyphenated page slugs
                // (service_plan -> -service-plan); identity for the rest.
                $slug .= '-' . str_replace('_', '-', $type);
            }
        }

        $id = method_exists($model, 'editId') ? $model->editId() : $model->id;
        $slug .= '&id=' . $id;
        $url = admin_url('admin.php?page=' . $slug);

        return $url;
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

<?php
// src/Components/ListDisplay.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * List display wrapper for all The Solo Software Group Works list pages.
 *
 * Wraps the element, data attributes, record-list or custom
 * row template, and infinite scroll sentinel. These 30+ lines are
 * identical across every standard list page.
 *
 * Two modes:
 *   Standard: uses the record-list component (checkboxes, generic rows).
 *   Custom:   uses a custom row template passed via slot (sent log,
 *             activity log with custom thead + row partial).
 *
 * Usage (standard):
 *   <x-tssg.list-table
 *       :result="$result"
 *       :model-class="$modelClass"
 *       :edit-slug-prefix="$editSlugPrefix"
 *       :columns="$columns"
 *       :filters-map="$filtersMap"
 *       :view-mode="$viewMode" />
 *
 * Usage (custom rows):
 *   <x-tssg.list-table
 *       :result="$result"
 *       :model-class="$modelClass"
 *       :columns="$columns"
 *       :filters-map="$filtersMap"
 *       :view-mode="$viewMode"
 *       row-template="admin.modules.messaging.sent-log-rows">
 *       ... custom thead + @include for rows ...
 *   </x-tssg.list-table>
 */
class ListDisplay extends Component
{
    public PaginatedResult $result;
    public string $modelClass;
    public string $editSlugPrefix;
    public array $columns;
    public array $filtersMap;
    public string $viewMode;
    public array $systemIds;
    public ?string $rowTemplate;
    public string $backSlug;

    /**
     * Keys a column config may carry and how each is filtered on
     * the way back from the browser.
     */
    private const COLUMN_KEYS = [
        'key'          => 'identifier',
        'label'        => 'text',
        'format'       => 'identifier',
        'render'       => 'identifier',
        'callback'     => 'identifier',
        'badge_value'  => 'identifier',
        'badge_prefix' => 'text',
        'align'        => 'identifier',
        'card'         => 'identifier',
        'sortable'     => 'raw',
    ];

    public function __construct(
        PaginatedResult $result,
        string  $modelClass,
        array   $columns,
        array   $filtersMap,
        string  $viewMode       = 'default',
        string  $editSlugPrefix = 'tssg',
        array   $systemIds      = [],
        ?string $rowTemplate    = null,
        string  $backSlug       = ''
    ) {
        $this->result         = $result;
        $this->modelClass     = $modelClass;
        $this->editSlugPrefix = $editSlugPrefix;
        $this->columns        = $columns;
        $this->filtersMap     = $filtersMap;
        $this->viewMode       = $viewMode;
        $this->systemIds      = $systemIds;
        $this->rowTemplate    = $rowTemplate;
        $this->backSlug       = $backSlug;
    }

    /**
     * Whether the person only reads this list: its records belong to
     * an app they do not hold (Invoices under Books, for a person
     * without the CRM). The table then offers no selection, as its
     * rows offer no delete and no way in (RecordList::opens()).
     */
    public function readOnly(): bool
    {
        return !Apps::holds($this->modelClass);
    }

    /**
     * Signature over the filter map this table renders.
     *
     * The map is authoritative on the server (the controller's
     * getSupportedFilters, checked by validatedFilterMap) but it
     * travels to the browser and comes back on every paginated
     * request. Without this the client decides which columns are
     * filterable, and any real column including public_token
     * qualifies. ListHandler verifies the signature and drops the
     * map when it does not match, so a tampered map filters
     * nothing rather than filtering something private.
     */
    public function filtersSignature(): string
    {
        return self::signFilterMap($this->filtersMap);
    }

    /**
     * Stable signature for a filter map. Keys are sorted so the
     * value does not depend on declaration order.
     */
    public static function signFilterMap(array $filtersMap): string
    {
        ksort($filtersMap);

        return wp_hash((string) wp_json_encode($filtersMap), 'nonce');
    }

    /**
     * Signature over the columns this table renders, for the same
     * reason as the filter map: the config travels to the browser
     * and comes back on every paginated request, and its callback
     * and badge_value entries name model methods. ListHandler
     * verifies the signature and falls back to RecordList's
     * default columns when it does not match.
     */
    public function columnsSignature(): string
    {
        return self::signColumns($this->columns);
    }

    /**
     * The columns in the form the browser posts back, which is
     * what the data attribute carries and what both signatures
     * are computed over. See normalizeColumns().
     */
    public function clientColumns(): array
    {
        return self::normalizeColumns($this->columns);
    }

    public static function signColumns(array $columns): string
    {
        return wp_hash((string) wp_json_encode(self::normalizeColumns($columns)), 'nonce');
    }

    /**
     * Reduce a column config to its known keys with every value a
     * string.
     *
     * jQuery parses the JSON attribute and re-serialises it as a
     * nested form array, so booleans and numbers arrive as strings
     * ("false", "1"). Hashing the same normalised form on both
     * sides is what lets a legitimate round trip match. The
     * per-key filters are identity on every declared config and
     * strip anything else: identifiers keep only [A-Za-z0-9_]
     * (callbacks are camelCase, so sanitize_key would not do),
     * labels go through sanitize_text_field, and sortable keeps
     * its posted value because record-list.blade.php reads it.
     */
    public static function normalizeColumns(array $columns): array
    {
        $out = [];

        foreach ($columns as $col) {
            if (!is_array($col)) {
                continue;
            }

            $row = [];

            foreach (self::COLUMN_KEYS as $key => $kind) {
                if (!array_key_exists($key, $col) || is_array($col[$key])) {
                    continue;
                }

                $value = is_bool($col[$key])
                    ? ($col[$key] ? 'true' : 'false')
                    : (string) $col[$key];

                $row[$key] = match ($kind) {
                    'identifier' => preg_replace('/[^A-Za-z0-9_]/', '', $value),
                    'text'       => sanitize_text_field($value),
                    default      => $value,
                };
            }

            if ($row !== []) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Whether this table uses the standard record-list component.
     */
    public function isStandard(): bool
    {
        return $this->rowTemplate === null;
    }

    public function render(): string
    {
        return 'admin.components.list-display';
    }
}

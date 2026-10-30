<?php
// src/Handlers/AbstractLineItemHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Utils\FormatUtils;

/**
 * Shared handler for ordered-child CRUD: line items, tasks,
 * questions. Provides save, add, delete, undo-delete, and
 * reorder with hook methods for domain-specific enrichment.
 *
 * Concrete subclasses declare model class, POST key names,
 * limits, and override hooks as needed. All repo access
 * goes through model wrappers (IsOrderedChild trait).
 */
abstract class AbstractLineItemHandler extends AbstractAjaxHandler
{
    use HandlesSaveSequence;

    // -- Subclass declarations

    /** @return class-string Concrete child model class. */
    abstract protected static function childModelClass(): string;

    /** POST key AND column name for the parent FK. */
    abstract protected static function parentIdName(): string;

    /** POST key for the child record ID. */
    abstract protected static function childIdName(): string;

    /** Maximum children allowed per parent. */
    abstract protected static function maxChildren(): int;

    /** Human label for error messages ("line item", "task"). */
    abstract protected static function childLabel(): string;

    // -- Row rendering config (override in subclass)

    /** Whether the row has financial fields (qty, rate, amount). */
    protected static function showFinancials(): bool
    {
        return true;
    }

    /** Placeholder text for the title input. */
    protected static function rowPlaceholder(): string
    {
        return 'Enter title';
    }

    // -- Routing

    public static function route(): array
    {
        $actionType = self::optionalKey('action_type');

        $custom = static::customRoutes($actionType);
        if ($custom !== null) {
            return $custom;
        }

        return match ($actionType) {
            'save'        => static::save(),
            'add'         => static::add(),
            'delete'      => static::deleteChild(),
            'undo_delete' => static::undoDelete(),
            'reorder'     => static::reorder(),
            default       => throw new AjaxException('Invalid action type.'),
        };
    }

    /**
     * Override to handle module-specific actions (e.g. import).
     * Return null to fall through to the standard match.
     */
    protected static function customRoutes(string $actionType): ?array
    {
        return null;
    }

    // -- Save

    protected static function save(): array
    {
        $childId = self::requireInt(static::childIdName());
        $field   = self::optionalKey('field');

        if (!$field) {
            throw new AjaxException('Missing field name.');
        }

        $class = static::childModelClass();
        $child = $class::find($childId);
        if (!$child) {
            throw new AjaxException(ucfirst(static::childLabel()) . ' not found.', 404);
        }

        $value = self::postedFieldValue($child, $field);
        $value = static::beforeSave($child, $field, $value);

        // A value the row already holds is not written. Money
        // fields reformat on focus and blur, so the page can post
        // a save that changes nothing, and a write would still run
        // every afterSave side effect (a sent proposal would be
        // marked revised).
        self::assertFieldEditable($child, $field);
        $changed = !$child->holdsValue($field, $child->sanitizeField($field, $value));
        $result  = $changed ? self::runSaveSequence($child, $field, $value) : true;

        $payload = [
            'message'              => 'Saved.',
            'field'                => $field,
            static::childIdName()  => $childId,
            'title_preview'        => $child->displayLabel(),
            'changed'              => $changed,
        ];

        $payload = static::afterSave($child, $field, $payload);

        return self::mergeWarning($payload, $result);
    }

    /**
     * Pre-save hook. Validate or transform the value before
     * runSaveSequence. Throw AjaxException to reject.
     */
    protected static function beforeSave(object $child, string $field, mixed $value): mixed
    {
        return $value;
    }

    /**
     * Post-save hook. Enrich the response payload with
     * domain-specific data (totals, parent status, etc.).
     */
    protected static function afterSave(object $child, string $field, array $payload): array
    {
        return $payload;
    }

    // -- Add

    protected static function add(): array
    {
        $parentId   = self::requireInt(static::parentIdName());
        $modelClass = static::childModelClass();

        $count = $modelClass::countFor($parentId);
        if ($count >= static::maxChildren()) {
            throw new AjaxException(
                'Maximum of ' . static::maxChildren() . ' ' . static::childLabel() . 's reached.'
            );
        }

        $sortOrder = $modelClass::nextSortOrder($parentId);

        $child = new $modelClass();
        static::initChild($child, $parentId, $sortOrder);

        if (!$child->save()) {
            throw new AjaxException('Failed to create ' . static::childLabel() . '.');
        }

        // Re-fetch so all auto-fields are hydrated
        $child = $modelClass::find((int) $child->id);

        $payload = [
            static::childIdName() => (int) $child->id,
            'sort_order'          => (int) $child->sort_order,
            'title_preview'       => $child->displayLabel(),
            'html'                => static::renderNewRow($child),
            'message'             => ucfirst(static::childLabel()) . ' added.',
        ];

        return static::afterAdd($child, $count, $payload);
    }

    /**
     * Set fields on a newly created child before save.
     * Override to add extra defaults (e.g. question type).
     */
    protected static function initChild(object $child, int $parentId, int $sortOrder): void
    {
        $child->{static::parentIdName()} = $parentId;
        $child->sort_order = $sortOrder;
    }

    /**
     * Render the row HTML for a newly created child. Returned
     * to the JS so the DOM is built from Blade, not inline JS.
     * Override for module-specific row templates.
     */
    protected static function renderNewRow(object $child): string
    {
        return tssg_works_render_view('admin.components.line-item-row', [
            'item'            => $child,
            'showFinancials'  => static::showFinancials(),
            'newLabel'        => ucfirst(static::childLabel()),
            'placeholder'     => static::rowPlaceholder(),
            'formattedAmount' => static::showFinancials()
                ? FormatUtils::currency((float) ($child->amount ?? 0))
                : '',
            'badge'          => null,
        ]);
    }

    /**
     * Post-add hook. Enrich the response payload.
     */
    protected static function afterAdd(object $child, int $existingCount, array $payload): array
    {
        return $payload;
    }

    // -- Delete

    protected static function deleteChild(): array
    {
        $childId = self::requireInt(static::childIdName());

        $class = static::childModelClass();
        $child = $class::find($childId);
        if (!$child) {
            throw new AjaxException(ucfirst(static::childLabel()) . ' not found.', 404);
        }

        $label = $child->displayLabel();

        if (!$child->delete()) {
            throw new AjaxException('Failed to remove ' . static::childLabel() . '.');
        }

        $payload = [
            static::childIdName() => $childId,
            'title_preview'       => $label,
            'message'             => ucfirst(static::childLabel()) . ' removed.',
        ];

        return static::afterDelete($child, $payload);
    }

    /**
     * Post-delete hook. Enrich the response payload
     * (totals, parent status, etc.).
     */
    protected static function afterDelete(object $child, array $payload): array
    {
        return $payload;
    }

    // -- Undo delete

    protected static function undoDelete(): array
    {
        $childId    = self::requireInt(static::childIdName());
        $modelClass = static::childModelClass();

        // restore() works by ID on the repo -- no need to
        // find() first (find excludes soft-deleted records).
        if (!$modelClass::restoreById($childId)) {
            throw new AjaxException('Failed to restore ' . static::childLabel() . '.');
        }

        $child = $modelClass::find($childId);
        if (!$child) {
            throw new AjaxException(ucfirst(static::childLabel()) . ' not found after restore.', 404);
        }

        return [
            static::childIdName() => (int) $child->id,
            'sort_order'          => (int) $child->sort_order,
            'title_preview'       => $child->displayLabel(),
            'html'                => static::renderNewRow($child),
            'message'             => ucfirst(static::childLabel()) . ' restored.',
        ];
    }

    // -- Reorder

    protected static function reorder(): array
    {
        $parentId  = self::requireInt(static::parentIdName());
        $sortedIds = self::optionalIds('sorted_ids');

        if (empty($sortedIds)) {
            throw new AjaxException('Missing parameters.');
        }

        $modelClass = static::childModelClass();
        if (!$modelClass::reorder($parentId, $sortedIds)) {
            throw new AjaxException('Reorder failed.');
        }

        $payload = ['message' => 'Order updated.'];

        return static::afterReorder($parentId, $payload);
    }

    /**
     * Post-reorder hook. Enrich the response payload.
     */
    protected static function afterReorder(int $parentId, array $payload): array
    {
        return $payload;
    }
}

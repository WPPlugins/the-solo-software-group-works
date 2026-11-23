<?php
// src/Traits/AppliesLibraryItems.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Service\ItemPicker;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\ValidationError;

/**
 * The Item field's two routes, for the three handlers whose lines
 * may be picked from the Library (CRM_V2.md, section 12): an
 * invoice's, a proposal's and a preset's. Each handler hands an
 * action type it does not know to itemRoute() from customRoutes().
 *
 *   apply_item    POST: the line's id, library_item_id. Fills the
 *                 line from the item; 0 or nothing forgets the item
 *                 and leaves the line as it reads.
 *   save_as_item  POST: the line's id. Makes an item of the line and
 *                 names it on the line.
 *
 * The line's id rides the handler's own key (item_id on all three,
 * which is why the item's is library_item_id). Each route answers
 * the row drawn again by the handler's renderNewRow(), so the page
 * swaps the row for what the server holds, and then runs the
 * handler's afterSave(), which settles the document as it does after
 * any line save: an invoice's totals, a sent proposal's revision.
 * Forgetting an item changes nothing a client reads, so it is
 * reported as no change and revises nothing.
 */
trait AppliesLibraryItems
{
    /** The route for an action type the Item field posts, or null for any other. */
    protected static function itemRoute(string $actionType): ?array
    {
        return match ($actionType) {
            'apply_item'   => self::applyItem(),
            'save_as_item' => self::saveLineAsItem(),
            default        => null,
        };
    }

    private static function applyItem(): array
    {
        $line   = self::requireLine();
        $itemId = self::optionalInt('library_item_id');

        if ($itemId <= 0) {
            self::throwIfRefused(ItemPicker::clear($line));

            return self::itemPayload($line, 'The line is a typed line again.', false);
        }

        $item = Item::find($itemId);
        // A trashed item is no longer in the Library either: a line named
        // after one kept it in the trash for good (security pass 5, R6
        // M13; Item::deleteRefusal()).
        if (!$item instanceof Item || $item->isDraft() || $item->isDeleted() || !$item->isActive()) {
            throw new AjaxException('That item is no longer in the Library.', 404);
        }

        self::throwIfRefused(ItemPicker::apply($line, $item));

        return self::itemPayload($line, 'Filled from ' . $item->displayTitle() . '.', true);
    }

    private static function saveLineAsItem(): array
    {
        $line = self::requireLine();
        $item = ItemPicker::saveAsItem($line);

        self::throwIfRefused($item);

        return self::itemPayload($line, 'Saved ' . $item->displayTitle() . ' to the Library.', false) + [
            'item_url' => $item->adminEditUrl(),
        ];
    }

    private static function requireLine(): AbstractLineItem
    {
        $class = static::childModelClass();
        $line  = $class::find(self::requireInt(static::childIdName()));

        if (!$line instanceof AbstractLineItem) {
            throw new AjaxException(ucfirst(static::childLabel()) . ' not found.', 404);
        }

        return $line;
    }

    private static function throwIfRefused(mixed $result): void
    {
        if ($result instanceof ValidationError) {
            throw new AjaxException($result->message, 400, $result->toArray());
        }
    }

    /** The row as the server holds it now, then whatever the handler adds after a line save. */
    private static function itemPayload(AbstractLineItem $line, string $message, bool $changed): array
    {
        $class = static::childModelClass();
        $fresh = $class::find((int) $line->id) ?? $line;

        return static::afterSave($fresh, 'amount', [
            'message'             => $message,
            'field'               => 'title',
            static::childIdName() => (int) $fresh->id,
            'title_preview'       => $fresh->displayLabel(),
            'changed'             => $changed,
            'html'                => static::renderNewRow($fresh),
        ]);
    }
}

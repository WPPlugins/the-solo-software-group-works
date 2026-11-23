<?php
// src/Handlers/ItemHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Repository\ItemRepository;
use TSSG\Works\Crm\Service\ItemSuggestions;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\ValidationError;

/**
 * What the Library's items answer outside their own page (CRM_V2.md,
 * section 12). An item's fields save through core's ModelSaveHandler
 * and a line's two item routes are the line handlers' own
 * (AppliesLibraryItems), so this handler holds what belongs to
 * neither: the search behind the Item field on a line, and the two
 * things the Suggested from your invoices panel does.
 *
 * A Works User's, as picking an item on a line and adding one are;
 * hiding the panel for everyone is a Works Admin's, checked in its
 * route since both of the panel's routes ride one action.
 */
final class ItemHandler extends AbstractAjaxHandler
{
    /** The most rows one search answers; the field narrows as the person types. */
    private const PICKER_ROWS = 20;

    protected static function nonceAction(): string
    {
        return 'tssg_item';
    }

    protected static function actions(): array
    {
        return [
            'tssg_item_search'     => 'search',
            'tssg_item_suggestion' => 'suggestion',
        ];
    }

    /**
     * POST: term. The live, active items the term matches, a name
     * that starts with it first, each labelled with its rate and unit
     * so two items of like names read apart.
     */
    public static function search(): array
    {
        $term    = trim(self::requireString('term'));
        $options = [];

        foreach ((new ItemRepository())->pickerRows($term, self::PICKER_ROWS) as $item) {
            $options[] = [
                'value' => (int) $item->id,
                'label' => $item->pickerLabel(),
            ];
        }

        return ['options' => $options];
    }

    /**
     * The panel's three routes, by action_type.
     *
     *   add   POST: title. Makes the item the suggestion offers and
     *         answers its page, so the row leaves the panel.
     *   hide  Hides the panel for everyone; a Works Admin's.
     *   show  Brings it back for everyone; a Works Admin's, from the
     *         toast's Undo or the Library header's Suggestions.
     */
    public static function suggestion(): array
    {
        return match (self::optionalKey('action_type')) {
            'add'   => self::addSuggestion(),
            'hide'  => self::hideSuggestions(),
            'show'  => self::showSuggestions(),
            default => throw new AjaxException('Invalid action type.'),
        };
    }

    private static function addSuggestion(): array
    {
        $item = ItemSuggestions::add(self::requireString('title'));

        if ($item instanceof ValidationError) {
            throw new AjaxException($item->message, 400, $item->toArray());
        }

        return [
            'message'  => 'Added ' . $item->displayTitle() . ' to the Library.',
            'item_url' => $item->adminEditUrl(),
        ];
    }

    private static function hideSuggestions(): array
    {
        if (!Access::can(Access::CAP_ADMIN)) {
            throw new AjaxException('Only a Works Admin hides the suggestions.', 403);
        }

        ItemSuggestions::hide();

        return ['message' => 'Suggestions hidden for everyone.'];
    }

    private static function showSuggestions(): array
    {
        if (!Access::can(Access::CAP_ADMIN)) {
            throw new AjaxException('Only a Works Admin brings the suggestions back.', 403);
        }

        ItemSuggestions::show();

        return ['message' => 'Suggestions are back.'];
    }
}

<?php
// src/Components/Recipients.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Several people in one field, each a chip.
 *
 * The value is one hidden field holding JSON, a list of
 * {name, address}. It is the whole of the component's state: the
 * chips are drawn from it (recipients.js), every add and every
 * removal writes it back and fires its change, so a page saves it
 * as it saves any field. autosave marks it for the record's own
 * save (data-field); without it the field only rides its form.
 *
 * People are found on the combobox's own dropdown
 * (searchable-select.js). searchAction names an admin AJAX action
 * that is posted {term} and answers a list of
 * {name, address, kind, label}, either bare or under people; label
 * is the row's whole line, and a row without one reads as
 * "name <address>". The action's nonce rides the page's nonce map
 * under its own name, as every action's does, so the component
 * takes none. Without an action the field takes typed addresses
 * only.
 *
 * An address typed whole is taken as it stands: by the create row
 * the list offers for it, by Enter, a comma or a semicolon, or by
 * leaving the box. Several pasted at once are each taken. typed off
 * takes none: only what the search answers can be picked, for a
 * person who may write to the people the search finds and no one
 * else (the email modal, MAIL.md Part 19).
 *
 * value takes the list itself or the JSON a record stores, and
 * keeps only the entries that carry an address.
 *
 * A slot named end stands at the end of the box, after the typing
 * box, for a control that adds people another way: the email modal's
 * Client picker (MAIL.md, Part 25).
 *
 * Usage:
 *   <x-tssg.recipients name="to_json" label="To"
 *       :value="$record->to_json" search-action="tssg_people_search" autosave />
 */
class Recipients extends Component
{
    use HasHint;

    public string $name;
    public string $label;
    public string $id;
    public string $searchAction;
    public int    $searchMin;
    public string $placeholder;
    public bool   $autosave;
    public bool   $disabled;
    public bool   $typed;

    /** @var list<array{name: string, address: string}> */
    private array $people;

    /**
     * @param array|string|null $value A list of {name, address}, or its JSON.
     */
    public function __construct(
        string            $name,
        ?string           $label        = null,
        array|string|null $value        = null,
        string            $searchAction = '',
        string            $placeholder  = 'Type a name or an address',
        ?string           $hint         = null,
        bool              $autosave     = false,
        bool              $disabled     = false,
        ?string           $id           = null,
        int               $searchMin    = 2,
        bool              $typed        = true,
    ) {
        $this->name         = $name;
        $this->label        = $label ?? ucfirst(str_replace('_', ' ', $name));
        $this->id           = $id ?? $name;
        $this->searchAction = $searchAction;
        $this->searchMin    = max(1, $searchMin);
        $this->placeholder  = $placeholder;
        $this->hint         = $hint;
        $this->autosave     = $autosave;
        $this->disabled     = $disabled;
        $this->typed        = $typed;
        $this->people       = self::listOf($value);
    }

    public function hasSearch(): bool
    {
        return $this->searchAction !== '';
    }

    public function searchId(): string
    {
        return $this->id . '-search';
    }

    /**
     * The hidden field's value: the list as JSON, an empty list
     * rather than an empty string so the script reads one shape.
     */
    public function json(): string
    {
        return (string) wp_json_encode($this->people);
    }

    /**
     * The list a value means. A stored value that is not a list
     * reads as nobody, and so does an entry without an address.
     *
     * @return list<array{name: string, address: string}>
     */
    public static function listOf(array|string|null $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (!is_array($value)) {
            return [];
        }

        $people = [];

        foreach ($value as $entry) {
            $address = is_array($entry) && is_scalar($entry['address'] ?? null)
                ? trim((string) $entry['address'])
                : '';

            if ($address === '') {
                continue;
            }

            $people[] = [
                'name'    => is_scalar($entry['name'] ?? null) ? trim((string) $entry['name']) : '',
                'address' => $address,
            ];
        }

        return $people;
    }

    public function render(): string
    {
        return 'admin.components.recipients';
    }
}

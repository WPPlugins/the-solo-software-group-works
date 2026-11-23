<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/line-item-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Single ordered-child row. $formattedAmount comes from the
    LineItemRow component class constructor; blade carries no
    model method calls or FQN refs.

    The role* variables drive change-order chrome on addendum
    line items (carried = read-only with a remove toggle, removed
    = struck, added = marked). They default to the plain editable
    row, so consumers that pass no role render unchanged.

    $showTaxable draws the taxable switch under the amount; a
    non-empty $taxExemptNote disables it and reads beside it
    ("Maria Chen is tax exempt."). Both default to no switch, so a
    task or a question row renders unchanged.

    $amountLocked closes the quantity, the rate and the amount of an
    invoice's Previous Balance line, and $amountLockNote reads under
    the amount ("Follows INV-000005. ..."). Both default to an open
    row. The same row carries data-no-discount, which keeps it out of
    the discount's shares in the live totals (line-tax.js), as the
    server keeps it out.

    $showItemField draws the Item field above the title (CRM_V2.md,
    section 12): a searchable select over the Library with the item
    the line names in $itemOptions as its one option and, on a line
    that names none, an Add New row, Save this line as an item. A
    line that names an item has no such row, since saving it again
    could only be refused as a duplicate; clearing the field redraws
    the row and brings it back. The field carries no data-li-field,
    so it is not an autosave field: picking and clearing post the
    line handler's apply_item route and the Add New row its
    save_as_item (line-items-core.js), and the server answers the row
    drawn again. $itemFieldClosed disables it where the line takes no
    item. All three default to no field, so a task row renders
    unchanged.

    The drag handle is a keyboard control too: focused, Alt with Up
    or Down moves the row and saves the order as a drop does
    (line-items-core.js, bindDragDrop).
--}}

<div class="tssg-line-item{{ $roleRowClass ?? '' }}"
     data-item-id="{{ $item->id ?? '' }}"
     data-sort="{{ $item->sort_order ?? 0 }}"
     data-change-role="{{ $changeRole ?? '' }}"
     @if($amountLocked ?? false) data-no-discount="1" @endif>

    <div class="tssg-line-item__header">
        <span class="tssg-line-item__drag dashicons dashicons-menu"
              role="button"
              tabindex="0"
              aria-label="Move line"
              aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
              title="Drag to reorder, or use Alt with the arrow keys"></span>

        <span class="tssg-line-item__title-preview">
            {{ $item->title ?: $newLabel }}
        </span>

        @if(($roleTagLabel ?? '') !== '')
            <span class="tssg-line-item__role-tag {{ $roleTagClass ?? '' }}">{{ $roleTagLabel }}</span>
        @endif

        @if($badge)
            <span class="tssg-badge tssg-badge-source">{{ $badge }}</span>
        @endif

        @if($showFinancials)
            <span class="tssg-line-item__amount-preview">
                {{ $formattedAmount }}
            </span>
        @endif

        <button type="button" class="tssg-line-item__toggle" title="Expand/collapse">
            <span class="dashicons dashicons-arrow-down-alt2"></span>
        </button>

        @if($roleShowRemoveToggle ?? false)
            <button type="button"
                    class="tssg-line-item__role-toggle"
                    data-target-role="{{ $roleRemoveTargetRole ?? 'removed' }}"
                    title="{{ $roleRemoveLabel ?? 'Remove line' }}">
                <span class="dashicons {{ $roleRemoveIcon ?? 'dashicons-minus' }}"></span>
            </button>
        @endif

        @if($roleShowDelete ?? true)
            <button type="button" class="tssg-line-item__delete" title="Remove">
                <span class="dashicons dashicons-trash"></span>
            </button>
        @endif
    </div>

    <div class="tssg-line-item__body is-collapsed">

        @if($showItemField ?? false)
            <div class="field tssg-li-item">
                <label class="field-label" for="tssg-li-item-{{ $item->id ?? '' }}">Item</label>
                <select id="tssg-li-item-{{ $item->id ?? '' }}"
                        class="widefat tssg-li-item-select"
                        data-item-id="{{ $item->id ?? '' }}"
                        data-searchable="true"
                        data-remote-action="tssg_item_search"
                        data-remote-min="1"
                        data-empty-text="Type to find an item in the Library"
                        @if(empty($itemOptions)) data-add-new='[{"label":"Save this line as an item","event":"save-as-item"}]' @endif
                        autocomplete="off"
                        @if($itemFieldClosed ?? false) disabled @endif>
                    <option value="">Typed line</option>
                    @foreach(($itemOptions ?? []) as $pickedId => $pickedLabel)
                        <option value="{{ $pickedId }}" selected>{{ $pickedLabel }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="field">
            <label class="field-label">Title</label>
            <input type="text"
                   class="widefat autosave-field"
                   data-li-field="title"
                   data-item-id="{{ $item->id ?? '' }}"
                   value="{{ $item->title ?? '' }}"
                   placeholder="{{ $placeholder }}"
                   {{ ($roleReadonly ?? false) ? 'readonly' : '' }}>
        </div>

        <div class="field">
            <label class="field-label">Description</label>
            <textarea class="widefat autosave-field"
                      data-li-field="description"
                      data-item-id="{{ $item->id ?? '' }}"
                      rows="2"
                      placeholder="Optional details"
                      {{ ($roleReadonly ?? false) ? 'readonly' : '' }}>{{ $item->description ?? '' }}</textarea>
        </div>

        @if($showFinancials)
            <input type="hidden"
                   class="autosave-field tssg-qty-rate-value"
                   data-li-field="use_quantity_rate"
                   data-item-id="{{ $item->id ?? '' }}"
                   value="{{ ($item->use_quantity_rate ?? false) ? '1' : '0' }}">

            @if(!($roleReadonly ?? false) && !($amountLocked ?? false))
                <button type="button"
                        class="tssg-qty-rate-link"
                        data-item-id="{{ $item->id ?? '' }}">
                    <span class="dashicons {{ ($item->use_quantity_rate ?? false) ? 'dashicons-minus' : 'dashicons-plus-alt2' }}"></span>
                    Quantity &times; Rate
                </button>
            @endif

            <div class="form-row tssg-qty-rate-fields {{ ($item->use_quantity_rate ?? false) ? 'is-expanded' : '' }}">
                <div class="form-col">
                    <div class="field">
                        <label class="field-label">Quantity</label>
                        <input type="number"
                               class="widefat autosave-field tssg-li-quantity"
                               data-li-field="quantity"
                               data-item-id="{{ $item->id ?? '' }}"
                               value="{{ $item->quantity ?? '' }}"
                               step="any"
                               min="0"
                               {{ (($roleReadonly ?? false) || ($amountLocked ?? false)) ? 'readonly' : '' }}>
                    </div>
                </div>
                <div class="form-col">
                    <div class="field">
                        <label class="field-label">Rate</label>
                        <input type="text"
                               inputmode="decimal"
                               class="widefat autosave-field tssg-li-rate"
                               data-li-field="rate"
                               data-format="currency"
                               data-item-id="{{ $item->id ?? '' }}"
                               value="{{ $item->rate ?? '' }}"
                               {{ (($roleReadonly ?? false) || ($amountLocked ?? false)) ? 'readonly' : '' }}>
                    </div>
                </div>
            </div>

            <div class="field">
                <label class="field-label">Amount</label>
                <input type="text"
                       inputmode="decimal"
                       class="widefat autosave-field tssg-li-amount"
                       data-li-field="amount"
                       data-format="currency"
                       data-item-id="{{ $item->id ?? '' }}"
                       value="{{ $item->amount ?? '' }}"
                       placeholder="0.00"
                       {{ (($item->use_quantity_rate ?? false) || ($roleReadonly ?? false) || ($amountLocked ?? false)) ? 'readonly' : '' }}>
                @if(($amountLockNote ?? '') !== '')
                    <p class="field-hint">{{ $amountLockNote }}</p>
                @endif
            </div>

            @if($showTaxable ?? false)
                <div class="tssg-li-taxable">
                    <x-tssg.toggle-switch
                        name="taxable"
                        label="Taxable"
                        :checked="(bool) ($item->taxable ?? true)"
                        input-attr="li-field"
                        :input-id="'taxable_' . ($item->id ?? '')"
                        :disabled="($taxExemptNote ?? '') !== '' || ($roleReadonly ?? false)"
                        :disabled-reason="$taxExemptNote ?? ''"
                        data-item-id="{{ $item->id ?? '' }}" />
                </div>
            @endif

            @if($showRateBasis ?? false)
                <div class="tssg-li-rate-basis {{ ($roleReadonly ?? false) ? 'is-locked' : '' }}">
                    <x-tssg.segmented-toggle
                        :model="$item"
                        name="rate_basis"
                        label="Rate Basis"
                        :options="$rateBasisOptions ?? []"
                        :allow-clear="false"
                        input-attr="li-field"
                        :data-extras="['item-id' => $item->id ?? '']"
                        :input-id="'rate_basis_' . ($item->id ?? '')"
                        toggle-class="tssg-segmented-toggle--full"
                        :option-hints="[
                            'flat'       => 'Bills once on a quote or invoice. On a service plan it bills every period, like Per period.',
                            'per_visit'  => 'The amount is a per-visit rate. Each invoice multiplies it by the visits completed in that billing period.',
                            'per_period' => 'The amount bills in full on every invoice, whatever the visit count for the period.',
                        ]" />
                </div>
            @endif
        @endif

    </div>
</div>

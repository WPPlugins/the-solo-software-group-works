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
--}}

<div class="tssg-line-item{{ $roleRowClass ?? '' }}"
     data-item-id="{{ $item->id ?? '' }}"
     data-sort="{{ $item->sort_order ?? 0 }}"
     data-change-role="{{ $changeRole ?? '' }}">

    <div class="tssg-line-item__header">
        <span class="tssg-line-item__drag dashicons dashicons-menu"
              title="Drag to reorder"></span>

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

            @if(!($roleReadonly ?? false))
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
                               {{ ($roleReadonly ?? false) ? 'readonly' : '' }}>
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
                               {{ ($roleReadonly ?? false) ? 'readonly' : '' }}>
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
                       {{ (($item->use_quantity_rate ?? false) || ($roleReadonly ?? false)) ? 'readonly' : '' }}>
            </div>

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

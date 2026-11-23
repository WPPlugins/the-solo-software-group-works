<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/address-block.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="address-block"
     id="{{ $blockId }}"
     data-address-id="{{ $address->id }}"
     data-is-primary="{{ $isPrimary ? '1' : '0' }}"
     data-address-roles="{{ implode(',', $address->getRoles()) }}"
     data-default-country="{{ $defaultCountry }}">

    {{-- Header. A click anywhere but its buttons opens or folds the
         block; from a keyboard the label is that control, and says
         whether the block is open (add-address.js). --}}
    <div class="address-block__header" data-toggle="{{ $blockId }}-body">

        <div class="address-block__header-left">
            <span class="address-block__chevron {{ $collapsed ? '' : 'is-open' }}"
                  aria-hidden="true">
                <span class="dashicons dashicons-arrow-right-alt2"></span>
            </span>
            <span class="address-block__label"
                  role="button"
                  tabindex="0"
                  aria-expanded="{{ $collapsed ? 'false' : 'true' }}"
                  aria-controls="{{ $blockId }}-body">{{ $label }}</span>
        </div>

        <div class="address-block__header-right">

            {{-- Role pills -- primary blocks only --}}
            @if(!empty($pillRoles))
                <div class="address-block__roles">
                    @foreach($pillRoles as $role => $active)
                        <button type="button"
                                class="role-pill {{ $active ? 'is-active' : '' }}"
                                data-address-id="{{ $address->id }}"
                                data-role="{{ $role }}"
                                title="{{ $active
                                    ? 'Split ' . ucfirst($role) . ' into a separate address'
                                    : 'Return ' . ucfirst($role) . ' to this address' }}">
                            {{ ucfirst($role) }}
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- Trash -- non-primary deletable blocks only --}}
            @if($canDelete)
                <button type="button"
                        class="address-block__delete"
                        data-address-id="{{ $address->id }}"
                        data-role="{{ implode(',', array_diff($address->getRoles(), ['primary'])) }}"
                        data-label="{{ $label }}"
                        title="Remove address">
                    <span class="dashicons dashicons-trash"></span>
                </button>
            @endif

        </div>
    </div>

    {{-- Collapsible body --}}
    <div class="address-block__body {{ $collapsed ? 'is-collapsed' : '' }}"
         id="{{ $blockId }}-body">

        <div class="address-block__fields"
             data-address-type="{{ $addressType }}"
             data-states="{{ $statesJson }}"
             data-default-country="{{ $defaultCountry }}">

            {{-- Clear button (primary only) --}}
            @if($showReset)
                <button type="button"
                        class="address-block__reset"
                        data-address-id="{{ $address->id }}"
                        data-default-country="{{ $defaultCountry }}"
                        title="Clear address fields">
                    <span class="dashicons dashicons-no-alt"></span>
                    <span class="address-block__reset-text">Clear</span>
                </button>
            @endif

            {{-- One-time fill from a related record. The server does
                 the copy and returns what it wrote, so the fields
                 fill in place. Refusals surface in the slot directly
                 above the button that caused them rather than in a
                 toast away from the control. --}}
            @if($showPrefill())
                <div class="tssg-send-feedback address-block__prefill-feedback"
                     id="{{ $blockId }}-prefill-feedback"
                     style="display:none">
                    <span class="tssg-send-feedback-msg"></span>
                </div>

                <button type="button"
                        class="address-block__prefill"
                        data-parent-class="{{ $prefillParentClass }}"
                        data-parent-id="{{ $prefillParentId }}"
                        data-address-type="{{ $addressType }}">
                    <span class="dashicons dashicons-admin-users"></span>
                    {{ $prefillLabel }}
                </button>
            @endif

            @include('admin.components.partials.address-fields', [
                'addressId'      => $address->id,
                'address'        => $address,
                'countries'      => $countries,
                'states'         => $states,
                'defaultCountry' => $defaultCountry,
            ])

        </div>
    </div>
</div>

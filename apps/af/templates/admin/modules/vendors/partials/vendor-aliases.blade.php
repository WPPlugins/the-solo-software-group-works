<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-aliases.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Also known as section (modules/vendors.md 4): each alias with
    how it matches, where it came from, its hits and last hit, and
    Remove; below, the string and its match kind with Add. vendors.js
    posts tssg_af_vendor_alias_add and tssg_af_vendor_alias_remove and
    moves the rows in place; a refusal reads under the field.

    Variables: $model (the vendor), $aliases (the formatted rows),
    $aliasKinds (kind => label)
--}}

<div class="tssg-vendor-aliases" id="tssg-vendor-aliases" data-vendor-id="{{ $model->id }}">

    <table class="tssg-vendor-aliases-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Matches</th>
                <th>From</th>
                <th class="text-right">Hits</th>
                <th>Last hit</th>
                <th class="tssg-vendor-alias-remove-col"><span class="screen-reader-text">Remove</span></th>
            </tr>
        </thead>
        <tbody id="tssg-vendor-alias-rows">
            @forelse($aliases as $alias)
                <tr data-alias-id="{{ $alias['id'] }}">
                    <td class="tssg-vendor-alias-pattern" data-label="Name">{{ $alias['pattern'] }}</td>
                    <td data-label="Matches">{{ $alias['match'] }}</td>
                    <td data-label="From">{{ $alias['source'] }}</td>
                    <td class="text-right" data-label="Hits">{{ $alias['hits'] }}</td>
                    <td data-label="Last hit">{{ $alias['last_hit'] }}</td>
                    <td class="tssg-vendor-alias-remove-col">
                        <button type="button" class="row-delete-btn tssg-vendor-alias-remove" data-alias-id="{{ $alias['id'] }}" title="Remove" aria-label="Remove">×</button>
                    </td>
                </tr>
            @empty
                <tr class="tssg-vendor-aliases-empty">
                    <td colspan="6">No other names yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="tssg-vendor-alias-add">
        <input type="text"
               id="tssg-vendor-alias-pattern"
               class="widefat"
               placeholder="HOME DEPOT #4411"
               maxlength="255"
               autocomplete="off"
               aria-label="Another name for this vendor">
        <select id="tssg-vendor-alias-kind" aria-label="How it matches" autocomplete="off">
            @foreach($aliasKinds as $kind => $label)
                <option value="{{ $kind }}">{{ $label }}</option>
            @endforeach
        </select>
        <button type="button" class="tssg-btn tssg-btn-secondary" id="tssg-vendor-alias-add">Add</button>
    </div>
    <span class="field-hint tssg-vendor-alias-feedback" id="tssg-vendor-alias-feedback" hidden></span>
</div>

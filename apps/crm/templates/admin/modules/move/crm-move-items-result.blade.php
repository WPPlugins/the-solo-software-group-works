<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/crm-move-items-result.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Products and services card's own part of what a pass found
    (IMPORT_EXPORT.md, The move), after Check and again after
    Import: the bundles the file holds, by name. A bundle is not
    imported, since QuickBooks' export names one and not what is in
    it. The result says what does a bundle's work here, a preset, and
    opens the Library's Presets tab for a person who may open it, the
    button alone and centered in core's button row.

    The rows of a Desktop item list that are no item (a discount, a
    subtotal, a sales tax item, a payment) are named as well, each
    with what QuickBooks calls it, the first five and the rest
    behind Show all, so Check says which rows its Left out counts.

    Variables from QuickBooksItems::panelData():
      $pass        (string) check or bring
      $bundles     (array)  the bundles' names
      $others      (array)  every row that is no item: its name and, in brackets, its QuickBooks type
      $othersShown (array)  the first five of them
      $othersMore  (array)  the rest
      $libraryUrl  (string) the Library's Presets tab, '' where the person may not open it
--}}

@if($bundles !== [])
    <div class="tssg-notice tssg-notice-info tssg-move-note">
        <strong>
            {{ count($bundles) }} {{ count($bundles) === 1 ? 'bundle is' : 'bundles are' }} not imported.
            QuickBooks' export names a bundle and not what is in it.
        </strong>

        <ul class="tssg-move-names">
            @foreach($bundles as $name)
                <li>{{ $name }}</li>
            @endforeach
        </ul>

        @if($pass === 'bring')
            <p>In Works a preset does a bundle's work: a set of lines added to a proposal or an invoice in one step. Rebuild each one in the Library.</p>
            @if($libraryUrl !== '')
                <div class="tssg-btn-row">
                    <a href="{!! esc_url($libraryUrl) !!}" class="tssg-btn tssg-btn-secondary">Open the Library</a>
                </div>
            @endif
        @endif
    </div>
@endif

@if($others !== [])
    <div class="tssg-move-block" data-crm-move-not-items>
        <h4 class="tssg-move-heading">Left out</h4>
        <p class="tssg-move-lead">
            {{ count($others) === 1 ? '1 row of the list is not a product or a service and is' : number_format_i18n(count($others)) . ' rows of the list are not products or services and are' }} left out.
            A discount, a subtotal, a sales tax item and a payment are QuickBooks' own lines, which Works does not keep as items.
        </p>

        <ul class="tssg-move-names">
            @foreach($othersShown as $name)
                <li>{{ $name }}</li>
            @endforeach
        </ul>

        @if($othersMore !== [])
            <details class="tssg-move-more">
                <summary>Show all {{ count($others) }}</summary>
                <ul class="tssg-move-names">
                    @foreach($othersMore as $name)
                        <li>{{ $name }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endif

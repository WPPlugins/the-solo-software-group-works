<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/taxes-tab-1099s.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The 1099s tab (modules/taxes.md 4), drawn whole: the tax year,
    core's x-tssg.show-select in the tab's bar; the year's vendors
    marked 1099 contractor, missing information first and then by what
    each was paid, with the tax ID as its last four or the Missing tax
    ID badge, the Missing address badge, Paid, By card (not counted)
    and whether a form is due; and the second view, vendors paid at or
    over the threshold without the flag, each linking to its page. A
    Works Admin gets Export for filing, a CSV through core's export
    stream, whose address is signed for the session
    (Tax\Form1099Export::url()); nobody else is handed the link, and
    the stream would refuse them. On a phone each vendor is core's
    card (list.css, Cards on a phone): the name with whether a form
    is due beside it, the tax ID, then Paid and By card. No full tax
    id is ever on this page.

    Variables from TaxesController::form1099Data(): $taxYear,
    $taxYears, $showUnmarked, $markedCount, $unmarkedCount,
    $markedUrl, $unmarkedUrl, $formRows, $toFile, $thresholdNote,
    $underLabel, $canExport, $exportUrl, $exportAllUrl, $canAdmin
--}}

<div class="tssg-taxes tssg-taxes-1099s">

    <div class="tssg-taxes-bar">
        <x-tssg.show-select
            page="tssg-taxes"
            :params="$showUnmarked ? ['tab' => '1099s', 'view' => 'unmarked'] : ['tab' => '1099s']"
            name="year"
            label="Tax year"
            :options="$taxYears"
            :selected="$taxYear"
            id="tssg-taxes-1099-year" />

        @if($canExport && !$showUnmarked && $exportUrl !== '')
            <a href="{!! esc_url($exportUrl) !!}" class="tssg-add-new-btn tssg-add-new-btn--direct tssg-taxes-export" id="tssg-taxes-1099-export">
                <span class="tssg-add-new-icon" aria-hidden="true"><span class="dashicons dashicons-download"></span></span>
                <span class="tssg-add-new-label"><span class="tssg-add-new-label-full">Export for filing</span><span class="tssg-add-new-label-short">Export</span></span>
            </a>
        @endif
    </div>

    <div class="tssg-taxes-views" role="tablist" aria-label="Which vendors to show">
        <a href="{!! esc_url($markedUrl) !!}" class="tssg-taxes-view-link {{ $showUnmarked ? '' : 'is-active' }}" role="tab" aria-selected="{{ $showUnmarked ? 'false' : 'true' }}">1099 contractors <span class="tssg-ledger-group-count">({{ $markedCount }})</span></a>
        <a href="{!! esc_url($unmarkedUrl) !!}" class="tssg-taxes-view-link {{ $showUnmarked ? 'is-active' : '' }}" role="tab" aria-selected="{{ $showUnmarked ? 'true' : 'false' }}">Paid over the threshold, not marked <span class="tssg-ledger-group-count">({{ $unmarkedCount }})</span></a>
    </div>

    <hr class="wp-header-end">

    @include('admin.partials.report-links')

    <div class="section">
        <div class="section-header">
            <h3 class="section-title">{{ $showUnmarked ? 'Paid over the threshold, not marked' : '1099 contractors' }}, {{ $taxYear }}</h3>
            <p class="section-hint">
                @if($showUnmarked)
                    Vendors paid that much in {{ $taxYear }} that are not marked 1099 contractor. Open one and switch it on if it needs a form.
                @else
                    {{ $thresholdNote }}
                @endif
            </p>
        </div>

        @if($formRows === [])
            <p class="tssg-sidebar-empty-state">
                @if($showUnmarked)
                    No unmarked vendor was paid that much in {{ $taxYear }}.
                @else
                    No vendor is marked 1099 contractor. Switch it on a vendor's page.
                @endif
            </p>
        @else
            <div class="tssg-list-table-wrapper tssg-taxes-scroll">
                <table class="tssg-list-table tssg-list-table--cards tssg-taxes-table tssg-tax-1099-table">
                    <thead>
                        <tr>
                            <th class="manage-column column-primary">Vendor</th>
                            <th class="manage-column">Tax ID</th>
                            <th class="manage-column text-right">Paid</th>
                            <th class="manage-column text-right">By card (not counted)</th>
                            <th class="manage-column"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($formRows as $row)
                            <tr class="iedit level-0">
                                <td class="column-name column-primary" data-label="Vendor">
                                    <a href="{!! esc_url($row['url']) !!}" class="tssg-tax-period-name">{{ $row['name'] }}</a>
                                    @if($row['archived'])
                                        <span class="tssg-badge tssg-badge-archived">Archived</span>
                                    @endif
                                    @if($row['missingAddress'])
                                        <span class="tssg-badge tssg-badge-tax-missing">Missing address</span>
                                    @endif
                                </td>
                                <td class="column-tax_id tssg-card-wide" data-label="Tax ID">
                                    @if($row['missingTaxId'])
                                        <span class="tssg-badge tssg-badge-tax-missing">Missing tax ID</span>
                                    @else
                                        {{ $row['taxId'] }}
                                    @endif
                                </td>
                                <td class="column-paid tssg-card-start text-right" data-label="Paid">{{ $row['paid'] }}</td>
                                <td class="column-by_card {{ $row['byCard'] === '' ? 'tssg-card-hide' : 'tssg-card-end' }} text-right" data-label="By card">{{ $row['byCard'] }}</td>
                                <td class="column-form tssg-card-aside" data-label="">
                                    @if($showUnmarked)
                                        <span class="tssg-tax-1099-under">Not marked</span>
                                    @elseif($row['over'])
                                        <span class="tssg-badge tssg-badge-tax-to_file">File a 1099</span>
                                    @else
                                        <span class="tssg-tax-1099-under">{{ $underLabel }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="field-hint tssg-taxes-note">
            Books files nothing. The export is for your filing service or the IRS's site.
            @if($canExport && !$showUnmarked && $exportAllUrl !== '')
                <a class="tssg-link" href="{!! esc_url($exportAllUrl) !!}" id="tssg-taxes-1099-export-all">Export every 1099 contractor, under the threshold too.</a>
            @elseif(!$canExport && !$showUnmarked && $toFile > 0)
                A Works Admin exports it.
            @endif
        </p>
    </div>

</div>

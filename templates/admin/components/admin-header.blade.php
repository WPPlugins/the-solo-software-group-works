<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/admin-header.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div id="tssg-admin-header" class="tssg-admin-header" data-page-type="{{ $pageType }}">

    {{-- Tier 1 - Nav Bar --}}
    <div class="tssg-nav-bar">

        {{-- Brand tile. Opens the app grid, whose first tile is the Dashboard. --}}
        <details class="tssg-nav-brand-wrap tssg-app-grid-wrap" id="tssg-nav-brand-wrap">
            <summary class="tssg-nav-brand" title="Apps" aria-label="Open the app grid">
                <img class="tssg-nav-brand-mark" src="{!! esc_url($brandLogoUrl) !!}" alt="{{ $productName }}" />
                <span class="tssg-nav-brand-wordmark">{{ $wordmarkLead }} <em>{{ $wordmarkTail }}</em></span>
                @if($activeAppLabel !== '')
                    <span class="tssg-nav-brand-app"><span class="tssg-nav-brand-dot" aria-hidden="true">·</span>{{ $activeAppLabel }}</span>
                @endif
                <span class="tssg-nav-brand-caret dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
            </summary>
            <x-tssg.app-grid placement="brand" />
        </details>

        {{-- Center Nav --}}
        <nav class="tssg-nav-center" aria-label="Navigation">
            @foreach($navItemsWithSeparators() as $item)
                @if($item['showSep'])
                    <span class="tssg-nav-sep" aria-hidden="true"></span>
                @endif

                <a href="{!! esc_url($navUrl($item['slug'])) !!}"
                   class="tssg-nav-item tssg-nav-color-{{ $item['color'] }} {{ $isActiveItem($item) ? 'is-active' : '' }}"
                   aria-current="{{ $isActiveItem($item) ? 'page' : 'false' }}">
                    {{ $item['label'] }}
                </a>
            @endforeach
        </nav>

        {{-- Mobile More overflow (populated by header.js) --}}
        <div class="tssg-nav-more-wrap" id="tssg-nav-more-wrap">
            <button type="button"
                    class="tssg-nav-more-btn"
                    id="tssg-nav-more-btn"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-controls="tssg-nav-more-dropdown">
                More
                <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
            </button>
            <div class="tssg-nav-more-dropdown"
                 id="tssg-nav-more-dropdown"
                 role="menu"
                 hidden></div>
        </div>

        {{-- Right Utility Icons --}}
        <div class="tssg-nav-utils">

            {{-- The envelope (x-tssg.mail-indicator), first: unread mail
                 and the way to the Mail page. The paid edition's, so
                 the free build has no partial and draws nothing. --}}
            @includeIf('admin.partials.mail-indicator-slot')

            {{-- Mobile nav menu. Holds every module link; shown only on phones,
                 where the inline nav and the More overflow are hidden. --}}
            <details class="tssg-nav-menu-wrap" id="tssg-nav-menu-wrap">
                <summary class="tssg-nav-menu-btn tssg-nav-util-btn" aria-label="Open menu">
                    <span class="dashicons dashicons-menu-alt" aria-hidden="true"></span>
                </summary>
                <div class="tssg-nav-menu-dropdown" role="menu">
                    {{-- The grid's second way in: the active app and a chevron, as the menu's first row. --}}
                    <details class="tssg-app-grid-wrap tssg-app-grid-menu-wrap">
                        <summary class="tssg-app-grid-btn" aria-label="Open the app grid">
                            <span class="dashicons dashicons-screenoptions" aria-hidden="true"></span>
                            <span class="tssg-app-grid-btn-label">{{ $activeAppLabel !== '' ? $activeAppLabel : 'Apps' }}</span>
                            <span class="tssg-app-grid-caret dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                        </summary>
                        <x-tssg.app-grid placement="menu" />
                    </details>

                    @foreach($navItemsWithSeparators() as $item)
                        <a href="{!! esc_url($navUrl($item['slug'])) !!}"
                           class="tssg-nav-item tssg-nav-color-{{ $item['color'] }} {{ $isActiveItem($item) ? 'is-active' : '' }}"
                           role="menuitem"
                           aria-current="{{ $isActiveItem($item) ? 'page' : 'false' }}">
                            @if($item['titleIcon'])
                                <x-tssg.icon :name="$item['titleIcon']" />
                            @endif
                            {{ $item['label'] }}
                        </a>
                    @endforeach

                    <x-tssg.account-menu placement="menu" />
                </div>
            </details>

            <x-tssg.account-menu placement="utils" />

            @if($showSettingsIcon())
                <a href="{!! esc_url($settingsUrl) !!}"
                   class="tssg-nav-util-btn {{ $pageType === 'settings' ? 'is-active' : '' }}"
                   title="Settings">
                    <span class="dashicons dashicons-admin-generic"></span>
                </a>
            @endif

            {{-- Report a bug: a partial the free build strips. --}}
            @includeIf('admin.partials.bug-report-trigger')
        </div>

    </div>

    {{-- Tier 2 - Context Bar --}}
    <div class="tssg-context-bar tssg-context-{{ $pageType }}">

        {{-- List page --}}
        @if($pageType === 'list')

            <div class="tssg-context-left">
                <h1 class="tssg-context-title">
                    @if($titleIcon)<x-tssg.icon :name="$titleIcon" />@endif
                    <span class="tssg-context-title-text">{{ $title }}</span>
                </h1>
            </div>

            <div class="tssg-context-right">
                @foreach($resolvedListActions as $action)
                    <button type="button"
                            id="{{ $action['id'] }}"
                            class="tssg-list-action-btn"
                            title="{{ $action['label'] }}">
                        <span class="dashicons {{ $action['icon'] }}" aria-hidden="true"></span>
                        <span class="tssg-list-action-label">{{ $action['label'] }}</span>
                    </button>
                @endforeach
                @if($hasAddNewDropdown())
                    <div class="tssg-add-new-wrap" id="tssg-add-new-wrap">
                        <button type="button"
                                class="tssg-add-new-btn"
                                id="tssg-add-new-btn"
                                aria-haspopup="true"
                                aria-expanded="false"
                                aria-controls="tssg-add-new-dropdown">
                            <span class="tssg-add-new-icon" aria-hidden="true">
                                <span class="dashicons dashicons-plus"></span>
                            </span>
                            <span class="tssg-add-new-label">Add New</span>
                            <span class="tssg-add-new-caret" aria-hidden="true">
                                <span class="dashicons dashicons-arrow-down-alt2"></span>
                            </span>
                        </button>

                        <div class="tssg-add-new-dropdown" id="tssg-add-new-dropdown" role="menu" hidden>
                            @foreach($addNewOptions as $option)
                                @if(!empty($option['locked']))
                                    @includeIf('admin.partials.add-new-option-locked', ['option' => $option])
                                @else
                                    <a href="{!! esc_url($option['url']) !!}"
                                       class="tssg-add-new-option"
                                       role="menuitem">
                                        <span class="dashicons dashicons-plus-alt2 tssg-add-new-option-icon"></span>
                                        {{ $option['label'] }}
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>

                @elseif($singleAddNewOption)
                    <a href="{!! esc_url($singleAddNewOption['url']) !!}"
                       class="tssg-add-new-btn tssg-add-new-btn--direct">
                        <span class="tssg-add-new-icon" aria-hidden="true">
                            <span class="dashicons dashicons-plus"></span>
                        </span>
                        <span class="tssg-add-new-label">Add New</span>
                    </a>
                @elseif(!empty($headerAction))
                    <a href="{!! esc_url($headerAction['href'] ?? '#') !!}"
                       class="tssg-add-new-btn tssg-add-new-btn--direct {{ $headerAction['class'] ?? '' }}">
                        @if(!empty($headerAction['icon']))
                            <span class="tssg-add-new-icon" aria-hidden="true">
                                <span class="dashicons {{ $headerAction['icon'] }}"></span>
                            </span>
                        @endif
                        <span class="tssg-add-new-label">
                            <span class="tssg-add-new-label-full">{{ $headerAction['label'] ?? '' }}</span>
                            @if(!empty($headerAction['shortLabel']))
                                <span class="tssg-add-new-label-short">{{ $headerAction['shortLabel'] }}</span>
                            @endif
                        </span>
                    </a>
                @endif
            </div>

        {{-- Edit page --}}
        @elseif($pageType === 'edit')

            <div class="tssg-context-left">
                @if($listUrl)
                    <a href="{!! esc_url($listUrl) !!}" class="tssg-context-back" title="Back to {{ $backLabel() }}">
                        <span class="dashicons dashicons-arrow-left-alt2"></span>
                        <span class="tssg-context-back-label">{{ $backLabel() }}</span>
                    </a>
                @endif

                <div class="tssg-context-title-group">
                    <h1 class="tssg-context-title {{ $isDeleted ? 'is-deleted-title' : '' }}">
                        @if($titleIcon)<x-tssg.icon :name="$titleIcon" />@endif
                        <span class="tssg-context-title-text">{{ $title ?: 'New Record' }}</span>
                    </h1>
                    @if($subtitle)
                        <span class="tssg-context-subtitle">{{ $subtitle }}</span>
                    @endif
                </div>
            </div>

            <div class="tssg-context-right">
                @if($modelClass !== '')
                    <div class="tssg-last-saved"
                         id="tssg-last-saved"
                         data-updated-at="{{ $modelUpdatedAt ?? '' }}"
                         aria-live="polite">
                        <span class="tssg-last-saved-dot"></span>
                        <span class="tssg-last-saved-text" id="tssg-last-saved-text">
                            @if($modelUpdatedTimestamp > 0)
                                <span data-timestamp="{{ $modelUpdatedTimestamp }}"></span>
                            @else
                                Not yet saved
                            @endif
                        </span>
                    </div>
                @endif

                @foreach($resolvedActions() as $action)
                    @if($action['type'] === 'done')
                        {{-- A real link, so a middle or modified click opens
                             the record in a new tab; header.js asks the page
                             (tssg:before-leave) and waits for its saves on a
                             plain click. Its shape and colour hold through
                             wp-admin's link states by the control's tokens
                             (components.css, Anchor controls). The url is
                             raw-echoed: esc_url encodes & for display, and
                             re-escaping it would break the link_field and
                             link_id params. --}}
                        <a href="{!! esc_url($action['url']) !!}"
                           class="tssg-context-action-btn tssg-context-done-btn"
                           id="tssg-header-done-btn"
                           title="Return to the record that opened this one">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <span class="tssg-context-action-label">Done</span>
                        </a>

                    @elseif($action['type'] === 'restore')
                        <button type="button"
                                class="tssg-context-action-btn tssg-context-restore-btn"
                                id="tssg-header-restore-btn"
                                data-id="{{ $model->id }}"
                                data-model-class="{{ $modelClass }}"
                                data-list-url="{!! esc_url($listUrl ?? '') !!}"
                                title="Restore this record">
                            <span class="dashicons dashicons-undo"></span>
                            <span class="tssg-context-action-label">Restore</span>
                        </button>

                    @elseif($action['type'] === 'trash')
                        <button type="button"
                                class="tssg-context-action-btn tssg-context-trash-btn"
                                id="tssg-header-trash-btn"
                                data-id="{{ $model->id }}"
                                data-model-class="{{ $modelClass }}"
                                data-list-url="{!! esc_url($listUrl ?? '') !!}"
                                data-title="{{ $title }}"
                                title="Move to Trash">
                            <span class="dashicons dashicons-trash"></span>
                        </button>

                    @elseif($action['type'] === 'reset-stock')
                        <button type="button"
                                class="tssg-context-action-btn tssg-reset-stock"
                                data-slug="{{ $action['slug'] ?? '' }}"
                                data-type="{{ $action['modelType'] ?? '' }}"
                                title="Reset to Default">
                            <span class="dashicons dashicons-backup"></span>
                        </button>

                    @elseif($action['type'] === 'resend')
                        <button type="button"
                                class="tssg-context-action-btn tssg-resend-btn"
                                data-id="{{ $model->id }}"
                                title="Resend this message">
                            <span class="dashicons dashicons-controls-repeat"></span>
                            <span class="tssg-context-action-label">Resend</span>
                        </button>

                    @elseif($action['type'] === 'fill-contact')
                        <button type="button"
                                class="tssg-context-action-btn"
                                id="tssg-header-fill-contact-btn"
                                title="Import from Contacts"
                                style="display:none">
                            <span class="dashicons dashicons-upload"></span>
                        </button>

                    @elseif($action['type'] === 'vcard')
                        <button type="button"
                                class="tssg-context-action-btn"
                                id="tssg-header-vcard-btn"
                                data-vcard-client="{{ $model->id }}"
                                title="Download vCard">
                            <span class="dashicons dashicons-download"></span>
                        </button>
                    @endif
                @endforeach
            </div>

        {{-- Dashboard / Settings. The page's own controls arrive in the
             actions slot and stand at the right: the dashboard's Arrange
             and Reset. --}}
        @else

            <div class="tssg-context-left">
                <h1 class="tssg-context-title">
                    @if($titleIcon)<x-tssg.icon :name="$titleIcon" />@endif
                    <span class="tssg-context-title-text">{{ $title }}</span>
                </h1>
            </div>
            <div class="tssg-context-right">{{ $actions ?? '' }}</div>

        @endif

    </div>

</div>

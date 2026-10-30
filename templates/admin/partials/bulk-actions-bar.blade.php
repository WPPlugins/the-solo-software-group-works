<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/bulk-actions-bar.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Bulk Actions Bar

    Fixed floating bar shown when one or more table rows are
    checked. Hidden by default; JS shows/hides based on
    selection count. Each button declares its view modes via
    data-modes which paginated-search.js reads to toggle
    visibility.

    Accepts:
      $viewMode      'default' | 'drafts' | 'trash'
      $hideDefault   optional bool, hides the standard
                     Trash/Restore/Delete buttons
      $extraButtons  optional array of additional buttons:
                     [
                       'class' => 'bulk-btn-xxx',
                       'icon'  => 'dashicons-yyy',
                       'label' => 'Button Text',
                       'modes' => 'default',
                     ]

    Inherited from the list view data (AbstractListController):
      $canDelete      Access delete tier for the page's model;
                      gates Move to Trash and Restore
      $canHardDelete  admin tier; gates Delete Forever
    Both fail closed when absent.
--}}

<div id="bulk-actions-bar"
     class="tssg-action-bar"
     style="display:none"
     data-view-mode="{{ $viewMode ?? 'default' }}"
     role="toolbar"
     aria-label="Bulk actions">

    {{-- Count + dismiss. Count text is one wrapper span so it
         stays a single flex unit beside the dismiss circle. --}}
    <span id="selected-count">
        <span class="count-text">
            <span class="count-number">0</span> selected
        </span>
        <button type="button"
                class="bulk-deselect"
                title="Clear selection"
                aria-label="Clear selection">
            &times;
        </button>
    </span>

    {{-- Button group --}}
    <div class="bulk-actions-buttons">

        @if(!($hideDefault ?? false))

            @if($canDelete ?? false)
            <button type="button"
                    class="bulk-btn bulk-btn-delete"
                    data-modes="default">
                <span class="bulk-btn-icon">
                    <span class="dashicons dashicons-trash"></span>
                </span>
                <span class="bulk-btn-label">Move to Trash</span>
            </button>

            <button type="button"
                    class="bulk-btn bulk-btn-restore"
                    data-modes="trash">
                <span class="bulk-btn-icon">
                    <span class="dashicons dashicons-undo"></span>
                </span>
                <span class="bulk-btn-label">Restore</span>
            </button>
            @endif

            @if($canHardDelete ?? false)
            <button type="button"
                    class="bulk-btn bulk-btn-danger"
                    data-modes="trash,drafts">
                <span class="bulk-btn-icon">
                    <span class="dashicons dashicons-dismiss"></span>
                </span>
                <span class="bulk-btn-label">Delete Forever</span>
            </button>
            @endif

        @endif

        {{-- Extra buttons from list page --}}
        @foreach(($extraButtons ?? []) as $btn)
            <button type="button"
                    class="bulk-btn {{ $btn['class'] }}"
                    data-modes="{{ $btn['modes'] ?? '' }}">
                <span class="bulk-btn-icon">
                    <span class="dashicons {{ $btn['icon'] }}"></span>
                </span>
                <span class="bulk-btn-label">{{ $btn['label'] }}</span>
            </button>
        @endforeach

    </div>

</div>

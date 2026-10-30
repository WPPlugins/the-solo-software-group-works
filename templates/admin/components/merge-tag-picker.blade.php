<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/merge-tag-picker.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Insert Field picker -- search input with dropdown.

    The input itself is the trigger. Typing filters
    the list. Chevron opens the full list. Clicking
    a tag inserts it at cursor in the target textarea.

    Variables from MergeTagPicker.php:
      $tags   (array) grouped tag definitions
      $target (string) target textarea field name
      $label  (string) placeholder label
--}}

<div class="tssg-merge-tag-picker"
     data-target="{{ $target }}">

    {{-- Search input trigger --}}
    <div class="tssg-tag-input-wrap">
        <input type="text"
               class="tssg-tag-search"
               placeholder="{{ $label }}"
               autocomplete="off">
        <button type="button"
                class="tssg-tag-chevron"
                aria-label="Show all fields"
                tabindex="-1">
            <span class="dashicons dashicons-arrow-down-alt2"></span>
        </button>
    </div>

    {{-- Dropdown --}}
    <div class="tssg-tag-picker-dropdown"
         style="display: none;">

        <div class="tssg-tag-list">
            @foreach($tags as $group => $entries)
                <div class="tssg-tag-group"
                     data-group="{{ strtolower($group) }}">
                    <span class="tssg-tag-group-label">
                        {{ $group }}
                    </span>

                    @foreach($entries as $entry)
                        <button type="button"
                                class="tssg-tag-option"
                                data-tag="{{ $entry['tag'] }}"
                                data-group="{{ strtolower($group) }}"
                                data-search="{{ strtolower(
                                    $entry['tag'] . ' '
                                    . $entry['label']
                                ) }}"
                                title="{{ $entry['label'] }}">
                            <span class="tssg-tag-name">
                                {{ '{' . $entry['tag'] . '}' }}
                            </span>
                            <span class="tssg-tag-desc">
                                {{ $entry['label'] }}
                            </span>
                        </button>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="tssg-tag-empty"
             style="display: none;">
            No matching fields
        </div>
    </div>
</div>

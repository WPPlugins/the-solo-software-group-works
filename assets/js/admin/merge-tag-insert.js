// assets/js/admin/merge-tag-insert.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Insert Field interactions.
 *
 * Four features:
 *   1. Toolbar picker -- search input with chevron dropdown. Typing
 *      filters, click inserts. On a body the email editor draws, the
 *      field goes where the caret stands in its Write view
 *      (window.TSSGEmailEditor, when email-editor.js is loaded).
 *   2. Brace autocomplete -- typing '{' in a body textarea opens an
 *      inline popup below the cursor line. Continues filtering as
 *      you type. Enter/Tab selects, Esc dismisses. Clicking outside
 *      dismisses for the rest of the current tag sequence.
 *   3. Right-click context menu on textarea.
 *   4. Tag context warnings -- scans body for tags not in the known
 *      tag list (typos).
 *
 * Markup the file expects (rendered by merge-tag-picker.blade.php and
 * merge-tag-overlays.blade.php):
 *   .tssg-merge-tag-picker     one per picker instance
 *   #tmpl-merge-tag-autocomplete
 *   #tmpl-merge-tag-autocomplete-item
 *   #tmpl-merge-tag-context-menu
 *
 * Localized data (tssgTagData):
 *   contextMap  category => allowed group names
 *   allTags     every tag that resolves when sent, offered or filled
 *               at dispatch (MergeTags::knownTagNames()), for the
 *               warning alone
 *
 * Requires: jQuery, tssgTagData
 */

(function (window, $) {
    'use strict';

    var tagData = window.tssgTagData || {};

    var AC_SELECTOR = 'textarea[data-field], input[data-field="subject"]';
    var BODY_TEXTAREA_SEL = '.tssg-message-editor-wrap textarea[data-field]';

    // ---------------------------------------------------------------
    // Shared helpers
    // ---------------------------------------------------------------

    /**
     * Whether the email editor took the text. A body's textarea is
     * out of sight while the editor's Write view is up, and the
     * text belongs where the caret stands there (email-editor.js).
     */
    function editorTook(textarea, text) {
        return !!window.TSSGEmailEditor && window.TSSGEmailEditor.insertText(textarea, text);
    }

    function insertAtCursor(textarea, text) {
        var start = textarea.selectionStart;
        var end   = textarea.selectionEnd;
        var val   = textarea.value;

        if (typeof start === 'number' && typeof end === 'number') {
            textarea.value = val.substring(0, start) + text + val.substring(end);
            var newPos = start + text.length;
            textarea.selectionStart = newPos;
            textarea.selectionEnd   = newPos;
        } else {
            textarea.value += text;
        }
    }

    function getTarget($picker) {
        // The picker's own editor first: a page can hold two fields of
        // the name (a campaign's own body and a send's step over it).
        var $own = $picker.closest('.tssg-message-editor-wrap').find('[data-field="' + $picker.data('target') + '"]');

        return $own.length ? $own : $('[data-field="' + $picker.data('target') + '"]');
    }

    /**
     * Clone the first DOM element from a <template> by id. Returns
     * jQuery wrapper or empty jQuery if the template isn't present.
     */
    function cloneTemplate(id) {
        var tmpl = document.getElementById(id);
        if (!tmpl || !tmpl.content) return $();
        var frag = tmpl.content.cloneNode(true);
        return $(frag.firstElementChild);
    }

    // ---------------------------------------------------------------
    // 1. Toolbar picker
    // ---------------------------------------------------------------

    $(document).on('click', '.tssg-tag-chevron', function (e) {
        e.preventDefault();
        e.stopPropagation();
        toggleDropdown($(this).closest('.tssg-merge-tag-picker'));
    });

    $(document).on('focus', '.tssg-tag-search', function () {
        openDropdown($(this).closest('.tssg-merge-tag-picker'));
    });

    $(document).on('input', '.tssg-tag-search', function () {
        filterDropdown($(this).closest('.tssg-merge-tag-picker'), $(this).val());
    });

    // Click outside any picker closes all dropdowns
    $(document).on('click', function (e) {
        if (!$(e.target).closest('.tssg-merge-tag-picker').length) {
            closeAllDropdowns();
        }
    });

    // Escape closes everything
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllDropdowns();
            closeAutocomplete();
            closeContextMenu();
        }
    });

    // Tag option click: insert at cursor in target textarea
    $(document).on('click', '.tssg-tag-option', function (e) {
        e.preventDefault();

        var tag       = $(this).data('tag');
        var $picker   = $(this).closest('.tssg-merge-tag-picker');
        var $textarea = getTarget($picker);
        if (!$textarea.length) return;

        var textarea = $textarea[0];

        if (editorTook(textarea, '{' + tag + '}')) {
            closeAllDropdowns();
            clearSearch($picker);
            scanContextWarnings($textarea);
            return;
        }

        insertAtCursor(textarea, '{' + tag + '}');

        closeAllDropdowns();
        clearSearch($picker);

        $textarea.trigger('input');
        textarea.focus();
        scanContextWarnings($textarea);
    });

    function toggleDropdown($picker) {
        var $dd = $picker.find('.tssg-tag-picker-dropdown');
        if ($dd.is(':visible')) {
            $dd.slideUp(120);
        } else {
            openDropdown($picker);
        }
    }

    function openDropdown($picker) {
        var $dd = $picker.find('.tssg-tag-picker-dropdown');
        $('.tssg-tag-picker-dropdown').not($dd).slideUp(120);
        if (!$dd.is(':visible')) $dd.slideDown(120);
    }

    function closeAllDropdowns() {
        $('.tssg-tag-picker-dropdown').slideUp(120);
        $('.tssg-tag-search').val('');
    }

    function clearSearch($picker) {
        $picker.find('.tssg-tag-search').val('');
        filterDropdown($picker, '');
    }

    function filterDropdown($picker, term) {
        term = (term || '').toLowerCase().trim();

        var $dropdown  = $picker.find('.tssg-tag-picker-dropdown');
        var $empty     = $dropdown.find('.tssg-tag-empty');
        var anyVisible = false;

        $dropdown.find('.tssg-tag-group').each(function () {
            var $group       = $(this);
            var groupVisible = false;

            $group.find('.tssg-tag-option').each(function () {
                var searchText = $(this).data('search') || '';
                var match      = !term || searchText.indexOf(term) !== -1;
                $(this).toggle(match);
                if (match) groupVisible = true;
            });

            $group.toggle(groupVisible);
            if (groupVisible) anyVisible = true;
        });

        $empty.toggle(!anyVisible && !!term);
    }

    // ---------------------------------------------------------------
    // 2. Brace autocomplete
    // ---------------------------------------------------------------

    var $acPopup    = null;
    var acActive    = false;
    var acStartPos  = -1;
    // True between a click-outside dismissal and the next fresh '{'
    var acDismissed = false;

    function buildAutocompletePopup() {
        if ($acPopup) return $acPopup;

        $acPopup = cloneTemplate('tmpl-merge-tag-autocomplete');
        if (!$acPopup.length) return $();
        $('body').append($acPopup);
        return $acPopup;
    }

    /**
     * Collect unique tag items from all pickers on the page.
     */
    function getTagItems() {
        var items = [];
        var seen  = {};

        $('.tssg-tag-option').each(function () {
            var tag = $(this).data('tag');
            if (!tag || seen[tag]) return;
            seen[tag] = true;
            items.push({
                tag:    tag,
                search: $(this).data('search') || '',
                label:  $(this).find('.tssg-tag-desc').text().trim(),
                group:  $(this).data('group') || '',
            });
        });

        return items;
    }

    function showAutocomplete($textarea) {
        var $popup = buildAutocompletePopup();
        if (!$popup.length) return;

        var $list = $popup.find('.tssg-ac-list').empty();

        getTagItems().forEach(function (item) {
            var $item = cloneTemplate('tmpl-merge-tag-autocomplete-item');
            if (!$item.length) return;
            $item.attr({ 'data-tag': item.tag, 'data-search': item.search });
            $item.find('.tssg-ac-tag').text('{' + item.tag + '}');
            $item.find('.tssg-ac-desc').text(item.label);
            $list.append($item);
        });

        positionPopup($textarea, $popup);
        $popup.show();
        acActive = true;
    }

    /**
     * Position popup just below the caret line. Uses a hidden mirror
     * div to measure caret Y inside the textarea; falls back to the
     * textarea's top if measurement fails.
     */
    function positionPopup($textarea, $popup) {
        var ta        = $textarea[0];
        var rect      = ta.getBoundingClientRect();
        var scrollTop = $(window).scrollTop();
        var caretTop  = getCaretTop(ta);

        $popup.css({
            position:    'absolute',
            top:         rect.top + scrollTop + caretTop - ta.scrollTop + 4,
            left:        rect.left,
            'min-width': Math.min(rect.width, 320),
        });
    }

    /**
     * Estimate caret Y inside the textarea using a hidden mirror div.
     * The mirror copies the textarea's font/box metrics and is filled
     * with the text up to the caret plus a marker span.
     */
    function getCaretTop(ta) {
        var $mirror = $('#tssg-ac-mirror');
        if (!$mirror.length) {
            $mirror = $('<div id="tssg-ac-mirror"></div>');
            $('body').append($mirror);
        }

        var styles = window.getComputedStyle(ta);
        var props  = [
            'fontFamily', 'fontSize', 'fontWeight', 'lineHeight',
            'letterSpacing', 'wordSpacing', 'textIndent',
            'whiteSpace', 'wordWrap', 'overflowWrap',
            'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
            'borderTopWidth', 'borderRightWidth',
            'borderBottomWidth', 'borderLeftWidth',
            'boxSizing',
        ];

        $mirror.css({
            position:   'absolute',
            top:        '-9999px',
            left:       '-9999px',
            visibility: 'hidden',
            overflow:   'hidden',
            width:      ta.offsetWidth + 'px',
        });
        props.forEach(function (p) { $mirror.css(p, styles[p]); });

        var text = ta.value.substring(0, ta.selectionStart);
        var escaped = text
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\n/g, '<br>');

        $mirror.html(escaped + '<span id="tssg-ac-caret">|</span>');

        var $caret     = $('#tssg-ac-caret');
        var lineHeight = parseInt(styles.lineHeight, 10)
            || parseInt(styles.fontSize, 10) * 1.4;

        return $caret.length
            ? $caret.position().top + lineHeight
            : lineHeight;
    }

    function filterAutocomplete(term) {
        if (!$acPopup) return;

        term = (term || '').toLowerCase();
        var any = false;

        $acPopup.find('.tssg-ac-item').each(function () {
            var search = $(this).data('search') || '';
            var match  = !term || search.indexOf(term) !== -1;
            $(this).toggle(match);
            if (match) any = true;
        });

        if (!any) closeAutocomplete();
    }

    function closeAutocomplete() {
        if ($acPopup) $acPopup.hide();
        acActive   = false;
        acStartPos = -1;
    }

    // Listen for '{' in body textareas + subject input
    $(document).on('keyup', AC_SELECTOR, function (e) {
        var ta  = this;
        var pos = ta.selectionStart;
        var val = ta.value;

        // Fresh '{' keystroke starts a new sequence
        if (e.key === '{' || (val.charAt(pos - 1) === '{' && !acActive)) {
            acStartPos = pos;
            acDismissed = false;
            showAutocomplete($(ta));
            return;
        }

        if (acDismissed) return;

        if (acActive && acStartPos > -1) {
            if (pos < acStartPos) {
                closeAutocomplete();
                return;
            }

            // '}' completes the tag
            if (val.charAt(pos - 1) === '}') {
                closeAutocomplete();
                return;
            }

            filterAutocomplete(val.substring(acStartPos, pos));
        }
    });

    // Keyboard: Esc dismiss, Tab/Enter select first visible
    $(document).on('keydown', AC_SELECTOR, function (e) {
        if (!acActive) return;

        if (e.key === 'Escape') {
            closeAutocomplete();
            acDismissed = true;
            e.preventDefault();
            return;
        }

        if (e.key === 'Tab' || e.key === 'Enter') {
            var $first = $acPopup.find('.tssg-ac-item:visible').first();
            if ($first.length) {
                e.preventDefault();
                selectAutocompleteItem($first, $(this));
            }
        }
    });

    // Click an autocomplete item
    $(document).on('click', '.tssg-ac-item', function (e) {
        e.preventDefault();

        var $target = $(AC_SELECTOR).filter(':focus');
        if (!$target.length) {
            $target = $(BODY_TEXTAREA_SEL).first();
        }

        if ($target.length) selectAutocompleteItem($(this), $target);
    });

    // Prevent click from blurring textarea
    $(document).on('mousedown', '.tssg-ac-popup', function (e) {
        e.preventDefault();
    });

    // Click outside dismisses for the rest of this '{' sequence
    $(document).on('mousedown', function (e) {
        if (acActive
            && $acPopup
            && $acPopup.is(':visible')
            && !$(e.target).closest('.tssg-ac-popup').length
        ) {
            closeAutocomplete();
            acDismissed = true;
        }
    });

    function selectAutocompleteItem($item, $target) {
        var tag = $item.data('tag');
        var ta  = $target[0];
        var val = ta.value;

        var before = val.substring(0, acStartPos - 1);
        var after  = val.substring(ta.selectionStart);
        var insert = '{' + tag + '}';

        ta.value = before + insert + after;

        var newPos = before.length + insert.length;
        ta.selectionStart = newPos;
        ta.selectionEnd   = newPos;

        closeAutocomplete();
        acDismissed = false;
        $target.trigger('input');
        ta.focus();

        var $body = $(BODY_TEXTAREA_SEL).first();
        if ($body.length) scanContextWarnings($body);
    }

    // ---------------------------------------------------------------
    // 3. Right-click context menu
    // ---------------------------------------------------------------

    var $ctxMenu = null;

    function buildContextMenu() {
        if ($ctxMenu) return $ctxMenu;

        $ctxMenu = cloneTemplate('tmpl-merge-tag-context-menu');
        if (!$ctxMenu.length) return $();

        // Populate the list by cloning groups from the first picker
        var $list   = $ctxMenu.find('.tssg-ctx-list');
        var $source = $('.tssg-tag-picker-dropdown').first();
        $source.find('.tssg-tag-group').each(function () {
            $list.append($(this).clone());
        });

        $('body').append($ctxMenu);
        return $ctxMenu;
    }

    $(document).on('contextmenu', 'textarea[data-field]', function (e) {
        if (!$(this).closest('.tssg-message-editor-wrap').length) return;
        e.preventDefault();

        var $menu = buildContextMenu();
        if (!$menu.length) return;

        $menu.css({ position: 'absolute', top: e.pageY, left: e.pageX });
        $menu.show();

        $menu.find('.tssg-ctx-search').val('').focus();
        $menu.find('.tssg-tag-option, .tssg-tag-group').show();
    });

    $(document).on('input', '.tssg-ctx-search', function () {
        var term  = $(this).val().toLowerCase().trim();
        var $menu = $(this).closest('.tssg-ctx-menu');

        $menu.find('.tssg-tag-group').each(function () {
            var $group       = $(this);
            var groupVisible = false;

            $group.find('.tssg-tag-option').each(function () {
                var search = $(this).data('search') || '';
                var match  = !term || search.indexOf(term) !== -1;
                $(this).toggle(match);
                if (match) groupVisible = true;
            });

            $group.toggle(groupVisible);
        });
    });

    $(document).on('click', '.tssg-ctx-menu .tssg-tag-option', function (e) {
        e.preventDefault();

        var tag       = $(this).data('tag');
        var $textarea = $(BODY_TEXTAREA_SEL).first();
        if (!$textarea.length) return;

        insertAtCursor($textarea[0], '{' + tag + '}');
        closeContextMenu();
        $textarea.trigger('input');
        $textarea[0].focus();
        scanContextWarnings($textarea);
    });

    $(document).on('mousedown', function (e) {
        if ($ctxMenu
            && $ctxMenu.is(':visible')
            && !$(e.target).closest('.tssg-ctx-menu').length
        ) {
            closeContextMenu();
        }
    });

    function closeContextMenu() {
        if ($ctxMenu) $ctxMenu.hide();
    }

    // ---------------------------------------------------------------
    // 4. Tag context warnings
    // wp_localize_script may serialize indexed arrays as objects, so
    // normalize to a lookup object for reliable O(1) checking.
    // ---------------------------------------------------------------

    var rawTags  = tagData.allTags || [];
    var tagList  = Array.isArray(rawTags) ? rawTags : Object.values(rawTags);
    var knownTagSet = {};
    tagList.forEach(function (t) { knownTagSet[t] = true; });

    function scanContextWarnings($textarea) {
        var $warn = $('#tssg-tag-context-warn');
        if (!$warn.length) return;

        var body     = $textarea.val() || '';
        var $subject = $('[data-field="subject"]');
        if ($subject.length) body += ' ' + ($subject.val() || '');

        var tagPattern = /\{([a-z_]+)\}/g;
        var match;
        var unknown = [];
        var seen    = {};

        while ((match = tagPattern.exec(body)) !== null) {
            var tagName = match[1];
            if (seen[tagName]) continue;
            seen[tagName] = true;
            if (!knownTagSet[tagName]) unknown.push(tagName);
        }

        if (unknown.length === 0) {
            $warn.hide().empty();
            return;
        }

        var label = unknown.length === 1
            ? ' is not a recognized field'
            : ' are not recognized fields';
        var tags = unknown.map(function (t) { return '{' + t + '}'; }).join(', ');

        $warn.empty()
            .append('<span class="dashicons dashicons-warning"></span>')
            .append(' ' + tags + label
                + ' and will appear as literal text when sent')
            .show();
    }

    // Debounced rescan on body / subject input
    var scanTimer = null;
    function scheduleScan($textarea) {
        clearTimeout(scanTimer);
        scanTimer = setTimeout(function () { scanContextWarnings($textarea); }, 400);
    }

    $(document).on('input', BODY_TEXTAREA_SEL, function () {
        scheduleScan($(this));
    });

    $(document).on('input', '[data-field="subject"]', function () {
        var $body = $(BODY_TEXTAREA_SEL).first();
        if ($body.length) scheduleScan($body);
    });

})(window, jQuery);

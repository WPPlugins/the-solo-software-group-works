// assets/js/admin/file-modal.js
// Copyright (c) 2026 The Solo Software Group

/**
 * File Modal
 *
 * Full-screen lightbox for the file gallery. Two display modes:
 *   - Images: centered display with description editing.
 *   - Documents (incl. PDFs): info card with icon, name, size,
 *     open/download.
 *
 * Both types support title editing with autosave, slide
 * navigation, swipe gestures (full content area, info panel
 * excluded), and the browser back button to close.
 *
 * Markup: templates/admin/partials/file-modal.blade.php
 * (rendered once globally in admin.blade.php).
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGFile, TSSGModalSwipe
 */

jQuery(function ($) {
    'use strict';

    var $modal = $('#tssg-file-modal');
    if (!$modal.length) return;

    var $modalImg    = $modal.find('.tssg-file-modal-img');
    var $imgWrapper  = $modal.find('.tssg-file-modal-img-wrapper');
    var $docWrapper  = $modal.find('.tssg-file-modal-doc-wrapper');
    var $docIcon     = $modal.find('.tssg-file-modal-doc-icon');
    var $docName     = $modal.find('.tssg-file-modal-doc-name');
    var $docMeta     = $modal.find('.tssg-file-modal-doc-meta');
    var $docOpen     = $modal.find('.tssg-file-modal-doc-open');
    var $docDownload = $modal.find('.tssg-file-modal-doc-download');
    var $modalTitle  = $modal.find('.tssg-file-modal-title');
    var $modalDesc   = $modal.find('.tssg-file-modal-description');
    var $saveStatus  = $modal.find('.tssg-file-modal-save-status');
    var $prevBtn     = $modal.find('.tssg-file-modal-prev');
    var $nextBtn     = $modal.find('.tssg-file-modal-next');
    var $closeBtn    = $modal.find('.tssg-file-modal-close');
    var $downloadBtn = $modal.find('.tssg-file-modal-download');
    var $info        = $modal.find('.tssg-file-modal-info');
    var $content     = $modal.find('.tssg-file-modal-content');

    var currentFiles    = [];
    var currentIndex    = 0;
    var saveTimeout     = null;
    var titleWasEdited  = false;
    var controlsVisible = true;

    var AUTOSAVE_MS    = 1500;
    var SAVED_FLASH_MS = 2000;
    var MOBILE_BP      = 768;

    // -- Modal swipe + history wrapper

    var swipe = TSSGModalSwipe.bind({
        modal:        $modal,
        scrollable:   $content,
        touchExclude: '.tssg-file-modal-info, .tssg-file-modal-header-actions, '
                    + '.tssg-file-modal-prev, .tssg-file-modal-next, '
                    + '.tssg-file-modal-doc-buttons',
        onOpen: function () {
            $modal.addClass('active');
            controlsVisible = true;
        },
        onClose: function () {
            clearTimeout(saveTimeout);
            $modal.removeClass('active');
            resetControls();
        },
        horizontalSwipe: function (dir) {
            if (dir === 'next' && currentIndex < currentFiles.length - 1) {
                loadFile(currentIndex + 1, 'next');
            } else if (dir === 'prev' && currentIndex > 0) {
                loadFile(currentIndex - 1, 'prev');
            }
        },
    });

    // -- Helpers

    function collectFiles($clickedWrapper) {
        var files = [];
        $clickedWrapper.find('.file-preview-image').each(function () {
            var $el = $(this);
            files.push({
                url:         $el.data('image-url') || null,
                fileUrl:     $el.data('file-url') || $el.data('image-url') || '',
                fileType:    $el.data('file-type') || '',
                fileSize:    $el.data('file-size') || 0,
                fileId:      $el.data('file-id'),
                title:       $el.data('title') || '',
                description: $el.data('description') || '',
                fileName:    $el.data('file-name') || '',
            });
        });
        return files;
    }

    function loadFile(index, direction) {
        var file = currentFiles[index];
        if (!file) return;

        var isImg = TSSGFile.isImage(file.fileType);

        if (isImg && direction) {
            var outClass = direction === 'next' ? 'slide-out-left'  : 'slide-out-right';
            var inClass  = direction === 'next' ? 'slide-in-right' : 'slide-in-left';

            $modalImg.addClass(outClass);
            setTimeout(function () {
                currentIndex = index;
                updateFileContent(file);
                $modalImg.removeClass(outClass).addClass(inClass);
                setTimeout(function () { $modalImg.removeClass(inClass); }, 200);
            }, 250);
        } else {
            currentIndex = index;
            updateFileContent(file);
        }

        $prevBtn.toggleClass('hidden', index === 0);
        $nextBtn.toggleClass('hidden', index === currentFiles.length - 1);
    }

    function updateFileContent(file) {
        var isImg = TSSGFile.isImage(file.fileType);

        $imgWrapper.toggle(isImg);
        $docWrapper.toggle(!isImg);

        // Description visible only for images.
        $modalDesc.toggle(isImg);

        if (file.fileUrl) {
            $downloadBtn.attr({ href: file.fileUrl, download: file.fileName }).show();
        } else {
            $downloadBtn.hide();
        }

        if (isImg) {
            $modalImg.attr('src', file.url || file.fileUrl)
                     .attr('alt', file.title || file.fileName);
            $modalDesc.val(file.description || '');
        } else {
            $docIcon.attr('class',
                'tssg-file-modal-doc-icon dashicons ' + TSSGFile.fileTypeIcon(file.fileType));
            $docName.text(file.fileName);
            $docMeta.text(TSSGFile.formatFileSize(file.fileSize));
            $docOpen.attr('href', file.fileUrl);
            $docDownload.attr({ href: file.fileUrl, download: file.fileName });
        }

        // Title (all types).
        if (file.title && file.title !== file.fileName) {
            $modalTitle.text(file.title).removeClass('is-placeholder');
            titleWasEdited = true;
        } else {
            $modalTitle.text(file.fileName).addClass('is-placeholder');
            titleWasEdited = false;
        }

        $saveStatus.text('').removeClass('saved saving error');
    }

    function getTitleValue() {
        var text = $modalTitle.text().trim();
        return $modalTitle.hasClass('is-placeholder') ? '' : text;
    }

    function toggleControls() {
        controlsVisible = !controlsVisible;
        var action = controlsVisible ? 'removeClass' : 'addClass';
        $closeBtn[action]('hide-controls');
        $downloadBtn[action]('hide-controls');
        $prevBtn[action]('hide-controls');
        $nextBtn[action]('hide-controls');
        $info[action]('hide-controls');
    }

    function resetControls() {
        controlsVisible = true;
        $closeBtn.removeClass('hide-controls');
        $downloadBtn.removeClass('hide-controls');
        $prevBtn.removeClass('hide-controls');
        $nextBtn.removeClass('hide-controls');
        $info.removeClass('hide-controls');
    }

    // -- Autosave title + description

    function saveFileMeta() {
        var file = currentFiles[currentIndex];
        if (!file || !file.fileId) return;

        var isImg       = TSSGFile.isImage(file.fileType);
        var title       = getTitleValue();
        var description = isImg ? $modalDesc.val().trim() : (file.description || '');

        currentFiles[currentIndex].title = title;
        if (isImg) currentFiles[currentIndex].description = description;

        // Sync thumbnail data + visible name.
        var $thumb = $('.file-preview-image[data-file-id="' + file.fileId + '"]');
        $thumb.data('title', title).data('description', description);
        $thumb.closest('.file-preview-item')
              .find('.file-name')
              .text(title || file.fileName);

        $saveStatus.text('Saving...').removeClass('saved error').addClass('saving');

        TSSGAjax.post('tssg_update_file_meta', {
            file_id:     file.fileId,
            title:       title,
            description: description,
        }, { silentFail: true })
        .done(function () {
            $saveStatus.text('Saved').removeClass('saving error').addClass('saved');
            setTimeout(function () {
                $saveStatus.text('').removeClass('saved');
            }, SAVED_FLASH_MS);
        })
        .fail(function (res, textStatus) {
            $saveStatus.text(res === null ? 'Network error' : 'Save failed')
                       .removeClass('saving saved').addClass('error');
            void textStatus;
        });
    }

    // -- Open modal

    $(document).on('click', '.file-preview-image', function (e) {
        if ($(e.target).closest('.file-preview-remove, .file-preview-download').length) return;

        var $wrapper  = $(this).closest('.tssg-file-upload');
        var clickedId = $(this).data('file-id');

        currentFiles = collectFiles($wrapper);
        currentIndex = 0;

        for (var i = 0; i < currentFiles.length; i++) {
            if (currentFiles[i].fileId === clickedId) {
                currentIndex = i;
                break;
            }
        }

        loadFile(currentIndex);
        swipe.open();
    });

    $closeBtn.on('click', function () { swipe.close(); });
    $modal.on('click', '.tssg-file-modal-overlay', function () { swipe.close(); });

    // -- Title editing

    $modal.on('focus', '.tssg-file-modal-title', function () {
        var $title = $(this);
        if ($title.hasClass('is-placeholder')) {
            $title.text('').removeClass('is-placeholder');
        }

        var range = document.createRange();
        var sel   = window.getSelection();
        range.selectNodeContents(this);
        sel.removeAllRanges();
        sel.addRange(range);
    });

    $modal.on('blur', '.tssg-file-modal-title', function () {
        var $title = $(this);
        var file   = currentFiles[currentIndex];
        var text   = $title.text().trim();

        if (!text) {
            var fallback = titleWasEdited ? 'Untitled' : file.fileName;
            $title.text(fallback).addClass('is-placeholder');
        } else {
            $title.removeClass('is-placeholder');
            titleWasEdited = true;
        }
    });

    $modal.on('input', '.tssg-file-modal-title', function () {
        titleWasEdited = true;
        $(this).removeClass('is-placeholder');
        clearTimeout(saveTimeout);
        $saveStatus.text('Unsaved...').removeClass('saved error saving');
        saveTimeout = setTimeout(saveFileMeta, AUTOSAVE_MS);
    });

    // -- Description autosave (images only)

    $modal.on('input', '.tssg-file-modal-description', function () {
        clearTimeout(saveTimeout);
        $saveStatus.text('Unsaved...').removeClass('saved error saving');
        saveTimeout = setTimeout(saveFileMeta, AUTOSAVE_MS);
    });

    $modal.on('blur', '.tssg-file-modal-title, .tssg-file-modal-description', function () {
        clearTimeout(saveTimeout);
        saveFileMeta();
    });

    // -- Navigation

    $modal.on('click', '.tssg-file-modal-prev', function () {
        if (currentIndex > 0) loadFile(currentIndex - 1, 'prev');
    });

    $modal.on('click', '.tssg-file-modal-next', function () {
        if (currentIndex < currentFiles.length - 1) loadFile(currentIndex + 1, 'next');
    });

    $(document).on('keydown', function (e) {
        if (!swipe.isOpen()) return;

        if (e.key === 'ArrowLeft'  && currentIndex > 0) {
            loadFile(currentIndex - 1, 'prev');
        } else if (e.key === 'ArrowRight' && currentIndex < currentFiles.length - 1) {
            loadFile(currentIndex + 1, 'next');
        }
    });

    // -- Stage interaction
    //
    // An image tap toggles the chrome on mobile. A tap on the empty
    // letterbox (the stage background, not the media or chrome) closes
    // the modal, matching standard full-screen lightbox behavior.

    $content.on('click', function (e) {
        var $t = $(e.target);

        if ($t.closest(
            '.tssg-file-modal-info, .tssg-file-modal-header-actions, '
            + '.tssg-file-modal-prev, .tssg-file-modal-next, '
            + '.tssg-file-modal-doc-wrapper'
        ).length) {
            return;
        }

        if ($t.closest('.tssg-file-modal-img-wrapper').length) {
            if (window.innerWidth <= MOBILE_BP) toggleControls();
            return;
        }

        swipe.close();
    });
});

// assets/js/admin/file-upload.js
// Copyright (c) 2026 The Solo Software Group

/**
 * File Upload
 *
 * Handles file uploads for both settings (single file, URL-based)
 * and model attachments (multiple files, gallery-style).
 *
 * Large JPEG and PNG are downscaled in the browser before upload
 * (TSSGFile.downscaleImage) so the bytes over the wire are small;
 * the server still normalizes whatever arrives. GIF and WebP and
 * anything already within bounds upload unchanged.
 *
 * Model uploads run through a concurrency pool of three. Each file
 * gets a tile with a circular progress ring. A browser-downscaled
 * body sends almost instantly and the server store/link phase reports
 * nothing, so the ring is paced on time rather than bytes: it eases
 * toward a ceiling over roughly the measured upload time, climbing
 * through the server phase, then resolves to a preview card or an
 * independent loud error state with retry. The upload and the
 * File-row link are one request, so a failed link can never leave an
 * orphaned attachment.
 *
 * Settings branding fields accept images only and may carry a crop
 * mode; a crop-enabled field routes the selected image through the
 * crop modal (TSSGImageCrop) before the cropped file takes the normal
 * settings upload path. The settings upload returns a promise so the
 * crop modal can show its own processing state and surface failure.
 *
 * All file types render the same card treatment: clickable preview
 * wrapper, X remove, download overlay. Images show thumbnails;
 * documents show type-matched dashicons.
 *
 * Preview cards, tiles, the upload prompt, and the More/Less toggle
 * are all cloned from <template> elements rendered by Blade.
 * No HTML strings in JS.
 *
 * Validation errors render inline as .field-message spans matching
 * the rest of the save-core validation pattern.
 *
 * Model attachments upload as private (served through the streaming
 * endpoint); settings branding uploads stay public. A gallery inside
 * data-model-scope (the email modal) belongs to the record that scope
 * names, and its wrapper hears tssg:files-changed when a file is
 * added, removed or put back.
 *
 * Requires: jQuery, TSSGAjax, TSSGFile, TSSGUndo, TSSGFileUpload
 */

jQuery(function ($) {
    'use strict';

    var PAGINATION_INCREMENT = 20;
    var INLINE_THRESHOLD     = 2;
    var POOL_SIZE            = 3;

    // Branding (settings) uploads accept images only. The server
    // enforces the same allowlist on the no-model path.
    var BRANDING_TYPES = { 'image/jpeg': true, 'image/png': true };

    // -- Error helpers (parallel to save-core's field-message UI)

    function showUploadError($wrapper, res) {
        var level    = (res && res.level) || 'error';
        var message  = (res && res.message) || 'Something went wrong.';
        var msgClass = 'field-message field-message--' + level;

        var $msg = $wrapper.find('> .field-message');
        if ($msg.length) {
            $msg.attr('class', msgClass).text(message);
        } else {
            $('<span>').attr({ class: msgClass, role: 'alert' })
                       .text(message)
                       .appendTo($wrapper);
        }
    }

    function clearUploadError($wrapper) {
        $wrapper.find('> .field-message').remove();
    }

    function parseError(data) {
        if (data && typeof data === 'object' && data.message) return data;
        return { message: data || 'Unknown error.', level: 'error' };
    }

    // -- Template cloning

    /**
     * Clone a template and replace __PLACEHOLDER__ tokens. Returns
     * a string (not jQuery) for callers that want to prepend HTML.
     */
    function cloneTemplate(id, replacements) {
        var tmpl = document.getElementById(id);
        if (!tmpl) return '';

        var html = tmpl.innerHTML;
        if (replacements) {
            Object.keys(replacements).forEach(function (key) {
                var re  = new RegExp('__' + key + '__', 'g');
                var val = replacements[key] === null || replacements[key] === undefined
                    ? ''
                    : String(replacements[key]);
                html = html.replace(re, val);
            });
        }
        return html;
    }

    // -- Effective upload cap, localized from the server

    function maxBytes() {
        return (window.TSSGFileUpload && window.TSSGFileUpload.maxBytes) || 0;
    }

    function overSizeMessage() {
        return 'File is too large (max ' + TSSGFile.formatFileSize(maxBytes()) + ').';
    }

    // -- Client-side downscale bounds, localized from the server so
    // the browser and ImageProcessor target one size and quality.

    function uploadMaxEdge() {
        return (window.TSSGFileUpload && window.TSSGFileUpload.maxEdge) || 0;
    }

    function uploadQuality() {
        var q = window.TSSGFileUpload && window.TSSGFileUpload.quality;
        return q ? q / 100 : 0;
    }

    // Downscale each file before its upload. Decodes are bounded by the
    // upload pool, so at most POOL_SIZE run at once. A decode that does
    // not settle within the timeout falls back to the original file, so
    // a stalled encode never holds its pool slot open.

    var DOWNSCALE_TIMEOUT = 10000;

    function prepareUpload(file) {
        if (!TSSGFile.downscaleImage) {
            return Promise.resolve(file);
        }

        return new Promise(function (resolve) {
            var settled = false;

            function finish(result) {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                resolve(result || file);
            }

            var timer = setTimeout(function () { finish(file); }, DOWNSCALE_TIMEOUT);

            TSSGFile.downscaleImage(file, uploadMaxEdge(), uploadQuality())
                .then(function (out) { finish(out); }, function () { finish(file); });
        });
    }

    // -- Upload zone (click + drag/drop)

    $(document).on('click', '.upload-zone', function (e) {
        var $t = $(e.target);
        if ($t.hasClass('remove-file')
            || $t.hasClass('change-file')
            || $t.closest('.preview-actions, .change-file, .remove-file').length) {
            return;
        }
        $('#' + $(this).data('target')).click();
    });

    // The zone's prompt is its control from a keyboard (role="button"
    // in the templates), since a drop needs a pointer: Enter or Space
    // on it opens the picker as a click on the zone does.
    $(document).on('keydown', '.upload-zone > .upload-prompt[role="button"]', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        $(this).closest('.upload-zone').trigger('click');
    });

    $(document).on('dragover dragenter', '.upload-zone', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('drag-over');
    });

    $(document).on('dragleave dragend drop', '.upload-zone', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('drag-over');
    });

    $(document).on('drop', '.upload-zone', function (e) {
        var files = e.originalEvent.dataTransfer.files;
        if (!files.length) return;

        var targetId = $(this).data('target');
        var $input   = $('#' + targetId);
        $input[0].files = files;
        $input.trigger('change');
    });

    // -- File selection

    $(document).on('change', '.file-input-hidden', function () {
        var $input = $(this);
        var files  = this.files;
        if (!files || !files.length) return;

        var $wrapper  = $input.closest('.tssg-file-upload');
        var $zone     = $wrapper.find('.upload-zone');
        var uploadDir = $wrapper.data('upload-dir') || 'general';
        var multiple  = !!$wrapper.data('multiple');

        clearUploadError($wrapper);

        // Settings upload -- single file, URL to a hidden input.
        var $hiddenUrl = $wrapper.find('.file-url-input');
        if ($hiddenUrl.length) {
            var single = files[0];
            var cap    = maxBytes();
            if (cap && single.size > cap) {
                showUploadError($wrapper, { message: overSizeMessage(), level: 'error' });
                $input.val('');
                return;
            }
            if (!BRANDING_TYPES[single.type]) {
                showUploadError($wrapper, { message: 'Use a PNG or JPG image.', level: 'error' });
                $input.val('');
                return;
            }

            // Crop-enabled branding fields route through the crop modal
            // first. onConfirm returns the upload promise so the modal
            // can show its own processing state and report failure.
            var cropMode = $wrapper.data('crop');
            if (cropMode && window.TSSGImageCrop && TSSGImageCrop.available()) {
                TSSGImageCrop.open(single, cropMode, function (cropped) {
                    return uploadSingleFile(cropped, $wrapper, $zone, $hiddenUrl, uploadDir);
                });
                $input.val('');
                return;
            }

            uploadSingleFile(single, $wrapper, $zone, $hiddenUrl, uploadDir)
                .fail(function (err) { showUploadError($wrapper, err); });
            $input.val('');
            return;
        }

        // Model upload -- per-file tiles through the pool.
        var queue = multiple ? Array.prototype.slice.call(files) : [files[0]];
        startModelUpload(queue, $wrapper, uploadDir);
        $input.val('');
    });

    // -- Settings upload (URL goes to a hidden input)
    //
    // Returns a promise resolving with the upload data on success and
    // rejecting with an {message, level} error on failure, so a caller
    // (the crop modal) can drive its own processing and error UI. The
    // success preview and hidden-input write happen here regardless.

    function uploadSingleFile(file, $wrapper, $zone, $hiddenUrl, uploadDir) {
        var dfd = $.Deferred();
        $zone.addClass('uploading');

        prepareUpload(file).then(function (uploadFile) {
            var formData = buildUploadFormData(uploadFile, uploadDir, false);

            $.ajax({
                url:         TSSGAjax.ajaxUrl(),
                type:        'POST',
                data:        formData,
                processData: false,
                contentType: false,
            })
            .done(function (response) {
                if (response && response.success) {
                    clearUploadError($wrapper);
                    $hiddenUrl.val(response.data.url).trigger('blur');

                    if (TSSGFile.isImage(response.data.type)) {
                        paintSettingsImagePreview($zone, response.data.url);
                    }
                    dfd.resolve(response.data);
                } else {
                    dfd.reject(parseError(response && response.data));
                }
            })
            .fail(function () {
                dfd.reject({ message: 'Upload failed: network error.', level: 'error' });
            })
            .always(function () {
                $zone.removeClass('uploading');
            });
        });

        return dfd.promise();
    }

    function settingLoadingText($zone) {
        var crop = $zone.closest('.tssg-file-upload').data('crop');
        if (crop === 'square') return 'Formatting photo for system messages';
        if (crop === 'free')   return 'Preparing your logo';
        return 'Finishing up';
    }

    /**
     * Settings image preview. Holds a centered ring in the zone while
     * the uploaded image is fetched, then swaps to the thumbnail on
     * load, so the field is never blank after the crop modal closes.
     * Markup is cloned from component templates; none lives in JS.
     */
    function paintSettingsImagePreview($zone, url) {
        $zone.html(cloneTemplate('tmpl-settings-file-loading', { TEXT: settingLoadingText($zone) }));

        var img = new Image();
        img.onload = img.onerror = function () {
            $zone.html(cloneTemplate('tmpl-settings-file-preview', { URL: url }));
        };
        img.src = url;
    }

    // -- Model upload: concurrency pool of three

    var pending = [];
    var active  = 0;

    function enqueue(job) {
        pending.push(job);
        pump();
    }

    function pump() {
        while (active < POOL_SIZE && pending.length) {
            var job = pending.shift();
            active++;
            uploadOne(job, function () {
                active--;
                pump();
            });
        }
    }

    function startModelUpload(files, $wrapper, uploadDir) {
        var $queue = $wrapper.find('.tssg-file-upload-queue');
        var cap    = maxBytes();

        files.forEach(function (file) {
            var $tile = buildTile(file);
            $queue.append($tile);

            if (cap && file.size > cap) {
                // Oversize: never uploaded. Dismiss only, retry is futile.
                failTile($tile, overSizeMessage(), false, null);
                return;
            }

            enqueue({ file: file, $tile: $tile, $wrapper: $wrapper, dir: uploadDir });
        });
    }

    function uploadOne(job, done) {
        resetTileUploading(job.$tile);

        // Downscale before sending; the pool slot is held through it, so
        // no more than POOL_SIZE decode and upload at once.
        prepareUpload(job.file).then(function (uploadFile) {
            job.file = uploadFile;

            var formData = buildUploadFormData(uploadFile, job.dir, true, job.$wrapper);
            var xhr      = new XMLHttpRequest();

            xhr.open('POST', TSSGAjax.ajaxUrl(), true);

            xhr.onload = function () {
                var res = null;
                try { res = JSON.parse(xhr.responseText); } catch (err) { res = null; }

                if (xhr.status >= 200 && xhr.status < 300 && res && res.success) {
                    completeTile(job, res.data);
                } else {
                    var msg = (res && res.data && res.data.message)
                        ? res.data.message
                        : 'Upload failed. Please try again.';
                    failTile(job.$tile, msg, true, job);
                }
                done();
            };

            xhr.onerror = function () {
                failTile(job.$tile, 'Upload failed: network error.', true, job);
                done();
            };

            xhr.send(formData);
        });
    }

    // -- Upload tile state

    function buildTile(file) {
        var $tile = $(cloneTemplate('tmpl-file-upload-tile'));

        $tile.find('.file-upload-tile__name').text(file.name);

        if (TSSGFile.isImage(file.type)) {
            var url = URL.createObjectURL(file);
            $tile.addClass('is-image').data('object-url', url);
            $tile.find('.file-upload-tile__thumb').attr('src', url);
        } else {
            $tile.addClass('is-doc');
            $tile.find('.file-upload-tile__icon .dashicons')
                 .addClass(TSSGFile.fileTypeIcon(file.type));
        }

        return $tile;
    }

    function resetTileUploading($tile) {
        $tile.removeClass('is-error can-retry')
             .addClass('is-uploading')
             .removeData('job');
        $tile.find('.file-upload-tile__status').text('');
        startTrickle($tile);
    }

    // Progress is paced on time, not bytes. A browser-downscaled upload
    // is only tens of KB, so the XHR upload finishes almost at once and
    // most of the wall-clock is the server store/link phase, which
    // reports nothing. A byte readout would jump to full then freeze for
    // a couple of seconds and read as a hang. Instead the ring eases
    // toward a ceiling just under full over roughly the measured upload
    // time, climbing through the server phase and never completing on
    // its own; the tile resolves to its preview card when the response
    // lands. The CSS transition smooths the steps between. The interval
    // and factor are tuned to reach about 80% by ~2s (the observed warm
    // upload) and approach the ceiling by ~4s for a slower one.

    var TRICKLE_CEILING  = 92;
    var TRICKLE_INTERVAL = 200;
    var TRICKLE_FACTOR   = 0.16;

    function setRing($tile, pct) {
        var ring = $tile.find('.file-upload-tile__ring')[0];
        if (ring) ring.style.setProperty('--pct', pct);
    }

    function startTrickle($tile) {
        stopTrickle($tile);
        $tile.data('trickle-target', 0);
        setRing($tile, 0);

        var timer = setInterval(function () {
            var current = $tile.data('trickle-target') || 0;
            var stepped = current + (TRICKLE_CEILING - current) * TRICKLE_FACTOR;
            if (stepped > TRICKLE_CEILING - 0.5) stepped = TRICKLE_CEILING - 0.5;
            $tile.data('trickle-target', stepped);
            setRing($tile, stepped);
        }, TRICKLE_INTERVAL);

        $tile.data('trickle-timer', timer);
    }

    function stopTrickle($tile) {
        var timer = $tile.data('trickle-timer');
        if (timer) {
            clearInterval(timer);
            $tile.removeData('trickle-timer');
        }
    }

    function completeTile(job, data) {
        stopTrickle(job.$tile);
        if (!data || !data.id) {
            failTile(job.$tile, 'Upload failed. Please try again.', true, job);
            return;
        }
        revokeTile(job.$tile);
        paintPreviewCard(job.$wrapper, data);
        job.$tile.fadeOut(200, function () { $(this).remove(); });
        job.$wrapper.trigger('tssg:files-changed');
    }

    function failTile($tile, message, canRetry, job) {
        stopTrickle($tile);
        $tile.removeClass('is-uploading').addClass('is-error');
        if (canRetry) {
            $tile.addClass('can-retry');
            if (job) $tile.data('job', job);
        }
        $tile.find('.file-upload-tile__status').text(message);
    }

    function revokeTile($tile) {
        var url = $tile.data('object-url');
        if (url) {
            URL.revokeObjectURL(url);
            $tile.removeData('object-url');
        }
    }

    $(document).on('click', '.file-upload-tile__retry', function () {
        var $tile = $(this).closest('.file-upload-tile');
        var job   = $tile.data('job');
        if (!job) return;
        $tile.removeData('job');
        enqueue(job);
    });

    $(document).on('click', '.file-upload-tile__dismiss', function () {
        var $tile = $(this).closest('.file-upload-tile');
        revokeTile($tile);
        $tile.remove();
    });

    // -- Committed preview card (from the merged upload response)

    function paintPreviewCard($wrapper, data) {
        var type = data.type;

        var html = TSSGFile.isImage(type)
            ? cloneTemplate('tmpl-file-preview-image', {
                FILE_ID:   data.id,
                URL:       data.url,
                FILE_TYPE: type,
                FILE_NAME: data.name,
                FILE_SIZE: data.size || 0,
            })
            : cloneTemplate('tmpl-file-preview-generic', {
                FILE_ID:    data.id,
                URL:        data.url,
                FILE_TYPE:  type,
                FILE_NAME:  data.name,
                FILE_SIZE:  data.size || 0,
                ICON_CLASS: TSSGFile.fileTypeIcon(type),
            });

        $wrapper.find('.file-previews').prepend(html);
        updatePagination($wrapper);
    }

    // The record a gallery's files belong to: the page's own, or the
    // one a part of the page writes instead (data-model-scope: the
    // email modal's draft).
    function recordOf($el) {
        var $scope = $el ? $el.closest('[data-model-scope]') : $();

        return {
            model_class: $scope.length ? ($scope.attr('data-model-class') || '') : ($('#model-class').val() || ''),
            model_id:    $scope.length ? ($scope.attr('data-model-id') || '') : ($('#model-id').val() || ''),
        };
    }

    function buildUploadFormData(file, uploadDir, isPrivate, $wrapper) {
        var fd = new FormData();
        fd.append('action',     'tssg_upload_file');
        fd.append('nonce',      TSSGAjax.nonce('tssg_upload_file'));
        fd.append('file',       file);
        fd.append('upload_dir', uploadDir);
        fd.append('private',    isPrivate ? '1' : '0');

        // Gallery uploads carry the model context so the upload and the
        // File-row link happen in one request.
        if (isPrivate) {
            var record = recordOf($wrapper);

            fd.append('model_class', record.model_class);
            fd.append('model_id',    record.model_id);
        }
        return fd;
    }

    // -- Pagination

    function initPagination($wrapper) {
        var $previews = $wrapper.find('.file-previews');
        var $wrap     = $previews.parent();
        var $items    = $previews.find('.file-preview-item');
        var total     = $items.length;

        // While a search filter is active it owns visibility; leave it.
        if ($previews.hasClass('is-searching')) return;

        // The search affordance shows only when there is enough to search.
        $wrap.find('.file-previews-search').toggle(total > INLINE_THRESHOLD);

        if (total <= INLINE_THRESHOLD) {
            $previews.removeClass('has-more expanded');
            $items.removeClass('hidden');
            $wrap.find('.file-previews-toggle').remove();
            return;
        }

        $previews
            .addClass('has-more')
            .removeClass('expanded')
            .data('visible', 0)
            .data('increment', PAGINATION_INCREMENT);

        $items.removeClass('hidden');

        var $btn = $wrap.find('.file-previews-toggle');
        if (!$btn.length) {
            $wrap.append(cloneTemplate('tmpl-file-previews-toggle'));
        } else {
            $btn.removeClass('collapse').find('.toggle-text').text('More');
        }
    }

    function updatePagination($wrapper) {
        initPagination($wrapper);
    }

    $('.tssg-file-upload').each(function () {
        initPagination($(this));
    });

    // -- Toggle pagination (More / Less)

    $(document).on('click', '.file-previews-toggle', function () {
        var $btn      = $(this);
        var $wrapper  = $btn.closest('.tssg-file-upload, .tssg-file-previews-wrapper');
        var $previews = $wrapper.find('.file-previews');
        var $items    = $previews.find('.file-preview-item');
        var total     = $items.length;
        var increment = parseInt($previews.data('increment'), 10) || PAGINATION_INCREMENT;
        var visible   = parseInt($previews.data('visible'), 10)   || 0;

        if ($btn.hasClass('collapse')) {
            $previews.removeClass('expanded').data('visible', 0);
            $items.removeClass('hidden');
            $btn.removeClass('collapse').find('.toggle-text').text('More');
            $previews[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }

        if (visible === 0) {
            $previews.addClass('expanded');
            visible = Math.min(increment, total);
        } else {
            visible = Math.min(visible + increment, total);
        }

        $items.each(function (i) {
            $(this).toggleClass('hidden', i >= visible);
        });

        $previews.data('visible', visible);

        if (visible >= total) {
            $btn.addClass('collapse').find('.toggle-text').text('Less');
        } else {
            $btn.removeClass('collapse').find('.toggle-text').text('More');
        }
    });

    // -- Download (stop propagation so modal doesn't open)

    $(document).on('click', '.file-preview-download', function (e) {
        e.stopPropagation();
    });

    // -- Edit file name from thumbnail

    // The pencil is a button to a keyboard too (role="button" in the
    // templates): Enter or Space starts the rename as a click does.
    $(document).on('keydown', '.file-name-edit-icon', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        $(this).trigger('click');
    });

    $(document).on('click', '.file-name-edit-icon', function (e) {
        e.stopPropagation();

        var fileId      = $(this).data('file-id');
        var $fileInfo   = $(this).closest('.file-info');
        var $fileName   = $fileInfo.find('.file-name');
        var currentName = $fileName.text().trim();

        var $editWrap = $('<div>', { class: 'file-name-edit-wrapper' });
        var $input    = $('<input>', {
            type:         'text',
            class:        'file-name-input',
            value:        currentName,
            'aria-label': 'File name',
        });
        var $cancel   = $('<button>', {
            type:  'button',
            class: 'file-name-cancel',
            title: 'Cancel',
            html:  '<span class="dashicons dashicons-no-alt"></span>',
        });

        $editWrap.append($input).append($cancel);
        $fileName.replaceWith($editWrap);
        $(this).hide();
        $input.focus().select();

        function cancelEdit() {
            $editWrap.replaceWith($('<span>', { class: 'file-name', text: currentName }));
            $fileInfo.find('.file-name-edit-icon').show();
        }

        function saveEdit() {
            var newTitle = $input.val().trim();
            $editWrap.replaceWith($('<span>', { class: 'file-name', text: newTitle || currentName }));
            $fileInfo.find('.file-name-edit-icon').show();

            if (newTitle && newTitle !== currentName) {
                TSSGAjax.post('tssg_update_file_meta', {
                    file_id:     fileId,
                    title:       newTitle,
                    description: '',
                }, { silentFail: true });

                $('.file-preview-image[data-file-id="' + fileId + '"]')
                    .data('title', newTitle)
                    .attr('data-title', newTitle);
            }
        }

        $input.on('blur keypress', function (e2) {
            if (e2.type === 'keypress' && e2.which !== 13) return;
            saveEdit();
        });

        $cancel.on('click', function (e2) {
            e2.stopPropagation();
            cancelEdit();
        });

        $input.on('keydown', function (e2) {
            if (e2.key === 'Escape') {
                e2.preventDefault();
                cancelEdit();
            }
        });
    });

    // -- Remove file from model (X on thumbnail)
    //
    // Soft-delete with a 5s undo window. The detach is reversible
    // server-side until the cleanup task purges the attachment.

    $(document).on('click', '.file-preview-remove', function (e) {
        e.stopPropagation();

        var fileId     = $(this).data('file-id');
        var $item      = $(this).closest('.file-preview-item');
        var $wrapper   = $item.closest('.tssg-file-upload');
        var record     = recordOf($wrapper);
        var modelClass = record.model_class;
        var modelId    = record.model_id;

        TSSGUndo.run({
            $nodes:  $item,
            message: 'File removed',
            remove: function () {
                return TSSGAjax.post('tssg_detach_file', {
                    model_class: modelClass,
                    model_id:    modelId,
                    file_id:     fileId,
                }, { silentFail: true });
            },
            restore: function () {
                return TSSGAjax.post('tssg_reattach_file', {
                    model_class: modelClass,
                    model_id:    modelId,
                    file_id:     fileId,
                });
            },
            onRemoved:    function () { updatePagination($wrapper); $wrapper.trigger('tssg:files-changed'); },
            onRestored:   function () { updatePagination($wrapper); $wrapper.trigger('tssg:files-changed'); },
            onRemoveFail: function (res) {
                showUploadError($wrapper, parseError(res && res.data));
            },
        });
    });

    // -- Remove file from settings (text Remove button)

    $(document).on('click', '.remove-file', function (e) {
        e.stopPropagation();

        var $wrapper   = $(this).closest('.tssg-file-upload');
        var $hiddenUrl = $wrapper.find('.file-url-input');
        if (!$hiddenUrl.length) return;

        $hiddenUrl.val('').trigger('blur');
        clearUploadError($wrapper);

        $wrapper.find('.upload-zone').html(cloneTemplate('tmpl-upload-zone-empty'));
    });

    // -- Change file (settings only)

    $(document).on('click', '.change-file', function (e) {
        e.stopPropagation();

        var $wrapper = $(this).closest('.tssg-file-upload');
        var targetId = $wrapper.find('.file-input-hidden').attr('id');
        $('#' + targetId).click();
    });

    // -- Thumbnail search (client-side filter over committed preview cards)
    //
    // A search icon reveals an input that filters the preview cards by
    // display name and original file name. While a term is active the
    // collapse clamp is dropped (is-searching) and the More/Less toggle is
    // hidden so every match shows; clearing restores pagination. The field
    // is opt-out per gallery via searchableThumbSelect=false.

    function applyThumbSearch($search, term) {
        var $wrapper  = $search.closest('.tssg-file-upload');
        var $previews = $wrapper.find('.file-previews');
        var $items    = $previews.find('.file-preview-item');
        var $clear    = $search.find('.file-search-clear');
        var $empty    = $search.find('.file-search-empty');

        term = (term || '').toLowerCase().trim();

        if (!term) {
            $previews.removeClass('is-searching');
            $items.removeClass('search-hidden');
            $clear.hide();
            $empty.hide();
            initPagination($wrapper);
            return;
        }

        $previews.addClass('is-searching');
        $items.removeClass('hidden');
        $clear.show();

        var matches = 0;
        $items.each(function () {
            var $item = $(this);
            var name  = ($item.find('.file-name').text() || '').toLowerCase();
            var orig  = ($item.find('.file-preview-image').attr('data-file-name') || '').toLowerCase();
            var hit   = name.indexOf(term) !== -1 || orig.indexOf(term) !== -1;
            $item.toggleClass('search-hidden', !hit);
            if (hit) matches++;
        });

        $empty.toggle(matches === 0);
    }

    $(document).on('click', '.file-search-toggle', function () {
        var $search = $(this).closest('[data-file-search]');
        var $field  = $search.find('.file-search-field');
        var $input  = $search.find('.file-search-input');
        var opening = !$field.is(':visible');

        $field.toggle(opening);
        $(this).attr('aria-expanded', opening ? 'true' : 'false');

        if (opening) {
            $input.trigger('focus');
        } else {
            $input.val('');
            applyThumbSearch($search, '');
        }
    });

    $(document).on('input', '.file-search-input', function () {
        var $search = $(this).closest('[data-file-search]');
        applyThumbSearch($search, $(this).val());
    });

    $(document).on('click', '.file-search-clear', function () {
        var $search = $(this).closest('[data-file-search]');
        $search.find('.file-search-input').val('').trigger('focus');
        applyThumbSearch($search, '');
    });

});
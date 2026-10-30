// assets/js/shared/file-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGFile - shared file display helpers used by file-upload
 * and file-modal.
 *
 * Public API (window.TSSGFile):
 *   fileTypeIcon(mimeType)        dashicon class for a mime type
 *   formatFileSize(bytes)         human-readable byte size
 *   isImage(mimeType)             true when mime starts with image/
 *   downscaleImage(file, edge, q) Promise<File> shrunk for upload
 *
 * Requires: none
 */

(function (window) {
    'use strict';

    var ICON_MAP = [
        { match: 'pdf',           icon: 'dashicons-pdf' },
        { match: 'word',          icon: 'dashicons-media-document' },
        { match: 'spreadsheet',   icon: 'dashicons-media-spreadsheet' },
        { match: 'excel',         icon: 'dashicons-media-spreadsheet' },
        { match: 'presentation',  icon: 'dashicons-media-interactive' },
        { match: 'powerpoint',    icon: 'dashicons-media-interactive' },
        { match: 'zip',           icon: 'dashicons-media-archive' },
        { match: 'compressed',    icon: 'dashicons-media-archive' },
    ];

    // Types shrunk in the browser. Mirrors the server: GIF and WebP
    // pass through so a canvas re-encode never flattens animation.
    var RESIZABLE = { 'image/jpeg': true, 'image/png': true };

    var DEFAULT_EDGE    = 2048;
    var DEFAULT_QUALITY = 0.82;

    function fileTypeIcon(mimeType) {
        if (!mimeType) return 'dashicons-media-default';
        if (mimeType.indexOf('text/') === 0) return 'dashicons-media-text';

        for (var i = 0; i < ICON_MAP.length; i++) {
            if (mimeType.indexOf(ICON_MAP[i].match) !== -1) return ICON_MAP[i].icon;
        }
        return 'dashicons-media-default';
    }

    function formatFileSize(bytes) {
        bytes = parseInt(bytes, 10) || 0;
        if (bytes < 1024)    return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    function isImage(mimeType) {
        return !!mimeType && mimeType.indexOf('image/') === 0;
    }

    /**
     * Re-encode a JPEG or PNG before upload. Resizes to the long-edge
     * cap when the image is larger, and always re-encodes so the canvas
     * output strips EXIF (including GPS) and bakes in orientation.
     * Resolves to the processed File, or the original on any failure or
     * for types/contexts that cannot be processed, so an upload is
     * never blocked.
     *
     * Browsers without createImageBitmap skip this and let the server
     * normalize the original.
     */
    function downscaleImage(file, maxEdge, quality) {
        maxEdge = maxEdge || DEFAULT_EDGE;
        quality = quality || DEFAULT_QUALITY;

        if (!file || !RESIZABLE[file.type] || typeof createImageBitmap !== 'function') {
            return Promise.resolve(file);
        }

        return createImageBitmap(file, { imageOrientation: 'from-image' })
            .then(function (bitmap) {
                var longEdge = Math.max(bitmap.width, bitmap.height);

                // Re-encode every image, not only oversize ones: the
                // canvas output carries no metadata, so this strips EXIF
                // (including GPS) from all uploads and bakes in the
                // orientation applied during decode. Resize only when the
                // image is larger than the cap.
                var scale = longEdge > maxEdge ? maxEdge / longEdge : 1;
                var w     = Math.round(bitmap.width * scale);
                var h     = Math.round(bitmap.height * scale);

                var canvas = document.createElement('canvas');
                canvas.width  = w;
                canvas.height = h;

                var ctx = canvas.getContext('2d');
                ctx.imageSmoothingEnabled = true;
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(bitmap, 0, 0, w, h);
                if (bitmap.close) bitmap.close();

                return new Promise(function (resolve) {
                    canvas.toBlob(function (blob) {
                        if (!blob) {
                            resolve(file);
                            return;
                        }
                        resolve(new File([blob], file.name, {
                            type:         file.type,
                            lastModified: Date.now(),
                        }));
                    }, file.type, quality);
                });
            })
            .catch(function () {
                return file;
            });
    }

    window.TSSGFile = {
        fileTypeIcon:   fileTypeIcon,
        formatFileSize: formatFileSize,
        isImage:        isImage,
        downscaleImage: downscaleImage,
    };

}(window));

// assets/js/admin/image-crop.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGImageCrop - crop modal for branding image uploads.
 *
 * Profile photo (square): a fixed square frame, the photo drags and
 * zooms behind it via a slider, and the export is a uniform 512 square.
 * Company logo (free): an adjustable crop box on a white stage (the
 * document context), with an optional background knockout that keys the
 * border colour to transparency. The slider zooms the logo behind the
 * frame.
 *
 * Cropper.js 2 is a family of custom elements rather than one object
 * with options. <cropper-canvas> is the stage and owns pointer and wheel
 * input; <cropper-image> is the photo, carrying its own transform matrix;
 * <cropper-selection> is the crop frame; <cropper-handle> elements decide
 * what a drag does by their action attribute. What used to be options
 * (drag mode, aspect ratio, crop box locks) is now the shape of that
 * tree, so each mode has its own template below and the constructor
 * mounts it into the modal's stage. The rule that the frame never leaves
 * the photo is not built in either; two cancelable events carry it: the
 * photo's 'transform' (it cannot move or shrink away from the frame) and
 * the frame's 'change' (it cannot be dragged or resized off the photo).
 *
 * A keyboard reaches the same moves: the stage is a stop for Tab, and
 * the arrow keys move the photo or the logo's frame (Shift sizes the
 * frame) through the same two events, beside the zoom slider and Reset.
 *
 * The background knockout is a native checkbox: the browser owns its
 * state and apply() reads it at save time, so it keys out the background
 * only when the box is checked. The default is unchecked, so a logo
 * keeps its background unless the user opts in.
 *
 * Owns its own modal show/hide and teardown because the element tree is
 * built after the modal is visible (the frame sizes itself from the
 * stage) and removed on close. Reuses the shared .tssg-modal-* shell.
 * The stage is sized from the viewport, and the elements lay nothing out
 * again when it changes, so a rotation or window resize that changes the
 * stage refits photo and frame from scratch, as the first open did.
 *
 * Save happens inside the modal: open() takes an onConfirm that returns
 * a promise (the upload). While it is pending the modal shows a
 * processing state, held a short minimum so a fast upload still
 * registers; it closes on success or shows a retryable error.
 *
 * Public API (window.TSSGImageCrop):
 *   available()                  Cropper loaded and the modal present
 *   open(file, mode, onConfirm)  mode 'square'|'free'; onConfirm -> promise
 *
 * Requires: jQuery, Cropper.js 2 (window.Cropper), TSSGCrop (localized sizes)
 */

(function (window, $) {
    'use strict';

    var BG_TOLERANCE  = 42;
    var MIN_STATUS_MS = 650;
    var ZOOM_RANGE      = 3;    // the slider runs from the fitted size to three times it
    var SQUARE_COVERAGE = 0.8;  // fixed frame, as a share of the stage's shorter side
    var FREE_COVERAGE   = 0.85; // first crop box, as a share of the fitted logo
    var EDGE_SLACK      = 0.05; // px; absorbs float error in the cover checks
    var KEY_STEP        = 10;   // px a press of an arrow key moves or sizes

    // Square: the frame is fixed and centred, the photo moves behind it.
    // One move handle covers the stage and another sits inside the frame;
    // with the frame neither movable nor resizable, a drag from either
    // reaches the photo. No shade element: the dim ring around the frame
    // is drawn in CSS, where it can be round.
    var SQUARE_TEMPLATE =
        '<cropper-canvas>' +
            '<cropper-image translatable scalable></cropper-image>' +
            '<cropper-handle action="move" plain></cropper-handle>' +
            '<cropper-selection aspect-ratio="1" initial-coverage="' + SQUARE_COVERAGE + '">' +
                '<cropper-handle action="move" plain></cropper-handle>' +
            '</cropper-selection>' +
        '</cropper-canvas>';

    // Free: an adjustable frame. The stage-level move handle drags the
    // logo when the pointer lands outside the frame; inside it, the
    // frame's own move handle drags the frame and the eight resize
    // handles size it. The shade dims the stage outside the frame. The
    // frame starts hidden and is sized from the fitted logo once that
    // has loaded, since initial-coverage would measure the stage.
    var FREE_TEMPLATE =
        '<cropper-canvas>' +
            '<cropper-image translatable scalable></cropper-image>' +
            '<cropper-shade hidden></cropper-shade>' +
            '<cropper-handle action="move" plain></cropper-handle>' +
            '<cropper-selection movable resizable outlined hidden>' +
                '<cropper-grid role="grid" covered></cropper-grid>' +
                '<cropper-handle action="move" plain></cropper-handle>' +
                '<cropper-handle action="n-resize"></cropper-handle>' +
                '<cropper-handle action="e-resize"></cropper-handle>' +
                '<cropper-handle action="s-resize"></cropper-handle>' +
                '<cropper-handle action="w-resize"></cropper-handle>' +
                '<cropper-handle action="ne-resize"></cropper-handle>' +
                '<cropper-handle action="nw-resize"></cropper-handle>' +
                '<cropper-handle action="se-resize"></cropper-handle>' +
                '<cropper-handle action="sw-resize"></cropper-handle>' +
            '</cropper-selection>' +
        '</cropper-canvas>';

    var $modal, $mount, $slider, $status;
    var cropper          = null;
    var cropperCanvas    = null;
    var cropperImage     = null;
    var cropperSelection = null;
    var objectUrl   = null;
    var sourceFile  = null;
    var onConfirmCb = null;
    var activeMode  = 'free';
    var minRatio    = 0;
    var maxRatio    = 0;
    var fittedStage = null;  // stage size the current fit was made for
    var settled     = false; // photo fitted: guards and controls are live
    var clamping    = false; // a guard is re-applying a clamped move of its own
    var build       = 0;     // bumps on build and teardown so a late promise is ignored

    function cfg() {
        return window.TSSGCrop || {};
    }

    // The UMD bundle publishes every export on one namespace object, so
    // the class is window.Cropper.default; a build that puts the class on
    // window.Cropper itself is accepted as well.
    function cropperClass() {
        var ns = window.Cropper;
        if (typeof ns === 'function') return ns;
        return (ns && typeof ns.default === 'function') ? ns.default : null;
    }

    function available() {
        return cropperClass() !== null
            && document.getElementById('tssg-image-crop-modal') !== null;
    }

    function cacheDom() {
        if ($modal) return;
        $modal  = $('#tssg-image-crop-modal');
        $mount  = $('#tssg-image-crop-mount');
        $slider = $('#tssg-image-crop-zoom');
        $status = $('#tssg-image-crop-status');
    }

    function resetBgCheckbox() {
        var el = document.getElementById('tssg-image-crop-bg');
        if (el) el.checked = false;
    }

    function open(file, mode, onConfirm) {
        if (!available()) return;
        cacheDom();

        if (objectUrl) URL.revokeObjectURL(objectUrl);

        activeMode  = (mode === 'square') ? 'square' : 'free';
        sourceFile  = file;
        onConfirmCb = onConfirm;
        objectUrl   = URL.createObjectURL(file);

        $modal.removeClass('mode-square mode-free is-ready').addClass('mode-' + activeMode);
        $mount.attr('aria-label', activeMode === 'square'
            ? 'Photo in its frame. The arrow keys move the photo.'
            : 'Logo frame. The arrow keys move the frame, and with Shift they size it.');

        resetBgCheckbox();
        hideStatus();
        $slider.val(0);

        // Show first: the frame measures the stage as the tree mounts,
        // and the photo is fitted once it has loaded.
        $modal.prop('hidden', false);
        buildCropper();
    }

    function buildCropper() {
        destroyCropper();

        var Cropper = cropperClass();
        var id      = build;

        // A detached <img> is all the constructor needs: it reads the src
        // and alt from it and mounts the template into the container
        // itself, so nothing in the modal carries the raw upload.
        var source = document.createElement('img');
        source.alt = 'Image to crop';
        source.src = objectUrl;

        cropper = new Cropper(source, {
            container: $mount[0],
            template:  activeMode === 'square' ? SQUARE_TEMPLATE : FREE_TEMPLATE,
        });
        cropperCanvas    = cropper.getCropperCanvas();
        cropperImage     = cropper.getCropperImage();
        cropperSelection = cropper.getCropperSelection();

        cropperImage.addEventListener('transform', onImageTransform);
        cropperSelection.addEventListener('change', onSelectionChange);

        cropperImage.$ready().then(function () {
            if (id === build) settle();
        }, function () {
            if (id === build) showStatus('error', 'That image could not be read.');
        });
    }

    /**
     * First fit, once the photo has loaded. Contain it on the stage and
     * take that scale as the slider's floor; in square mode the floor
     * rises to the scale that just covers the fixed frame, since a wide
     * or tall photo contained on the stage can be shorter than the frame.
     */
    function settle() {
        containImage();
        minRatio = currentRatio();
        if (activeMode === 'square') {
            minRatio = Math.max(minRatio, frameCoverRatio());
        }
        maxRatio = minRatio * ZOOM_RANGE;
        placeInitialView();
        fittedStage = stageSize();
        $modal.addClass('is-ready');
    }

    function stageSize() {
        return { width: cropperCanvas.offsetWidth, height: cropperCanvas.offsetHeight };
    }

    /**
     * The stage follows the viewport (52vh, 46vh on phones), so a
     * rotation or a window resize changes it under the cropper, and the
     * elements keep their old stage coordinates: part of the frame would
     * sit off the stage. When the size actually changed, fit again from
     * scratch. A resize that leaves the stage alone (a phone's address
     * bar coming and going) changes nothing.
     */
    function onStageResize() {
        if (!settled || !fittedStage) return;
        var size = stageSize();
        if (size.width === fittedStage.width && size.height === fittedStage.height) return;

        settled = false;
        if (activeMode === 'square') fitFrameToStage();
        settle();
    }

    // The fixed frame at SQUARE_COVERAGE of the stage's shorter side,
    // centred: what initial-coverage produced when the tree mounted,
    // recomputed for the stage's new size.
    function fitFrameToStage() {
        var size = stageSize();
        var edge = Math.round(Math.min(size.width, size.height) * SQUARE_COVERAGE);
        cropperSelection.$change(
            Math.round((size.width  - edge) / 2),
            Math.round((size.height - edge) / 2),
            edge, edge
        );
    }

    function containImage() {
        settled = false;
        cropperImage.$resetTransform();
        cropperImage.$center('contain');
    }

    // Photo at the floor scale, centred; in free mode the frame back on
    // the fitted logo. Shared by the first fit and the Reset action.
    function placeInitialView() {
        zoomToRatio(minRatio);
        if (activeMode === 'free') fitSelectionToImage();
        settled = true;
        setSlider(minRatio);
    }

    function reset() {
        if (!settled) return;
        containImage();
        placeInitialView();
    }

    // The scale at which the photo just covers the fixed frame, with a
    // pixel to spare so the frame's rounded edges never see a sliver.
    function frameCoverRatio() {
        var img = cropperImage.$image;
        return Math.max(
            (cropperSelection.width + 1)  / img.naturalWidth,
            (cropperSelection.height + 1) / img.naturalHeight
        );
    }

    /**
     * Size the frame to FREE_COVERAGE of the fitted logo and centre it
     * on the logo, the way the first crop box was sized from the image
     * before. Floored so rounding keeps it inside.
     */
    function fitSelectionToImage() {
        var photo = photoBox();
        var w = Math.max(1, Math.floor(photo.width  * FREE_COVERAGE));
        var h = Math.max(1, Math.floor(photo.height * FREE_COVERAGE));
        cropperSelection.$change(
            Math.round(photo.left + (photo.width  - w) / 2),
            Math.round(photo.top  + (photo.height - h) / 2),
            w, h
        );
    }

    // -- Zoom

    // The photo is only ever translated and scaled here, so its matrix
    // is [ratio, 0, 0, ratio, x, y] and the first entry is the zoom ratio.
    function currentRatio() {
        return cropperImage.$getTransform()[0];
    }

    /**
     * Zoom the photo to an absolute ratio about the centre of the stage,
     * as the slider expects. $zoom() takes a relative step (0.5 is half
     * again as large, -0.5 is two thirds) and an anchor measured from the
     * photo's own rendered box, so both are derived from the target.
     */
    function zoomToRatio(ratio) {
        var current = currentRatio();
        if (!(current > 0) || !(ratio > 0)) return;

        var factor = ratio / current;
        if (Math.abs(factor - 1) < 1e-9) return;

        var step  = factor >= 1 ? factor - 1 : 1 - 1 / factor;
        var stage = cropperCanvas.getBoundingClientRect();
        var photo = cropperImage.getBoundingClientRect();

        cropperImage.$zoom(
            step,
            stage.left + stage.width / 2 - photo.left,
            stage.top + stage.height / 2 - photo.top
        );
    }

    function setSlider(ratio) {
        if (maxRatio <= minRatio) { $slider.val(0); return; }
        var pct = (ratio - minRatio) / (maxRatio - minRatio);
        pct = Math.max(0, Math.min(1, pct));
        $slider.val(Math.round(pct * 1000));
    }

    function sliderToRatio(v) {
        return minRatio + (maxRatio - minRatio) * (v / 1000);
    }

    // -- Geometry (stage pixels: the stage's top-left is the origin,
    //    which is also the space of the frame's x/y/width/height)

    function stageBox(clientRect) {
        var stage = cropperCanvas.getBoundingClientRect();
        return {
            left:   clientRect.left - stage.left,
            top:    clientRect.top - stage.top,
            right:  clientRect.right - stage.left,
            bottom: clientRect.bottom - stage.top,
            width:  clientRect.width,
            height: clientRect.height,
        };
    }

    function photoBox() {
        return stageBox(cropperImage.getBoundingClientRect());
    }

    function frameBox() {
        var s = cropperSelection;
        return {
            left:   s.x,
            top:    s.y,
            right:  s.x + s.width,
            bottom: s.y + s.height,
            width:  s.width,
            height: s.height,
        };
    }

    /**
     * Where the photo would sit under a matrix that has not been applied
     * yet. The element is laid out at the photo's natural size in the
     * stage's top-left corner and CSS transforms it about its own centre,
     * so with no rotation or skew in play (b and c stay 0 here) the box
     * follows from the scale and the translation alone.
     */
    function photoBoxFor(m) {
        var img  = cropperImage.$image;
        var w    = img.naturalWidth * m[0];
        var h    = img.naturalHeight * m[3];
        var left = m[4] + (img.naturalWidth - w) / 2;
        var top  = m[5] + (img.naturalHeight - h) / 2;
        return { left: left, top: top, right: left + w, bottom: top + h, width: w, height: h };
    }

    function covers(outer, inner) {
        return outer.left   <= inner.left   + EDGE_SLACK
            && outer.top    <= inner.top    + EDGE_SLACK
            && outer.right  >= inner.right  - EDGE_SLACK
            && outer.bottom >= inner.bottom - EDGE_SLACK;
    }

    // -- Guards (the frame stays on the photo, as the previous cropper kept it)

    /**
     * The photo may not move or shrink away from the frame. A move that
     * would uncover it is shifted back per axis, so a drag along an edge
     * still slides the other way; a zoom that would leave the photo
     * smaller than the frame is held at the scale that just covers it.
     * The refused transform is replaced by the clamped one rather than
     * dropped. Either way the slider ends on the ratio actually applied,
     * which also tracks a pinch or wheel zoom.
     */
    function onImageTransform(e) {
        if (!settled || clamping) return;

        var proposed = e.detail.matrix;
        var m        = proposed.slice();
        var frame    = frameBox();
        var img      = cropperImage.$image;
        var floor    = Math.max(frame.width / img.naturalWidth, frame.height / img.naturalHeight);

        // Shrinking below the frame: hold the scale at the floor. The
        // photo's centre is (e + W/2, f + H/2) at any scale, so the zoom
        // keeps its own centre and only the size is capped.
        if (m[0] < floor && m[0] < e.detail.oldMatrix[0]) {
            m[0] = m[3] = Math.min(floor, e.detail.oldMatrix[0]);
        }

        var next = photoBoxFor(m);
        if (!covers(next, frame)) {
            m[4] += shiftToCover(next.left, next.right, frame.left, frame.right);
            m[5] += shiftToCover(next.top, next.bottom, frame.top, frame.bottom);
        }

        if (!sameMatrix(m, proposed)) {
            e.preventDefault();
            clamping = true;
            cropperImage.$setTransform(m);
            clamping = false;
        }

        setSlider(e.defaultPrevented ? currentRatio() : m[0]);
    }

    function sameMatrix(a, b) {
        for (var i = 0; i < 6; i++) {
            if (Math.abs(a[i] - b[i]) > 1e-9) return false;
        }
        return true;
    }

    // Distance to move a span [lo, hi] so it covers [frameLo, frameHi];
    // zero when it already does.
    function shiftToCover(lo, hi, frameLo, frameHi) {
        if (lo > frameLo) return frameLo - lo;
        if (hi < frameHi) return frameHi - hi;
        return 0;
    }

    /**
     * The frame may not be dragged or resized off the photo. A drag that
     * would cross an edge is clamped per axis; a resize that would is
     * refused, so it stops at the edge.
     */
    function onSelectionChange(e) {
        if (!settled || clamping) return;

        var d     = e.detail;
        var photo = photoBox();
        var minX  = Math.ceil(photo.left - EDGE_SLACK);
        var minY  = Math.ceil(photo.top - EDGE_SLACK);
        var maxX  = Math.floor(photo.right + EDGE_SLACK) - d.width;
        var maxY  = Math.floor(photo.bottom + EDGE_SLACK) - d.height;
        var x     = Math.min(Math.max(d.x, minX), maxX);
        var y     = Math.min(Math.max(d.y, minY), maxY);

        if (x === d.x && y === d.y) return;

        e.preventDefault();

        var isMove = d.width === cropperSelection.width && d.height === cropperSelection.height;
        if (isMove && maxX >= minX && maxY >= minY) {
            clamping = true;
            cropperSelection.$change(x, y);
            clamping = false;
        }
    }

    // -- Keyboard

    /**
     * The stage is a stop for Tab, and the arrow keys do what a drag
     * does there: a photo moves behind its fixed frame; a logo's frame
     * moves over the logo, and with Shift held is sized from its lower
     * right corner. Each step reaches the guards above as a drag's
     * does, so a key can no more leave the frame off the photo.
     */
    function onStageKey(e) {
        var dx = e.key === 'ArrowLeft' ? -KEY_STEP : (e.key === 'ArrowRight' ? KEY_STEP : 0);
        var dy = e.key === 'ArrowUp' ? -KEY_STEP : (e.key === 'ArrowDown' ? KEY_STEP : 0);
        if (!dx && !dy) return;

        e.preventDefault();
        if (!settled) return;

        if (activeMode === 'square') {
            cropperImage.$move(dx, dy);
        } else if (e.shiftKey) {
            var s = cropperSelection;
            s.$change(s.x, s.y, Math.max(1, s.width + dx), Math.max(1, s.height + dy));
        } else {
            cropperSelection.$move(dx, dy);
        }
    }

    // -- Teardown

    function destroyCropper() {
        build++;
        settled = false;
        if (cropper) {
            cropperImage.removeEventListener('transform', onImageTransform);
            cropperSelection.removeEventListener('change', onSelectionChange);
            cropper.destroy(); // lifts the element tree out of the stage
            cropper = cropperCanvas = cropperImage = cropperSelection = null;
        }
        if ($mount) $mount.empty();
    }

    function close() {
        destroyCropper();
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        if ($modal) $modal.prop('hidden', true).removeClass('is-ready');
        hideStatus();
        sourceFile  = null;
        onConfirmCb = null;
    }

    // -- Processing / error state (shown over the body during save)

    function setControlsDisabled(disabled) {
        $modal.find(
            '#tssg-image-crop-apply, #tssg-image-crop-cancel, ' +
            '#tssg-image-crop-close, .tssg-image-crop-zoom, ' +
            '[data-crop-action], #tssg-image-crop-bg'
        ).prop('disabled', disabled);
    }

    function showStatus(kind, message) {
        $status.removeClass('is-busy is-error')
               .addClass(kind === 'error' ? 'is-error' : 'is-busy');
        $status.find('.tssg-image-crop-status__text').text(message);
        $status.prop('hidden', false);
        setControlsDisabled(kind !== 'error');
    }

    function hideStatus() {
        if (!$status) return;
        $status.prop('hidden', true).removeClass('is-busy is-error');
        setControlsDisabled(false);
    }

    // -- Background knockout (logo only)

    function swapExt(name, ext) {
        return name.replace(/\.[^./\\]+$/, '') + '.' + ext;
    }

    /**
     * Knock out the border-connected background to transparency. Samples
     * the corner colour; bails if the corners are already transparent.
     * Flood-fills inward from the edges so same-colour detail inside the
     * mark is kept. Solid backgrounds only; a gradient or photographic
     * background will not key cleanly.
     */
    function removeBackground(canvas) {
        var w = canvas.width, h = canvas.height;
        if (!w || !h) return;

        var ctx = canvas.getContext('2d');
        var img = ctx.getImageData(0, 0, w, h);
        var d   = img.data;

        var corners = [
            0,
            (w - 1) * 4,
            (h - 1) * w * 4,
            ((h - 1) * w + (w - 1)) * 4,
        ];
        var sr = 0, sg = 0, sb = 0, opaque = 0;
        corners.forEach(function (i) {
            if (d[i + 3] > 16) { sr += d[i]; sg += d[i + 1]; sb += d[i + 2]; opaque++; }
        });
        if (opaque === 0) return;

        var br = sr / opaque, bg = sg / opaque, bb = sb / opaque;
        var tol2 = BG_TOLERANCE * BG_TOLERANCE;

        function matches(p) {
            var i = p * 4;
            if (d[i + 3] === 0) return true;
            var dr = d[i] - br, dg = d[i + 1] - bg, db = d[i + 2] - bb;
            return (dr * dr + dg * dg + db * db) <= tol2;
        }

        var visited = new Uint8Array(w * h);
        var stack   = [];

        function seed(x, y) {
            var p = y * w + x;
            if (!visited[p] && matches(p)) { visited[p] = 1; stack.push(p); }
        }

        var x, y;
        for (x = 0; x < w; x++) { seed(x, 0); seed(x, h - 1); }
        for (y = 0; y < h; y++) { seed(0, y); seed(w - 1, y); }

        while (stack.length) {
            var p = stack.pop();
            d[p * 4 + 3] = 0;
            var px = p % w, py = (p / w) | 0;
            if (px > 0)     seed(px - 1, py);
            if (px < w - 1) seed(px + 1, py);
            if (py > 0)     seed(px, py - 1);
            if (py < h - 1) seed(px, py + 1);
        }

        ctx.putImageData(img, 0, 0);
    }

    // -- Apply (export, then save through the caller's promise)

    /**
     * Export size for the logo: the framed area at its natural pixel
     * size, scaled down only when its longer edge passes the cap.
     * $toCanvas fits the frame's aspect inside the box it is given, so
     * the box is cut to that aspect here rather than handed the cap.
     */
    function logoExportSize(maxEdge) {
        var ratio   = currentRatio();
        var w       = cropperSelection.width / ratio;
        var h       = cropperSelection.height / ratio;
        var longest = Math.max(w, h);

        if (longest > maxEdge) {
            w *= maxEdge / longest;
            h *= maxEdge / longest;
        }
        return { width: Math.max(1, Math.round(w)), height: Math.max(1, Math.round(h)) };
    }

    function apply() {
        if (!cropper || !sourceFile) { close(); return; }
        if (!settled) return; // still loading; the click can wait

        var statusStart = Date.now();
        var id          = build;
        showStatus('busy', activeMode === 'square'
            ? 'Formatting photo for system messages...'
            : 'Preparing your logo...');

        var c       = cfg();
        var quality = c.quality ? c.quality / 100 : 0.82;
        var type    = sourceFile.type;
        var name    = sourceFile.name;
        var square  = activeMode === 'square';
        var edge    = c.avatarEdge || 512;
        var size    = square
            ? { width: edge, height: edge }
            : logoExportSize(c.logoMaxEdge || 600);

        // $toCanvas draws the framed area onto a fresh canvas and resolves
        // with it. beforeDraw runs on that canvas's context right before
        // the photo is drawn, so the smoothing settings land on the draw
        // itself, and the square export is laid on white first so a JPEG
        // never encodes uncovered slack as black.
        cropperSelection.$toCanvas({
            width:  size.width,
            height: size.height,
            beforeDraw: function (ctx, canvas) {
                ctx.imageSmoothingEnabled = true;
                ctx.imageSmoothingQuality = 'high';
                if (square) {
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, canvas.width, canvas.height);
                }
            },
        }).then(function (canvas) {
            if (id !== build) return; // closed while exporting

            if (!square) {
                // Key out the background only when the box is checked. Its
                // state is read here at save time from the native checkbox,
                // so an unchecked box never strips.
                var bg = document.getElementById('tssg-image-crop-bg');
                if (bg && bg.checked) {
                    removeBackground(canvas);
                    type = 'image/png';
                    name = swapExt(name, 'png');
                }
            }

            canvas.toBlob(function (blob) {
                if (id !== build) return;
                if (!blob) { close(); return; }

                var file   = new File([blob], name, { type: type, lastModified: Date.now() });
                var result = onConfirmCb ? onConfirmCb(file) : null;

                if (result && typeof result.then === 'function') {
                    result.then(function () {
                        var wait = Math.max(0, MIN_STATUS_MS - (Date.now() - statusStart));
                        setTimeout(close, wait);
                    }, function (err) {
                        showStatus('error', (err && err.message) || 'Upload failed. Try again.');
                    });
                } else {
                    close();
                }
            }, type, quality);
        }, function () {
            if (id === build) showStatus('error', 'Could not prepare the image. Try again.');
        });
    }

    // -- Wiring (delegated; the modal is rendered once on settings pages)

    $(document).on('click', '#tssg-image-crop-apply', apply);
    $(document).on(
        'click',
        '#tssg-image-crop-cancel, #tssg-image-crop-close, #tssg-image-crop-backdrop',
        close
    );

    $(document).on('keydown.tssgImageCrop', function (e) {
        if (e.key === 'Escape' && $modal && !$modal.prop('hidden')) {
            close();
        }
    });

    $(document).on('input', '#tssg-image-crop-zoom', function () {
        if (settled) zoomToRatio(sliderToRatio(parseInt(this.value, 10)));
    });

    $(document).on('click', '[data-crop-action="reset"]', reset);

    $(document).on('keydown', '#tssg-image-crop-mount', onStageKey);

    $(window).on('resize.tssgImageCrop', onStageResize);

    window.TSSGImageCrop = {
        available: available,
        open:      open,
    };

}(window, jQuery));

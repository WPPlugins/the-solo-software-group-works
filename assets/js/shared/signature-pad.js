// assets/js/shared/signature-pad.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGSignaturePad -- reusable canvas signature pad.
 *
 * Pointer based, so finger, stylus, and mouse all draw. The backing
 * store is scaled by devicePixelRatio for crisp strokes, and the
 * canvas paints on a solid white background so the export stays
 * legible in print and PDF. Exports are downscaled to a fixed
 * maximum width to keep the base64 small enough for a TEXT column.
 *
 * Manual use (in-person modal):
 *   var pad = TSSGSignaturePad.init(container, { onChange: fn });
 *   pad.isEmpty(); pad.toDataURL(); pad.clear();
 *
 * Autosave use (settings): a container marked
 * [data-signature-pad-autoinit] holding a .tssg-signature-input
 * hidden field is wired on load. Drawing keeps the input in sync;
 * Confirm or Clear writes the value and fires a native change so
 * save-core persists it.
 *
 * Lock: a pad carrying an Edit control (.tssg-sig-pad-edit) starts
 * locked, so a scroll drag passes through to the page instead of
 * marking the canvas. Tapping Edit unlocks it; Confirm commits the
 * drawing and re-locks. Clear is independent: it wipes and persists at
 * once. Saving happens only on Confirm or Clear, never on a timer.
 *
 * init is idempotent: calling it again on the same container reuses
 * the instance and just resizes and rebinds the callback, which
 * matters because the in-person panel opens repeatedly. The committed
 * signature is held as a data URI and repainted on resize, so hiding
 * and showing the pad (tab switch, modal toggle) never wipes it.
 */
(function (window, document) {
    'use strict';

    var EXPORT_MAX_WIDTH = 600;  // px cap on the exported PNG width
    var STROKE_WIDTH     = 2.5;
    var STROKE_COLOR     = '#1A2740';

    function deviceRatio() {
        return window.devicePixelRatio || 1;
    }

    function createInstance(container) {
        var canvas  = container.querySelector('.tssg-sig-pad-canvas');
        var surface = container.querySelector('.tssg-sig-pad-surface');
        var ctx     = canvas.getContext('2d');

        var editBtn    = container.querySelector('.tssg-sig-pad-edit');
        var clearBtn   = container.querySelector('.tssg-sig-pad-clear');
        var confirmBtn = container.querySelector('.tssg-sig-pad-confirm');
        var placeholder = surface.querySelector('.tssg-sig-pad-placeholder');

        // A pad with an Edit control is lockable: it begins locked so a
        // scroll drag does not mark it, unlocks on Edit, and re-locks on
        // Confirm. Pads without the control (in-person) stay drawable.
        var lockable = !!editBtn;
        var locked   = container.classList.contains('is-locked');

        var drawing        = false;
        var currentDataUri = '';   // current signature, source for repaints
        var changeCb       = null; // fired on draw; does not persist
        var commitCb       = null; // fired on Confirm and Clear; persists
        var lastX = 0;
        var lastY = 0;

        function fillWhite() {
            ctx.save();
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.restore();
        }

        function applyStroke() {
            ctx.lineWidth   = STROKE_WIDTH;
            ctx.lineCap     = 'round';
            ctx.lineJoin    = 'round';
            ctx.strokeStyle = STROKE_COLOR;
        }

        function setLocked(next) {
            if (!lockable) {
                return;
            }
            locked = next;
            container.classList.toggle('is-locked', locked);
            // Edit unlocks (shown while locked); Confirm commits and
            // re-locks (shown while unlocked). Clear is independent of
            // both and always visible.
            if (editBtn) {
                editBtn.hidden = !locked;
            }
            if (confirmBtn) {
                confirmBtn.hidden = locked;
            }
        }

        // Export the live canvas as a white-backed PNG, downscaled so
        // the base64 stays small.
        function exportLive() {
            if (canvas.width < 1) {
                return '';
            }
            var scale = canvas.width > EXPORT_MAX_WIDTH
                ? EXPORT_MAX_WIDTH / canvas.width
                : 1;
            var outW = Math.max(1, Math.round(canvas.width * scale));
            var outH = Math.max(1, Math.round(canvas.height * scale));

            var out  = document.createElement('canvas');
            out.width  = outW;
            out.height = outH;

            var octx = out.getContext('2d');
            octx.fillStyle = '#FFFFFF';
            octx.fillRect(0, 0, outW, outH);
            octx.drawImage(canvas, 0, 0, outW, outH);
            return out.toDataURL('image/png');
        }

        // Size the backing store to the surface box and repaint the
        // committed signature. Bails while hidden so a zero-size box
        // never wipes the stored drawing.
        function resize() {
            var rect = surface.getBoundingClientRect();
            var cssW = Math.round(rect.width);
            var cssH = Math.round(rect.height);
            if (cssW < 1 || cssH < 1) {
                return;
            }

            var ratio = deviceRatio();
            canvas.width  = cssW * ratio;
            canvas.height = cssH * ratio;
            canvas.style.width  = cssW + 'px';
            canvas.style.height = cssH + 'px';
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);

            fillWhite();
            applyStroke();

            if (currentDataUri) {
                var img = new Image();
                img.onload = function () {
                    ctx.drawImage(img, 0, 0, cssW, cssH);
                };
                img.src = currentDataUri;
            }
        }

        function point(e) {
            var rect = canvas.getBoundingClientRect();
            return {
                x: e.clientX - rect.left,
                y: e.clientY - rect.top,
            };
        }

        function start(e) {
            drawing = true;
            if (placeholder) { placeholder.classList.add('is-hidden'); }
            var p = point(e);
            lastX = p.x;
            lastY = p.y;

            // A dot so a single tap registers as a mark.
            ctx.beginPath();
            ctx.arc(p.x, p.y, STROKE_WIDTH / 2, 0, Math.PI * 2);
            ctx.fillStyle = STROKE_COLOR;
            ctx.fill();

            if (canvas.setPointerCapture && e.pointerId !== undefined) {
                try { canvas.setPointerCapture(e.pointerId); } catch (err) {}
            }
            e.preventDefault();
        }

        function move(e) {
            if (!drawing) {
                return;
            }
            var p = point(e);
            ctx.beginPath();
            ctx.moveTo(lastX, lastY);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
            lastX = p.x;
            lastY = p.y;
            e.preventDefault();
        }

        function end() {
            if (!drawing) {
                return;
            }
            drawing = false;
            currentDataUri = exportLive();
            if (typeof changeCb === 'function') {
                changeCb(currentDataUri);
            }
        }

        var api = {
            container: container,

            isEmpty: function () {
                return currentDataUri === '';
            },

            toDataURL: function () {
                return currentDataUri;
            },

            clear: function () {
                fillWhite();
                applyStroke();
                currentDataUri = '';
                if (placeholder) { placeholder.classList.remove('is-hidden'); }
                // Clearing persists immediately so removing a saved
                // signature sticks without a Confirm.
                if (typeof commitCb === 'function') {
                    commitCb('');
                }
            },

            onChange: function (cb) {
                changeCb = cb;
            },

            onCommit: function (cb) {
                commitCb = cb;
            },

            resize: resize,

            // Paint an existing data URI as the committed signature.
            prime: function (dataUri) {
                currentDataUri = dataUri || '';
                if (placeholder) {
                    placeholder.classList.toggle('is-hidden', currentDataUri !== '');
                }
                resize();
            },
        };

        canvas.addEventListener('pointerdown', start);
        canvas.addEventListener('pointermove', move);
        canvas.addEventListener('pointerup', end);
        canvas.addEventListener('pointercancel', end);

        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                api.clear();
            });
        }

        if (editBtn) {
            editBtn.addEventListener('click', function () {
                setLocked(false);
            });
        }

        if (confirmBtn) {
            confirmBtn.addEventListener('click', function () {
                if (typeof commitCb === 'function') {
                    commitCb(currentDataUri);
                }
                setLocked(true);
            });
        }

        // Resize when the box changes, including the hidden -> visible
        // transition of a tab or modal panel.
        if (window.ResizeObserver) {
            new ResizeObserver(function () { resize(); }).observe(surface);
        } else {
            window.addEventListener('resize', resize);
        }

        return api;
    }

    function applyHeight(container) {
        var surface = container.querySelector('.tssg-sig-pad-surface');
        var h = parseInt(container.getAttribute('data-height') || '', 10);
        if (surface && h > 0) {
            surface.style.height = h + 'px';
        }
    }

    function init(container, opts) {
        opts = opts || {};

        if (!container || !container.querySelector('.tssg-sig-pad-canvas')) {
            return null;
        }

        applyHeight(container);

        var instance = container.__tssgSigPad;
        if (!instance) {
            instance = createInstance(container);
            container.__tssgSigPad = instance;
        }

        if (typeof opts.onChange === 'function') {
            instance.onChange(opts.onChange);
        }

        if (opts.value) {
            instance.prime(opts.value);
        } else {
            instance.resize();
        }

        return instance;
    }

    // Autosave wiring: drawing keeps the hidden input in sync but does
    // not save; Confirm and Clear commit, firing change so save-core
    // picks it up. The lock is a deliberate Confirm, not a timer.
    function autoInit(container) {
        var input = container.querySelector('.tssg-signature-input');

        var instance = init(container, {
            value: input ? input.value : '',
            onChange: function (dataUri) {
                if (input) {
                    input.value = dataUri;
                }
            },
        });

        if (instance && input) {
            instance.onCommit(function (dataUri) {
                input.value = dataUri;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }

        return instance;
    }

    function autoInitAll() {
        var nodes = document.querySelectorAll('[data-signature-pad-autoinit]');
        Array.prototype.forEach.call(nodes, function (node) {
            autoInit(node);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', autoInitAll);
    } else {
        autoInitAll();
    }

    window.TSSGSignaturePad = {
        init:     init,
        autoInit: autoInit,
    };

}(window, document));

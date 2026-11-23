// assets/js/admin/report-print.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The printed report sheet (admin.layouts.print): opens the browser's
 * print dialog once the bundled fonts are ready, as doc-preview.js
 * does for a document, so the sheet is never measured in a fallback
 * face. The dialog saves the PDF. The sheet loads nothing else, so
 * this file asks for no library.
 */

(function () {
    'use strict';

    window.addEventListener('load', function () {
        var ready = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();

        ready.then(function () {
            window.setTimeout(function () {
                window.focus();
                window.print();
            }, 300);
        });
    });
})();

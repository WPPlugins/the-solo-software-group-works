// assets/js/public/print-btn.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Click delegation for any element with the .tssg-print-btn
 * class -- triggers the browser print dialog.
 */
document.addEventListener('click', function (e) {
    if (e.target.closest('.tssg-print-btn')) {
        window.print();
    }
});

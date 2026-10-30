<?php
// src/Components/ConfirmModal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Confirm Modal Component
 *
 * A global, reusable confirmation modal driven by a JS API.
 * Rendered once in the edit layout and available on all edit pages.
 * On list pages it is also rendered (via the list layout) to support
 * row/bulk delete confirmations, replacing all native confirm() calls.
 *
 * JS API (window.TSSGModal):
 *   TSSGModal.confirm({
 *     title:        'Delete Client',
 *     message:      'This will move the client to Trash.',
 *     messageClass: 'tssg-modal-notes',       // optional body variant
 *     confirmLabel: 'Move to Trash',
 *     confirmClass: 'tssg-modal-btn-danger',  // or 'tssg-modal-btn-primary'
 *     onConfirm:    () => { ... },
 *     onCancel:     () => { ... },            // optional
 *   });
 *
 *   TSSGModal.alert({
 *     title:   'Notice',
 *     message: 'Your changes have been saved.',
 *     onClose: () => { ... },                 // optional
 *   });
 *
 * The modal has no required props - it is always rendered empty
 * and populated by JS at call time.
 */
class ConfirmModal extends Component
{
    public function render()
    {
        return 'admin.components.confirm-modal';
    }
}

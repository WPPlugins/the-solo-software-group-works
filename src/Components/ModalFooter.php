<?php
// src/Components/ModalFooter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * The presses of an overlay, a modal or a sheet (COMPONENTS.md, The
 * modal footer): one row at its foot, each press an
 * x-tssg.modal-button, so every overlay's buttons are the same height
 * and each the width of the widest label, never under 132px. It is
 * the one way an overlay draws its presses (MAIL.md, decision 163):
 * the owner's review of 17 December 2026 found the Mail page's sheets
 * drawing theirs as a page's row, a size no modal had.
 *
 * In a modal card it is the fog band under a rule. In a sheet it is
 * the sheet's foot, held at the bottom of the panel while the body
 * scrolls, across the panel's width (sheet.css). The line slot is
 * the one line that stands under the presses: what a press does, the
 * answer it gets, or the quieter ways out of a sheet (Discard). A
 * control of the body is the page's own and is no part of a footer.
 *
 * Usage:
 *   <x-tssg.modal-footer>
 *       <x-tssg.modal-button id="tssg-payment-cancel">Cancel</x-tssg.modal-button>
 *       <x-tssg.modal-button tone="primary" id="tssg-payment-submit">Record payment</x-tssg.modal-button>
 *   </x-tssg.modal-footer>
 *
 *   <x-tssg.modal-footer data-mail-foot>
 *       <x-tssg.modal-button tone="primary" data-mail-send>Send</x-tssg.modal-button>
 *       <x-slot:line>It waits in Drafts until then.</x-slot:line>
 *   </x-tssg.modal-footer>
 *
 * wide is the one main press of a sheet that is a step (the box's
 * Next, the picker's Add to To or Next, the filters' Show 38
 * clients): the press runs
 * across the footer and stands taller, as the wide row does on a page
 * (COMPONENTS.md, The wide row; MAIL.md, decision 184). Its words say
 * what it will do with what was chosen, so they change as the choice
 * does. The email modal's Send and Schedule are the one pair drawn
 * wide, half the footer each (MAIL.md, decision 204).
 *
 *   <x-tssg.modal-footer :wide="true">
 *       <x-tssg.modal-button tone="primary" data-send-next>Add 38 clients to To</x-tssg.modal-button>
 *   </x-tssg.modal-footer>
 */
class ModalFooter extends Component
{
    public bool $wide;

    public function __construct(bool $wide = false)
    {
        $this->wide = $wide;
    }

    public function render(): string
    {
        return 'admin.components.modal-footer';
    }
}

<?php
// src/Components/ModalButton.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * One press of an overlay's footer (x-tssg.modal-footer): the modal's
 * button in one of four tones. Ghost is the quiet one, Cancel and Not
 * now; primary the way on; danger a press that removes or ends
 * something; warning one that changes something that can be changed
 * back. A press that leads somewhere is a link (href). Whatever else
 * the caller passes, an id, a data hook, hidden or disabled, is drawn
 * on the element as given, so a script finds it where it did.
 *
 * Usage:
 *   <x-tssg.modal-button>Cancel</x-tssg.modal-button>
 *   <x-tssg.modal-button tone="primary" type="submit">Add to job</x-tssg.modal-button>
 *   <x-tssg.modal-button tone="danger" id="tssg-refund-submit">Issue Refund</x-tssg.modal-button>
 *   <x-tssg.modal-button :href="$newUrl" id="tssg-vendor-quick-add-more">More options</x-tssg.modal-button>
 */
class ModalButton extends Component
{
    public const TONES = ['ghost', 'primary', 'danger', 'warning'];

    public string $tone;
    public string $type;
    public string $href;

    public function __construct(string $tone = 'ghost', string $type = 'button', string $href = '')
    {
        $this->tone = in_array($tone, self::TONES, true) ? $tone : 'ghost';
        $this->type = $type === 'submit' ? 'submit' : 'button';
        $this->href = $href;
    }

    /** @return list<string> */
    public function classes(): array
    {
        return ['tssg-modal-btn', 'tssg-modal-btn-' . $this->tone];
    }

    public function render(): string
    {
        return 'admin.components.modal-button';
    }
}

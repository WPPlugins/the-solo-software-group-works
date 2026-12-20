<?php
// src/Components/RecordConversation.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\Correspondence;
use TSSG\Works\Crm\Model\AbstractClient;

/**
 * Where the Conversation panel stands on the CRM's pages (MAIL.md,
 * Part 11, and decisions 211 and 212): on a client's page, the
 * client's conversations, automatic emails and texts, and on a
 * proposal, an invoice and a job, what was filed there. The panel is
 * core's, x-tssg.correspondence, and it asks itself who may see each
 * row (decision 211). Its Send Email stands at its head on a
 * proposal, an invoice and a job; a client's own Actions carry Send
 * Email and Send Text (decision 209), so its panel has none. Both
 * editions draw it.
 *
 * A Blade component is resolved when its tag is compiled, so a page
 * that named core's tag would fail to compile in a tree without the
 * class. The tag lives in the partial this component renders, which
 * is compiled only when the component is drawn, and it is drawn only
 * where the class is there.
 *
 * Usage:
 *   <x-tssg.record-conversation :record="$model" />
 */
class RecordConversation extends Component
{
    public function __construct(public object $record)
    {
    }

    public function shouldRender(): bool
    {
        return (int) ($this->record->id ?? 0) > 0 && class_exists(Correspondence::class);
    }

    /** Whether the panel draws its own Send Email: not on a client, whose Actions carry it. */
    public function send(): bool
    {
        return !$this->record instanceof AbstractClient;
    }

    public function render(): string
    {
        return 'admin.partials.record-conversation';
    }
}

<?php
// src/Service/PreparedSend.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

/**
 * One prepared send, ready to become a queue row.
 *
 * Two shapes. Without a slug the send is literal: subject and
 * body are already rendered and go out as-is, which is what a
 * campaign needs because every recipient's copy differs once
 * their merge values are baked in. With a slug the send is a
 * notifier row: subject and body stay empty and the worker
 * renders the template fresh at dispatch, so an edit to the
 * wording between queueing and sending takes effect.
 *
 * A recipient reachable on two channels for a both-channel
 * literal send yields two PreparedSend objects. A notifier row
 * carries its channels in force_channels instead and stays one
 * object, because the queue's dedup index does not include the
 * channel and two rows would collide.
 *
 * subjectModel / subjectId override the batch subject for this
 * row alone. Campaigns leave them null: every row of the batch
 * belongs to the one campaign. Feedback requests set them,
 * because each recipient gets their own record and that record
 * is what the message is about.
 *
 * context() carries the non-content fields the worker reads
 * back at send time, plus whatever extraContext the caller
 * needs on the far side (merge-tag ids, gate lookups).
 */
final class PreparedSend
{
    public function __construct(
        public string  $channel,
        public string  $recipientModel,
        public int     $recipientId,
        public string  $subject,
        public string  $body,
        public array   $files = [],
        public bool    $includeFooter = true,
        public ?string $sourceType = null,
        public ?int    $sourceId = null,
        public ?int    $senderUserId = null,
        public ?string $gateClass = null,
        public ?string $gateMethod = null,
        public ?string $slug = null,
        public ?string $subjectModel = null,
        public ?int    $subjectId = null,
        public array   $extraContext = [],
        public array   $forceChannels = [],
    ) {
    }

    /**
     * A notifier row renders from its template at dispatch. A
     * literal row carries its content already rendered.
     */
    public function isNotifier(): bool
    {
        return $this->slug !== null && $this->slug !== '';
    }

    /**
     * Non-content fields stored as the row's context_json.
     * The worker reads these back to drive sendRendered.
     */
    public function context(): array
    {
        $context = [
            'channel'        => $this->channel,
            'files'          => $this->files,
            'include_footer' => $this->includeFooter,
            'source_type'    => $this->sourceType,
            'source_id'      => $this->sourceId,
            'sender_user_id' => $this->senderUserId,
        ];

        if ($this->forceChannels) {
            $context['force_channels'] = array_values($this->forceChannels);
        }

        return array_merge($context, $this->extraContext);
    }
}

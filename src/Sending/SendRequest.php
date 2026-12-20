<?php
// src/Sending/SendRequest.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending;

defined('ABSPATH') || exit;

/**
 * One send as the person confirmed it, handed to the kind's send().
 * The people come from the confirm's token, never from the request
 * that pressed Send: each id with the channels the confirm left it,
 * so a list picked by a filter goes to exactly the names and counts
 * that were shown (decision 109). Whoever opts out before a scheduled
 * send leaves is still held back by the queue's gate at drain.
 */
final class SendRequest
{
    public function __construct(
        public readonly string      $kind,
        public readonly ?object     $subject,
        public readonly array       $options,
        public readonly SendContent $content,
        /** @var array<int, list<'email'|'text'>> each person and what they get, as confirmed */
        public readonly array       $people,
        public readonly ?string     $when,
        public readonly int         $userId
    ) {
    }

    /** @return list<int> every person the send goes to */
    public function ids(): array
    {
        return array_map('intval', array_keys($this->people));
    }

    /**
     * The people who get this channel.
     *
     * @param 'email'|'text' $channel
     * @return list<int>
     */
    public function withChannel(string $channel): array
    {
        $ids = [];

        foreach ($this->people as $id => $channels) {
            if (in_array($channel, (array) $channels, true)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}

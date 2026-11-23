<?php
// src/Tax/BulkResult.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

/**
 * What the Sales tax tab's bulk Mark filed answers (modules/taxes.md
 * 4): how many periods with nothing due were filed, how many were
 * left, and the first reason one was.
 */
final class BulkResult
{
    public function __construct(
        public int $filed = 0,
        public int $refused = 0,
        public string $firstRefusal = '',
    ) {
    }

    public function sentence(): string
    {
        $text = $this->filed . ($this->filed === 1 ? ' period filed' : ' periods filed');
        if ($this->refused > 0) {
            $text .= ', ' . $this->refused . ' left. ' . $this->firstRefusal;
        } else {
            $text .= '.';
        }

        return $text;
    }
}

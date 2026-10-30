<?php
// src/Handlers/AjaxException.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use RuntimeException;

/**
 * Thrown to abort Ajax dispatch with a structured JSON error.
 * Carries a status code and optional data merged into the body.
 */
class AjaxException extends RuntimeException
{
    public function __construct(
        string $message,
        private int $statusCode = 400,
        private array $data = []
    ) {
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function data(): array
    {
        return $this->data;
    }
}

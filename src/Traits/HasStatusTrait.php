<?php
// src/Traits/HasStatusTrait.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Traits;

defined('ABSPATH') || exit;

trait HasStatusTrait
{
    public static function active(): array
    {
        return self::repo()?->byStatus('active') ?? [];
    }

    public static function findByStatus(string $status): array
    {
        return self::repo()?->byStatus($status) ?? [];
    }
}
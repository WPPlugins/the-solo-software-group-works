<?php
// src/Setup/FinishResult.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Setup;

defined('ABSPATH') || exit;

/**
 * What SetupService::finish() answers (modules/setup.md 5, Finish):
 * whether this call was the one that finished setup, the opening
 * entry it posted when balances were kept, and the first read's
 * figures as backfill() gives them, for the last panel's progress
 * line. A call on a site that is already live answers the same shape
 * with $finishedNow false and no entry, having written nothing.
 */
final class FinishResult
{
    /**
     * @param array{posted: int, total: int, done: bool} $backfill
     */
    public function __construct(
        public readonly bool $finishedNow,
        public readonly ?string $openingReference,
        public readonly array $backfill,
    ) {
    }
}

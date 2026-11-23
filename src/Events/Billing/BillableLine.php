<?php
// src/Events/Billing/BillableLine.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * An unbilled cost as the invoice editor may take it: the id to
 * mark billed, typed by the record it names ('expense:31',
 * 'bill_line:12', 'mileage_trip:7'), the description and the
 * price the user approves, the date it was incurred, and the job
 * it belongs to. Cost, vendor, markup and receipt stay in Books
 * (ARCHITECTURE.md, Billables).
 */
final class BillableLine
{
    public const VERSION = 1;

    public function __construct(
        public readonly string $id,
        public readonly string $description,
        public readonly string $amount,
        public readonly string $date,
        public readonly ?int $jobId,
    ) {
    }

    public function toArray(): array
    {
        return ['version' => self::VERSION] + get_object_vars($this);
    }
}

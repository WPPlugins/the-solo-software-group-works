<?php
// src/Contracts/RowScoped.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * A record that answers for its own rows: whether one user may act
 * on it, by ability, past the tier check the caller has already
 * made. Access::canActOn() asks a RowScoped record and treats every
 * other record as unscoped. The abilities are Access's: view, edit,
 * log and manage. A model implements this where a lower tier reaches
 * its rows only in part (the CRM's service visits, logs, services
 * and their jobsite addresses), the same arrangement as
 * HasCalendarEntries, where the model declares what the engine
 * reads.
 */
interface RowScoped
{
    public function canActOn(string $ability, int $userId): bool;
}

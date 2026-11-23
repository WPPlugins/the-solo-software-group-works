<?php
// src/Ledger/LedgerException.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

/**
 * A refusal of the ledger: an unbalanced draft, a date on or before
 * the lock date, an update of an immutable row, a system account
 * asked to archive. The message is a literal sentence a handler can
 * show as it is, and the detail goes to Log::debug(), because every
 * Books file ships in the free zip and Plugin Check reads an
 * exception argument that carries a variable as an error
 * (review-gate rule 10).
 */
final class LedgerException extends \RuntimeException
{
}

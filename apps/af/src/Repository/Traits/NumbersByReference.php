<?php
// src/Repository/Traits/NumbersByReference.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository\Traits;

defined('ABSPATH') || exit;

/**
 * The next sequence number behind a prefix, read from `reference`:
 * every Books reference column carries ERD.md's name, where the base
 * method, written for the CRM's reference_number, reads that one. The
 * journal's JE-, the documents' EXP-, BILL-, BP-, VC- and TRIP-
 * (modules/expenses.md 3) all count through this, each over its own
 * table.
 */
trait NumbersByReference
{
    public function nextReferenceNumber(string $prefix): int
    {
        $max = $this->db->get_var(
            $this->db->prepare(
                "SELECT MAX(CAST(SUBSTRING(reference, %d) AS UNSIGNED))
                 FROM %i
                 WHERE reference LIKE %s",
                strlen($prefix) + 2,
                $this->table,
                $prefix . '-%'
            )
        );

        return ((int) $max) + 1;
    }
}

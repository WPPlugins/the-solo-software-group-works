<?php
// src/Tax/AssignResult.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

/**
 * What Assign answers (modules/taxes.md 4): "3 invoices assigned", or
 * what is left and why. left holds each invoice Assign did not move
 * with its reason; more is set when the wall-clock budget ended the
 * run with invoices still to try, and the person presses again.
 */
final class AssignResult
{
    /**
     * @param list<array{reference: string, reason: string}> $left
     */
    public function __construct(
        public int $assigned = 0,
        public array $left = [],
        public bool $more = false,
    ) {
    }

    public function sentence(): string
    {
        $text = $this->assigned . ($this->assigned === 1 ? ' invoice assigned' : ' invoices assigned');

        if ($this->left !== []) {
            $first = $this->left[0];
            $text .= ', ' . count($this->left) . ' left. ' . $first['reference'] . ': ' . rtrim($first['reason'], '.') . '.';
        } elseif ($this->more) {
            $text .= '. Choose Assign again for the rest.';
        } else {
            $text .= '.';
        }

        return $text;
    }
}

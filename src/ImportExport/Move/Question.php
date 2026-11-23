<?php
// src/ImportExport/Move/Question.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;

/**
 * What a card puts to the person about one row (MOVE.md, The loop):
 * Works holds a record that may be this row or may not, a client of
 * the same name with another email and phone, and only the person
 * knows. The row waits for the answer, The same person or Add as
 * new, and is neither linked nor added until it has one.
 */
final class Question
{
    public const SAME = 'same';
    public const ANEW = 'new';

    /**
     * @param string               $text    the question's sentence, as the person reads it
     * @param AbstractModel        $record  the record Works holds that may be the row
     * @param array<string, string> $details what Works holds beside what the file says, label => text
     */
    public function __construct(
        public readonly string $text,
        public readonly AbstractModel $record,
        public readonly array $details = [],
    ) {
    }
}

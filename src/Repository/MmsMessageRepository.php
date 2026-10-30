<?php
// src/Repository/MmsMessageRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MmsMessage;

/**
 * MMS message repository: scoped to type='mms'.
 * Inherits all queries from AbstractMessageRepository.
 */
final class MmsMessageRepository extends AbstractMessageRepository
{
    protected ?string $modelClass = MmsMessage::class;
}

<?php
// src/Repository/EmailMessageRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\EmailMessage;

/**
 * Email message repository: scoped to type='email'.
 * Inherits all queries from AbstractMessageRepository.
 */
final class EmailMessageRepository extends AbstractMessageRepository
{
    protected ?string $modelClass = EmailMessage::class;
}

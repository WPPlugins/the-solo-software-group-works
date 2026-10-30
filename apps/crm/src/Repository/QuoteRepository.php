<?php
// src/Repository/QuoteRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Quote;

/**
 * Quote repository: scoped to type='quote'.
 * Inherits all queries from AbstractProposalRepository.
 */
final class QuoteRepository extends AbstractProposalRepository
{
    protected ?string $modelClass = Quote::class;
}

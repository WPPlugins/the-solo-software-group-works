<?php
// src/Repository/EstimateRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Estimate;

/**
 * Estimate repository: scoped to type='estimate'.
 * Inherits all queries from AbstractProposalRepository.
 */
final class EstimateRepository extends AbstractProposalRepository
{
    protected ?string $modelClass = Estimate::class;
}

<?php
// src/Repository/CustomProposalRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\CustomProposal;

/**
 * Custom proposal repository: scoped to type='custom'.
 * Inherits all queries from AbstractProposalRepository.
 */
final class CustomProposalRepository extends AbstractProposalRepository
{
    protected ?string $modelClass = CustomProposal::class;
}

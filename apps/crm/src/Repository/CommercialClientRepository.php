<?php
// src/Repository/CommercialClientRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\CommercialClient;

/**
 * Commercial client repository: scoped to type='commercial'.
 * Inherits all queries from AbstractClientRepository.
 */
final class CommercialClientRepository extends AbstractClientRepository
{
    protected ?string $modelClass = CommercialClient::class;
}

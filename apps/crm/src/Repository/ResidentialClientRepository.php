<?php
// src/Repository/ResidentialClientRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\ResidentialClient;

/**
 * Residential client repository: scoped to type='residential'.
 * Inherits all queries from AbstractClientRepository.
 */
final class ResidentialClientRepository extends AbstractClientRepository
{
    protected ?string $modelClass = ResidentialClient::class;
}

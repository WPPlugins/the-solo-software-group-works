<?php
// src/Repository/ServicePlanRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\ServicePlan;

/** Service plan repository, scoped to type='service_plan'. */
final class ServicePlanRepository extends AbstractProposalRepository
{
    protected ?string $modelClass = ServicePlan::class;
}

<?php
// src/Handlers/PresetTaskHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\PresetTask;
use TSSG\Works\Handlers\AbstractLineItemHandler;

/**
 * Preset task operations. Templates the JobTask rows
 * copied to project-type jobs on apply.
 */
final class PresetTaskHandler extends AbstractLineItemHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_preset_task';
    }

    protected static function actions(): array
    {
        return ['tssg_preset_task' => 'route'];
    }

    protected static function childModelClass(): string
    {
        return PresetTask::class;
    }

    protected static function parentIdName(): string
    {
        return 'preset_id';
    }

    protected static function childIdName(): string
    {
        return 'task_id';
    }

    protected static function maxChildren(): int
    {
        return 500;
    }

    protected static function childLabel(): string
    {
        return 'task';
    }

    protected static function showFinancials(): bool
    {
        return false;
    }

    protected static function rowPlaceholder(): string
    {
        return 'What needs to be done?';
    }
}

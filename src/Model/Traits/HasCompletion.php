<?php
// src/Model/Traits/HasCompletion.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model\Traits;

defined('ABSPATH') || exit;

/**
 * Completion toggle for models with is_completed and
 * completed_at columns.
 *
 * Used by: ServiceLog, JobTask.
 *
 * Models needing additional fields on completion (e.g.
 * JobTask's completed_by) should set them alongside the
 * trait calls in their own toggle/mark methods.
 */
trait HasCompletion
{
    public function markComplete(): void
    {
        $this->is_completed = 1;
        $this->completed_at = current_time('mysql');
    }

    public function reopen(): void
    {
        $this->is_completed = 0;
        $this->completed_at = null;
    }

    public function isCompleted(): bool
    {
        return (bool) $this->is_completed;
    }
}

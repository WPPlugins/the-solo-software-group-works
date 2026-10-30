<?php
// src/Service/TaskService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\File;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\RecipientResolver;

/**
 * Task lifecycle orchestration.
 *
 * Owns the notification dispatch and the 'task_sent' activity
 * log entry for the task-completed event. The 'task_completed'
 * activity entry stays in the handler so both the complete
 * (without notify) path and the complete-and-notify path share
 * a single write site for the lifecycle transition.
 *
 * Conv 2 adds a stillIncomplete gate method here for the
 * task-due reminder slug.
 */
final class TaskService
{
    public static function sendCompleted(
        JobTask $task,
        Project|Service $job,
        string $userName
    ): bool {
        $client = $job->client_id
            ? AbstractClient::resolveById($job->client_id)
            : null;

        if (!$client) {
            return false;
        }

        $clientName = $client->title ?? 'client';
        $jobType    = $job instanceof Service ? 'service' : 'project';

        NotificationService::dispatch(
            slug:      'task-completed',
            recipient: RecipientResolver::forContact($client, $job->contact_id),
            objects:   [$jobType => $job, 'client' => $client, 'task' => $task],
            extraCtx:  ['completed_by' => $userName]
        );

        $task->notified_at = current_time('mysql');
        $task->save();

        JobActivityLog::recordAdmin(
            $job,
            JobActivityLog::ACTION_TASK_SENT,
            self::buildSentDescription(
                $task,
                $clientName,
                $userName
            )
        );

        return true;
    }

    /**
     * Gate for task-due. Returns true when the task is still
     * incomplete and its lead is still a CRM User. Reconciler drops
     * the queue row when the task flips to is_completed, so this is
     * a defensive backstop; the lead check refuses a row queued
     * before the lead was moved to Servicer or out of the CRM, whose
     * CRM link they could no longer open (as
     * ServiceReminderGates::serviceLive() does).
     */
    public static function stillIncomplete(object $recipient, array $context): bool
    {
        if ($recipient instanceof \WP_User && !Access::isCrmUser((int) $recipient->ID)) {
            return false;
        }

        $id = (int) ($context['task_id'] ?? 0);
        if ($id === 0) {
            return false;
        }

        $task = JobTask::find($id);
        if (!$task) {
            return false;
        }

        return !$task->is_completed;
    }

    private static function buildSentDescription(
        JobTask $task,
        string $clientName,
        string $userName
    ): string {
        $parts = [];
        if (!empty($task->completed_notes)) {
            $parts[] = 'notes';
        }

        $photoCount = count(File::forModel(JobTask::class, $task->id));
        if ($photoCount > 0) {
            $parts[] = $photoCount . ' '
                . ($photoCount === 1 ? 'attachment' : 'attachments');
        }

        $summary = !empty($parts)
            ? ' (' . implode(', ', $parts) . ')'
            : '';
        $sentAt = current_time('M j, Y g:i A');

        return $userName . ' sent task completion for "'
             . ($task->title ?: 'Untitled')
             . '"' . $summary
             . ' to ' . $clientName
             . ' on ' . $sentAt;
    }
}

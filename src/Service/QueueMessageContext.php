<?php
// src/Service/QueueMessageContext.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\CustomProposal;
use TSSG\Works\Crm\Model\Estimate;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Model\File;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Quote;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Crm\Model\Survey;
use TSSG\Works\Crm\Model\SurveyResponse;
use TSSG\Works\Crm\Model\Testimonial;
use TSSG\Works\Utils\Log;

/**
 * Resolves the records a queued message renders against: its
 * subject, its recipient, the merge objects keyed for MergeTags,
 * and the files it carries. ProcessMessageQueue uses this to
 * dispatch; the queue detail view uses it to preview, so a preview
 * renders from the same data the send would.
 */
final class QueueMessageContext
{
    /**
     * Resolve the recipient. Falls back to the subject's
     * default recipient when the row carries no explicit one.
     */
    public static function resolveRecipient(MessageQueue $row): ?object
    {
        $class = (string) ($row->recipient_model ?? '');
        $id    = (int) ($row->recipient_id ?? 0);

        if ($class === '' || $id === 0) {
            $subject = self::resolveSubject($row);
            return $subject instanceof HasScheduledMessages ? $subject->defaultRecipient() : null;
        }

        if ($class === 'WP_User' || ltrim($class, '\\') === 'WP_User') {
            $user = get_user_by('id', $id);
            return $user ?: null;
        }

        if (!class_exists($class)) {
            return null;
        }

        try {
            if (method_exists($class, 'resolveById')) {
                $r = $class::resolveById($id);
                if ($r) {
                    return $r;
                }
            }
            return $class::find($id);
        } catch (\Throwable $e) {
            Log::debug('[QueueMessageContext] Recipient resolve: ' . $e->getMessage());
            return null;
        }
    }

    public static function resolveSubject(MessageQueue $row): ?object
    {
        $class = (string) ($row->subject_model ?? '');
        $id    = (int) ($row->subject_id ?? 0);

        if ($class === '' || $id === 0 || !class_exists($class)) {
            return null;
        }

        try {
            if (method_exists($class, 'resolveById')) {
                $r = $class::resolveById($id);
                if ($r) {
                    return $r;
                }
            }
            return $class::find($id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The files a literal row carries, read back from the ids it
     * keeps, since the senders take a File: a text given a time keeps
     * its pictures as ids (NotifierSend), and handed on as ids they
     * failed the text on every try, so no text with a picture went at
     * its time (SECURITY.md, SEC-146). A file deleted since is left out.
     *
     * @return list<File>
     */
    public static function files(MessageQueue $row): array
    {
        $files = [];

        foreach ((array) ($row->context()['files'] ?? []) as $id) {
            $file = is_int($id) ? File::find($id) : null;

            if ($file instanceof File && !$file->isDeleted()) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * Build the keyed merge objects: context records, the
     * subject under its merge key, and the recipient as the
     * client when applicable.
     */
    public static function buildObjects(MessageQueue $row, ?object $recipient): array
    {
        $objects = self::hydrateFromContext($row->context());

        $subject = self::resolveSubject($row);
        if ($subject) {
            $name = self::subjectMergeKey((string) $row->subject_model)
                ?? self::appSubjectKey((string) $row->subject_model);
            if (!isset($objects[$name])) {
                $objects[$name] = $subject;
            }
        }

        if ($recipient && !isset($objects['client']) && $recipient instanceof AbstractClient) {
            $objects['client'] = $recipient;
        }

        return $objects;
    }

    private static function hydrateFromContext(array $context): array
    {
        $objects = [];
        // survey_id resolves the parent questionnaire, which is
        // never the row's subject but is what {survey_title} and
        // {survey_promo_invitation} render from.
        $map = [
            'client_id'  => AbstractClient::class,
            'invoice_id' => Invoice::class,
            'project_id' => Project::class,
            'service_id' => Service::class,
            'task_id'    => JobTask::class,
            'survey_id'  => Survey::class,
        ];

        foreach ($map as $key => $class) {
            if (!isset($context[$key])) {
                continue;
            }
            $name = str_replace('_id', '', $key);
            try {
                $model = method_exists($class, 'resolveById')
                    ? $class::resolveById((int) $context[$key])
                    : $class::find((int) $context[$key]);
                if ($model) {
                    $objects[$name] = $model;
                }
            } catch (\Throwable $e) {
                // Merge tags for this key stay unresolved.
            }
        }

        // A task carries its parent as job_id, which can be either
        // subtype. Without this the task reminders render a literal
        // {project_name}, since nothing else in the map resolves it.
        if (isset($context['job_id'])) {
            $jobId = (int) $context['job_id'];
            $job   = Project::find($jobId) ?? Service::find($jobId);
            if ($job) {
                $objects[$job instanceof Service ? 'service' : 'project'] = $job;
            }
        }

        if (isset($context['proposal_id'])) {
            $pid = (int) $context['proposal_id'];
            $proposal = AbstractProposal::resolveById($pid);
            if ($proposal) {
                $objects['proposal'] = $proposal;
            }
        }

        return $objects;
    }

    /**
     * An app's own subject (a Books bill) merges under its snake-cased
     * short class name, 'bill', the key the app's mergeTagContext()
     * reads it back by; the CRM's subjects keep their named keys.
     */
    private static function appSubjectKey(string $class): string
    {
        $short = (string) substr((string) strrchr('\\' . ltrim($class, '\\'), '\\'), 1);

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));
    }

    private static function subjectMergeKey(string $class): ?string
    {
        return match (ltrim($class, '\\')) {
            Project::class       => 'project',
            Service::class       => 'service',
            JobTask::class       => 'task',
            ServiceLog::class    => 'service_log',
            ServiceVisit::class  => 'service_visit',
            Invoice::class       => 'invoice',
            Quote::class, Estimate::class, CustomProposal::class,
            ServicePlan::class => 'proposal',
            SurveyResponse::class => 'survey_response',
            Testimonial::class    => 'testimonial',
            default               => null,
        };
    }
}

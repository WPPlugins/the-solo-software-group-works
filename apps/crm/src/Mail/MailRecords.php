<?php
// src/Mail/MailRecords.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Quote;
use TSSG\Works\Mail\Filing;
use TSSG\Works\Model\MailThread;

/**
 * What core's Mail\Filing asks of the CRM's records an email can be
 * about (MAIL.md, Part 11, Filing; CrmApp::mailRecords()): whose
 * client a record is, and what more a conversation about a meeting
 * is filed on, its job. A meeting has no page of its own, so a reply
 * to a meeting's email is read on the client and on the job (Part
 * 26).
 *
 * A client is a record of its own as well as a party: Send Email on
 * a client's page names the client, so the draft waits on that page
 * and To starts with the client's own address. Its client is itself.
 *
 * Both editions carry it, as they carry Filing and Send Email on a
 * record.
 */
final class MailRecords
{
    /** A record's client: the client itself, or the client a proposal, an invoice, a job or a meeting is for. */
    public static function clientOf(object $record): ?int
    {
        $id = $record instanceof AbstractClient
            ? (int) ($record->id ?? 0)
            : (int) ($record->client_id ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * The proposals of every kind whose own search finds the term,
     * for Link to... (core's MailHandler::fileFind()): the family's
     * repository is abstract, so a quote's searches the table, and
     * each row comes back as its own kind, an estimate as an Estimate.
     *
     * @return list<AbstractProposal>
     */
    public static function proposalsFound(string $term): array
    {
        return Quote::repo()?->search($term) ?? [];
    }

    /**
     * The jobs of every kind whose own search finds the term, for File
     * under, through a project's repository as proposals go through a
     * quote's.
     *
     * @return list<AbstractJob>
     */
    public static function jobsFound(string $term): array
    {
        return Project::repo()?->search($term) ?? [];
    }

    /**
     * The job a meeting is about, by the job's own class, so a
     * conversation filed here is the one the job's page asks for.
     *
     * @return list<array{model: class-string, id: int}>
     */
    public static function alsoOf(object $record): array
    {
        $jobId = $record instanceof Meeting ? (int) ($record->job_id ?? 0) : 0;
        $job   = $jobId > 0 ? AbstractJob::resolveById($jobId) : null;

        return $job !== null ? [['model' => get_class($job), 'id' => (int) $job->id]] : [];
    }

    /**
     * The meeting a conversation is about, where it is filed on one
     * of this client's, the newest filing first: what the client
     * card shows and what Schedule a meeting answers with Respond.
     * A meeting cancelled, declined or trashed is no longer one to
     * answer.
     */
    public static function meetingOf(?MailThread $thread, int $clientId): ?Meeting
    {
        if ($thread === null || $clientId <= 0) {
            return null;
        }

        foreach (array_reverse(Filing::of((int) $thread->id)) as $link) {
            if (!is_a($link['model'], Meeting::class, true)) {
                continue;
            }

            $meeting = Meeting::find((int) $link['id']);

            if ($meeting !== null && !$meeting->isDeleted() && (int) $meeting->client_id === $clientId
                && in_array((string) $meeting->status, ['pending', 'rescheduled', 'accepted'], true)
            ) {
                return $meeting;
            }
        }

        return null;
    }
}

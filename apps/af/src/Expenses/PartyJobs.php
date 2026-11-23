<?php
// src/Expenses/PartyJobs.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Events\Billing\JobSnapshot;

/**
 * A client's jobs for the Job select under a client field
 * (modules/expenses.md 4 and 15, question 7), read through
 * Party::jobsFor() and never a CRM class, once per client per
 * request. The options read 'PROJ-000012 Johnson deck (Active)';
 * belongsTo() is the check a saved job_ref passes, so a line never
 * names a job of another client.
 */
final class PartyJobs
{
    /** @var array<int, list<JobSnapshot>> client id => jobs, per request */
    private static array $jobs = [];

    /**
     * @return list<JobSnapshot>
     */
    public function jobsFor(int $clientRef): array
    {
        if ($clientRef <= 0) {
            return [];
        }

        if (!array_key_exists($clientRef, self::$jobs)) {
            $party             = Apps::provider(Party::class);
            self::$jobs[$clientRef] = $party instanceof Party ? $party->jobsFor($clientRef) : [];
        }

        return self::$jobs[$clientRef];
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public function optionsFor(int $clientRef): array
    {
        $options = [];
        foreach ($this->jobsFor($clientRef) as $job) {
            $options[] = ['value' => $job->id, 'label' => self::label($job)];
        }

        return $options;
    }

    public function belongsTo(int $clientRef, int $jobRef): bool
    {
        foreach ($this->jobsFor($clientRef) as $job) {
            if ($job->id === $jobRef) {
                return true;
            }
        }

        return false;
    }

    /** 'PROJ-000012 Johnson deck (Active)'. */
    public static function label(JobSnapshot $job): string
    {
        $name   = trim($job->reference . ' ' . $job->title);
        $status = trim($job->status);

        return ($name !== '' ? $name : 'Job ' . $job->id) . ($status !== '' ? ' (' . ucfirst($status) . ')' : '');
    }
}

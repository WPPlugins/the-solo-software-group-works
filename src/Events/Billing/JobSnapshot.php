<?php
// src/Events/Billing/JobSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A client's job as a dimension another app may pick: what a select
 * under a client field needs and nothing of the job's tasks, visits
 * or costs (the Books repo's modules/expenses.md 15, question 7).
 * Party::jobsFor() hands these out, newest first; Books stores the
 * id in job_ref and reads the reference and title back through the
 * contract at render time, never from a copy. The type is the CRM's
 * own word (project, service) and the status its own too.
 */
final class JobSnapshot extends AbstractSnapshot
{
    public function __construct(
        public readonly int $id,
        public readonly string $reference,
        public readonly string $title,
        public readonly string $type,
        public readonly string $status,
        public readonly int $clientId,
    ) {
    }

    public function fingerprint(): array
    {
        return [
            'id'        => $this->id,
            'reference' => $this->reference,
            'title'     => $this->title,
            'status'    => $this->status,
        ];
    }
}

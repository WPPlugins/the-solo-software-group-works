<?php
// src/Contracts/JobCosts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What jobs have cost, as the books posted it: Books provides it and
 * the CRM consumes it, the direction Billables and TaxRates run. The
 * CRM's Job Profitability report sets a job's invoiced total against
 * its cost, and a job's own typed cost is a guess the books replace
 * once they are kept (the Books repo's modules/reports.md 5).
 *
 * One figure a job crosses, a sum over a window, and nothing behind
 * it: no vendor, no account, no document. The answer is for the
 * person asking, so the provider answers null for someone who does
 * not hold its app's grant, and the report then says which cost it
 * shows. With Books absent nothing provides the contract:
 * Apps::provider() answers null and the report reads the typed cost.
 */
interface JobCosts
{
    /**
     * The cost posted against each job over a window, both days
     * inclusive: a job id => Money, only for a job with a cost in the
     * window. Null where the person asking may not read the books or
     * the books are not set up.
     *
     * @param  list<int> $jobIds
     * @return ?array<int, Money>
     */
    public function costsByJob(array $jobIds, string $from, string $to): ?array;
}

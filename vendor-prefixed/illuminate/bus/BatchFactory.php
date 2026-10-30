<?php

namespace TSSG\Works\Vendor\Illuminate\Bus;

use TSSG\Works\Vendor\Carbon\CarbonImmutable;
use TSSG\Works\Vendor\Illuminate\Contracts\Queue\Factory as QueueFactory;

class BatchFactory
{
    /**
     * The queue factory implementation.
     *
     * @var \TSSG\Works\Vendor\Illuminate\Contracts\Queue\Factory
     */
    protected $queue;

    /**
     * Create a new batch factory instance.
     *
     * @param  \TSSG\Works\Vendor\Illuminate\Contracts\Queue\Factory  $queue
     */
    public function __construct(QueueFactory $queue)
    {
        $this->queue = $queue;
    }

    /**
     * Create a new batch instance.
     *
     * @param  \TSSG\Works\Vendor\Illuminate\Bus\BatchRepository  $repository
     * @param  string  $id
     * @param  string  $name
     * @param  int  $totalJobs
     * @param  int  $pendingJobs
     * @param  int  $failedJobs
     * @param  array  $failedJobIds
     * @param  array  $options
     * @param  \TSSG\Works\Vendor\Carbon\CarbonImmutable  $createdAt
     * @param  \TSSG\Works\Vendor\Carbon\CarbonImmutable|null  $cancelledAt
     * @param  \TSSG\Works\Vendor\Carbon\CarbonImmutable|null  $finishedAt
     * @return \TSSG\Works\Vendor\Illuminate\Bus\Batch
     */
    public function make(BatchRepository $repository,
                         string $id,
                         string $name,
                         int $totalJobs,
                         int $pendingJobs,
                         int $failedJobs,
                         array $failedJobIds,
                         array $options,
                         CarbonImmutable $createdAt,
                         ?CarbonImmutable $cancelledAt,
                         ?CarbonImmutable $finishedAt)
    {
        return new Batch($this->queue, $repository, $id, $name, $totalJobs, $pendingJobs, $failedJobs, $failedJobIds, $options, $createdAt, $cancelledAt, $finishedAt);
    }
}

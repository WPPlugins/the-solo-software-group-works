<?php
// src/Tasks/AbstractTask.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Log;

/**
 * Base class for scheduled tasks.
 *
 * Subclasses implement hook() and handle(). Execution is driven
 * by SchedulerRunner, not WP-Cron: register() records the task and
 * its interval with the Scheduler, and the runner calls run() when
 * the task is due. The final run() wraps handle() in a try/catch
 * so a thrown exception is logged instead of aborting the tick,
 * and always records the run so a failing task does not retry on
 * every tick.
 */
abstract class AbstractTask
{
    /**
     * The task's WP event name. Stays protected so the ten
     * existing subclasses need no signature change; cross-class
     * callers use eventHook() instead.
     */
    abstract protected static function hook(): string;

    /** Public accessor for hook(), used by the Scheduler. */
    public static function eventHook(): string
    {
        return static::hook();
    }

    /** The actual work, called inside try/catch by run(). */
    abstract protected static function handle(): void;

    /** Seconds between runs. Defaults to daily. */
    protected static function intervalSeconds(): int
    {
        return 86400;
    }

    /** Record the task and its interval with the scheduler. */
    public static function register(): void
    {
        Scheduler::register(static::class, static::intervalSeconds());
    }

    /** Entry point called by the runner. Global safety net. */
    final public static function run(): void
    {
        try {
            static::handle();
        } catch (\Throwable $e) {
            static::log('Unhandled error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            Scheduler::markRan(static::class);
        }
    }

    /** Tagged error_log with short class name. */
    protected static function log(string $msg): void
    {
        $name = (new \ReflectionClass(static::class))->getShortName();
        Log::debug("[{$name}] {$msg}");
    }
}

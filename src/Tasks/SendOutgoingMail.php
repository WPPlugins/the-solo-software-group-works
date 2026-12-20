<?php
// src/Tasks/SendOutgoingMail.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Outbox;

/**
 * Sends the emails people wrote whose time has come, every minute
 * (MAIL.md, Part 8, The three ways mail leaves). It is the backstop:
 * the email modal sends an email itself when its ten seconds are up,
 * and the page's parting request does when a person leaves sooner.
 * What this task is for is everything nobody is watching: an email
 * given a time, one whose page was closed with no parting request,
 * and the further tries of one the server did not take.
 *
 * It stands first among the tasks. What a person sends by hand is
 * never held behind the queue, and a tick shares one budget, so the
 * queue's twenty seconds would otherwise come out of an email
 * somebody is waiting on. A run stops starting sends at its ten
 * seconds, and what it does not reach is the next run's.
 *
 * While an email's time has come the task is due on every tick
 * (hasPendingWork()), not only once its minute has passed, since a
 * tick that follows the last by a second under the minute would
 * otherwise leave the email for the one after.
 *
 * Both editions run it and no license holds it: an email a person
 * was let write is sent. Scheduler::TASK_FEATURES does not name it.
 */
final class SendOutgoingMail extends AbstractTask
{
    /** How long one run goes on starting sends, in seconds. */
    private const TIME_BUDGET = 10;

    protected static function hook(): string
    {
        return 'tssg_works_send_outgoing_mail';
    }

    protected static function intervalSeconds(): int
    {
        return 60;
    }

    /** An email's time has come. One indexed look, asked once a tick. */
    public static function hasPendingWork(): bool
    {
        return Outbox::hasDue();
    }

    protected static function handle(): void
    {
        $tally = Outbox::run(microtime(true) + self::TIME_BUDGET);

        if (array_sum($tally) > 0) {
            static::log("sent={$tally['sent']} failed={$tally['failed']} waiting={$tally['waiting']}");
        }
    }
}

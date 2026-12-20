<?php
// src/Mail/Outbox.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Transports\MailTransport;
use TSSG\Works\Mail\Transports\OutgoingMail;
use TSSG\Works\Mail\Transports\SendResult;
use TSSG\Works\Mail\Transports\SmtpTransport;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailboxFolder;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Model\MailThread;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Repository\MailboxFolderRepository;
use TSSG\Works\Repository\MailItemRepository;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;

/**
 * Sends the emails people write (MAIL.md, Part 8, The three ways
 * mail leaves, and Undo and schedule). An email that is sent waits
 * in its own row: ten seconds, in which Undo takes it back, or until
 * the time it was given. Then whoever comes first sends it: the
 * email modal when the ten seconds are up, the page's parting
 * request, or Tasks\SendOutgoingMail every minute as the backstop.
 * The lease makes sure only one of them does.
 *
 * It leaves by the mailbox it was written as and by no other road.
 * A server that cannot be reached or says not now is tried three
 * more times, one, five and fifteen minutes apart, and then the
 * email has failed and waits for Retry. A server that says no, to
 * the email or to everyone on it, fails it at once, with its words.
 * So does a mailbox whose password or certificate the server will
 * not take: another try cannot help, and each one counts against
 * the mailbox.
 *
 * What a person sends counts toward the mailbox's hour as automatic
 * mail does, a row of the Messages log for each person it went to
 * (Part 16). It is never held behind the queue. An email that names
 * more people than the hour has room for is refused when Send is
 * pressed, and one whose time comes with the hour full waits for
 * room.
 *
 * The email an answer answers rides underneath it (decision 97),
 * added here as the answer leaves. The row keeps its writer's own
 * words, and the earlier email is never put through the editor.
 *
 * Once the server has the email, its row says sent before anything
 * else is done, so nothing that follows can send it twice. Each
 * write after that is of its own columns, so a visit that meets the
 * copy in the mailbox at the same moment undoes nothing.
 *
 * Both editions keep it. Reading a mailbox is the paid edition's:
 * the copy in the Sent folder, the mark on the email answered, the
 * earlier email underneath and the conversation are each reached
 * only where the build has the class that does it.
 */
final class Outbox
{
    /** Seconds an email waits after Send, in which Undo takes it back. */
    public const UNDO_SECONDS = 10;

    /** Seconds before each further try of an email the server did not take. After the last, it has failed. */
    public const RETRY_AFTER = [60, 300, 900];

    /** Seconds after which an email a request took and never finished with is freed. Well past any real send. */
    private const STALE_SECONDS = 600;

    /** Seconds an email is put off whose time has come while its mailbox has no room this hour. */
    private const ROOM_SECONDS = 300;

    /** How many due emails one run takes up. */
    private const BATCH = 25;

    private const SNIPPET_LENGTH = 255;
    private const SUBJECT_LENGTH = 255;
    private const WORDS_LENGTH   = 500;

    /** How many emails written here, each under the one after it, an email carries underneath. */
    private const MOST_UNDERNEATH = 5;

    /** What is kept on an email whose request died while it held it. */
    private const CUT_SHORT = 'The send was cut short before the mail server answered.';

    // -- Send, and thinking better of it

    /**
     * Send was pressed: the draft waits ten seconds, or until
     * $sendAfter, a time on the site's clock (Y-m-d H:i:s). Null
     * when it is queued, else the sentence that says why not. The
     * row is changed, not the object handed in.
     */
    public static function queue(MailItem $draft, ?string $sendAfter = null): ?string
    {
        if (!$draft->isDraftEmail()) {
            return 'This email is no longer a draft.';
        }

        $mailbox = $draft->mailbox();

        if ($mailbox === null || !$mailbox->hasPassword() || (string) ($mailbox->smtp_host ?? '') === '') {
            return 'This mailbox cannot send. Choose another mailbox to send from.';
        }

        if ($draft->to() === []) {
            return 'Add who this email is to.';
        }

        // What the email modal would not have offered its writer, an
        // email sent separately that may not go as copies (Mail\Copies),
        // and a promotional email that may not go as one (MAIL.md, Part 18)
        $refusal = Drafts::writeRefusal($draft) ?? Copies::refusal($draft) ?? Promotional::refusal($draft);

        if ($refusal !== null) {
            return $refusal;
        }

        if (Drafts::bytesOf($draft) > Drafts::MOST_BYTES) {
            return 'The files on this email come to more than 25 MB. Take one off and send again.';
        }

        // Each copy of an email sent separately is an email to one
        // person, and the copies wait for room as a list's emails do
        $apart  = Copies::apart($draft);
        $now    = self::now();
        $soon   = self::later(self::UNDO_SECONDS);
        $when   = $sendAfter === null ? $soon : self::moment($sendAfter);
        $people = $apart ? 1 : count($draft->everyone());
        $limit  = Mailboxes::hourlyLimit($mailbox);

        if ($when === null) {
            return 'That time could not be read. Pick it again.';
        }

        if ($limit !== null && $people > $limit) {
            return sprintf('This email names %d people, and this mailbox sends to %d an hour. Send it to fewer people.', $people, $limit);
        }

        // An email for later is asked again when its time comes
        $room = $when <= $soon && !$apart ? Mailboxes::roomThisHour($mailbox) : null;

        if ($room !== null && $people > $room) {
            $until = HostCaps::waitingUntil($mailbox);

            return $until > 0
                ? 'Your host is turning email from ' . $mailbox->domain() . ' away until ' . wp_date((string) get_option('time_format'), $until) . '. Send this email later, or give it a time.'
                : 'This mailbox has sent as much as it may this hour. Send this email later, or give it a time.';
        }

        if (!(new MailItemRepository())->queue((int) $draft->id, max($when, $soon), self::newId($mailbox), $apart, $now)) {
            return 'This email is no longer a draft.';
        }

        Drafts::recount((int) ($draft->thread_id ?? 0));

        return null;
    }

    /**
     * Takes an email back to a draft: one still waiting for its time
     * (Undo, or a scheduled email being changed), or one that failed
     * and is to be put right. False where it has left, or a request
     * is sending it now.
     */
    public static function undo(MailItem $item): bool
    {
        if (!(new MailItemRepository())->backToDraft((int) $item->id, self::now())) {
            return false;
        }

        Drafts::recount((int) ($item->thread_id ?? 0));

        return true;
    }

    /** Gives a failed email its tries again, the first of them now. */
    public static function retry(MailItem $failed): bool
    {
        return (new MailItemRepository())->tryAgain((int) $failed->id, self::now());
    }

    /**
     * The page that could undo an email is closing, so its ten
     * seconds end now: nobody is left to press Undo, and a site with
     * no visitor behind this one has no next minute to send it in.
     * True where the email may leave at once. One given a time, or
     * waiting for its next try, keeps its time.
     */
    public static function hasten(MailItem $item): bool
    {
        $now = self::now();

        if (!$item->isWaiting() || (int) $item->attempts > 0 || (string) ($item->send_after ?? '') > self::later(self::UNDO_SECONDS)) {
            return false;
        }

        if ((string) $item->send_after > $now) {
            (new MailItemRepository())->putOff((int) $item->id, $now, $now);
        }

        return true;
    }

    // -- Sending

    /**
     * Sends one email if its time has come and no other request has
     * it. Null when its time has not come, another request holds it,
     * or its mailbox has no room this hour. Else what the server
     * answered: the row says what became of the email.
     */
    public static function sendDue(MailItem $item): ?SendResult
    {
        $mailbox = $item->mailbox();

        return self::through($item, $mailbox, $mailbox !== null ? SmtpTransport::for($mailbox) : null);
    }

    /**
     * Sends what is due until $until, the longest waiting first, and
     * frees what a request that died was holding.
     *
     * @return array{sent: int, failed: int, waiting: int} waiting counts what is due and has not left, failed what failed in this run
     */
    public static function run(float $until): array
    {
        $repo  = new MailItemRepository();
        $now   = self::now();
        $tally = ['sent' => 0, 'failed' => 0, 'waiting' => 0];

        // What a request that died was holding. One that has had its
        // tries fails, as its request would have said had it lived.
        // The rest wait again.
        $before = self::later(-self::STALE_SECONDS);
        $most   = count(self::RETRY_AFTER) + 1;

        foreach ($repo->staleSpentIds($before, $most) as $id) {
            $item = MailItem::find($id);

            if ($item instanceof MailItem && $repo->markFailed($id, self::CUT_SHORT, $now)) {
                self::log($item, SendResult::retry(self::CUT_SHORT), $now);
                $tally['failed']++;
            }
        }

        $freed = $repo->freeStale($before, $most, self::CUT_SHORT, $now);

        if ($freed > 0 || $tally['failed'] > 0) {
            Log::debug('[Mail] ' . ($freed + $tally['failed']) . ' email(s) freed from a send that never finished');
        }

        foreach ($repo->dueIds($now, self::BATCH) as $id) {
            $item = microtime(true) < $until ? MailItem::find($id) : null;

            if (!$item instanceof MailItem || self::sendDue($item) === null) {
                $tally['waiting']++;

                continue;
            }

            $after = MailItem::find($id);
            $state = $after instanceof MailItem ? (string) $after->state : '';

            $tally[match ($state) {
                MailItem::STATE_SENT   => 'sent',
                MailItem::STATE_FAILED => 'failed',
                default                => 'waiting',
            }]++;
        }

        return $tally;
    }

    /** Whether an email's time has come, so the scheduler runs the task on its next tick. */
    public static function hasDue(): bool
    {
        return (new MailItemRepository())->dueIds(self::now(), 1) !== [];
    }

    /**
     * One email through one transport: the lease, the send and what
     * its answer means for the row. sendDue() hands it the mailbox's
     * own transport. The smoke hands it one that answers as it is
     * told (bin/smoke/mail-outbox.php).
     */
    private static function through(MailItem $item, ?Mailbox $mailbox, ?MailTransport $transport): ?SendResult
    {
        $repo = new MailItemRepository();
        $id   = (int) $item->id;
        $now  = self::now();

        if (!$item->isWaiting() || (string) ($item->send_after ?? '') > $now) {
            return null;
        }

        $apart  = Copies::apart($item);
        $listed = $item->sendsSeparately();
        $people = $apart ? 1 : count($item->everyone());
        $limit  = $mailbox !== null ? Mailboxes::hourlyLimit($mailbox) : null;
        $room   = $mailbox !== null ? Mailboxes::roomThisHour($mailbox) : null;
        $others = $listed && $mailbox !== null ? Mailboxes::keptFromLists($mailbox) : 0;

        // No try is spent on an email that waits for room, nor while
        // the host has turned email away for the hour. An email sent
        // separately is paced as a list's emails are: it leaves the
        // last fifth of the hour to every other email (decision 126).
        // One that names more people than any hour has room for goes
        // on, to fail with that said.
        if ($room !== null && ($limit === null || $people <= $limit) && $people + $others > $room) {
            $until = HostCaps::waitingUntil($mailbox);

            $repo->putOff($id, self::later($until > 0 ? max(self::ROOM_SECONDS, $until - time()) : self::ROOM_SECONDS), $now);

            return null;
        }

        if (!$repo->lease($id, $now)) {
            return null;
        }

        $item = MailItem::find($id);

        if (!$item instanceof MailItem) {
            return null;
        }

        if ($mailbox === null || $transport === null) {
            return self::fail($item, SendResult::refused('The mailbox this email was written as is no longer connected.'));
        }

        // Asked again as it leaves: an email given a time may wait
        // past the day its writer was taken off the mailbox.
        if (!$mailbox->canActOn('edit', (int) ($item->sender_user_id ?? 0))) {
            return self::fail($item, SendResult::refused('Whoever wrote this email may no longer send from this mailbox.'));
        }

        // So is a send to a list, and each copy of one: its writer's
        // role may have changed while it waited (decision 179)
        if ($item->sendsSeparately() && !Copies::allowed((int) ($item->sender_user_id ?? 0))) {
            return self::fail($item, SendResult::refused('Whoever wrote this email may no longer send to a list.'));
        }

        // An email sent separately makes its copies before the first
        // of them leaves, and goes on as the email to its first person
        if (Copies::apart($item)) {
            $refusal = Copies::refusal($item);

            if ($refusal !== null) {
                return self::fail($item, SendResult::refused($refusal));
            }

            // Copies that could not be made are tried again as a send
            // that did not go is, and nobody has had the email yet
            try {
                $item = Copies::split($item, $mailbox, $now);
            } catch (\Throwable $e) {
                Log::debug('[Mail] the copies of email ' . $id . ' were not made: ' . $e->getMessage());

                $words = 'The copies of this email could not be made.';

                if ((int) $item->attempts > count(self::RETRY_AFTER)) {
                    return self::fail($item, SendResult::retry($words));
                }

                $repo->waitUntil($id, self::later(self::RETRY_AFTER[max(1, (int) $item->attempts) - 1]), $words, self::now());

                return null;
            }

            $people = count($item->everyone());
        }

        if ($limit !== null && $people > $limit) {
            return self::fail($item, SendResult::refused('This email names more people than its mailbox sends to in an hour.'));
        }

        // And a promotional email's client, who may have opted out of
        // marketing email while it waited (decision 119)
        $promotional = Promotional::refusal($item);

        if ($promotional !== null) {
            return self::fail($item, SendResult::refused($promotional));
        }

        $mail = self::compose($item, $mailbox);

        if (is_string($mail)) {
            return self::fail($item, SendResult::refused($mail));
        }

        try {
            $result = $transport->send($mail);
            $kept   = Mailboxes::failure($result, $mailbox);
        } catch (\Throwable $e) {
            // A fault of the transport's own is no answer of the
            // server's, so the row keeps it as it is
            $result = SendResult::retry(self::clip($e->getMessage()));
            $kept   = $result->words;
        }

        // The host turned the email away for what the domain sent this
        // hour (MAIL.md, Pacing, decision 125). Nothing is wrong with
        // the mailbox: sending through the domain waits out the hour,
        // and the email with it, still waiting, its tries counted as
        // any other answer's are.
        if (!$result->isSent() && HostCaps::said($result->words)) {
            HostCaps::turnedAway($mailbox, $result->words, Mailboxes::sentThisHour($mailbox));

            if ((int) $item->attempts > count(self::RETRY_AFTER)) {
                return self::fail($item, $result, $kept);
            }

            $repo->waitUntil($id, self::later(HOUR_IN_SECONDS), self::clip($kept), self::now());

            return $result;
        }

        Mailboxes::note($mailbox, $result);

        if ($result->isSent()) {
            self::settle($item, $mailbox, $result);

            // The host took it for some of its people and turned the
            // rest away for the hour: the row names them, and nothing
            // more is tried through the domain until the hour has passed
            foreach ($result->refusedRecipients as $refusal) {
                if (HostCaps::said($refusal['words'])) {
                    HostCaps::turnedAway($mailbox, $refusal['words'], Mailboxes::sentThisHour($mailbox));

                    break;
                }
            }

            return $result;
        }

        if (self::isFinal($result) || (int) $item->attempts > count(self::RETRY_AFTER)) {
            return self::fail($item, $result, $kept);
        }

        $repo->waitUntil($id, self::later(self::RETRY_AFTER[max(1, (int) $item->attempts) - 1]), self::clip($kept), self::now());

        return $result;
    }

    /**
     * Whether trying again cannot help: the server refused the email
     * or everyone on it, or it refused the mailbox itself, its
     * password or its certificate, which only a person can put right.
     */
    private static function isFinal(SendResult $result): bool
    {
        return $result->isRefused() || $result->signInRefused || $result->certificateFailed;
    }

    // -- What an answer leaves behind

    /**
     * The email will not go as it stands. Its row says why, as the
     * modal shows it over the email: $kept where the answer was a
     * server's, which leads with the sentence a person reads and
     * follows with the server's words (Mailboxes::failure()), as the
     * mailbox's row does, and a refusal of Works' own as it is. The
     * Messages log keeps each person's words as the server said them,
     * which is how a bounce is read back.
     */
    private static function fail(MailItem $item, SendResult $result, ?string $kept = null): SendResult
    {
        $now = self::now();

        (new MailItemRepository())->markFailed((int) $item->id, self::clip($kept ?? $result->words), $now);

        self::log($item, $result, $now);

        return $result;
    }

    /**
     * The server took the email. The row says so first. Then the
     * Messages log, the conversation and what it is filed on (Part
     * 11, Filing), what the mailbox's own server is told (the copy
     * for its Sent folder and the mark on the email this one
     * answers), and the address book, which keeps whoever it went to
     * that no party answers for (decision 27).
     */
    private static function settle(MailItem $item, Mailbox $mailbox, SendResult $result): void
    {
        $repo = new MailItemRepository();
        $id   = (int) $item->id;
        $now  = self::now();

        $repo->markSent($id, $now);
        $repo->describe($id, self::snippet($item), self::filesJson($item), self::notTaken($result), $now);

        self::log($item, $result, $now);

        $threadId = self::conversation($item, $mailbox, $now);
        $thread   = $threadId > 0 ? MailThread::find($threadId) : null;

        if ($thread instanceof MailThread) {
            Filing::file($thread, MailItem::find($id) ?? $item);
        }

        self::tellServer($item, $mailbox, $result->message, $now);

        // A reply puts behind it the reminders that brought its
        // conversation back, and a nudge asked for in the modal
        // starts now. Both are the paid edition's (Part 14).
        if ($threadId > 0 && class_exists(Reminders::class)) {
            Reminders::sent($threadId, $id, $now);
        }

        Drafts::recount($threadId);

        self::remember($item, $result);
    }

    /**
     * The address book fills itself (MAIL.md, Part 11; decision 27):
     * each person the server took the email for whom no party answers
     * becomes a person added automatically, under the name typed
     * beside the address, and one the address book holds has the day
     * they were written to. A mailbox of the business's own is no
     * one to keep. The address book is the paid edition's, reached
     * behind class_exists().
     */
    private static function remember(MailItem $item, SendResult $result): void
    {
        if (!class_exists(Correspondents::class) || !$result->isSent()) {
            return;
        }

        $own = array_map(static fn (Mailbox $box): string => strtolower((string) $box->address), Mailboxes::all());

        foreach ($item->everyone() as $person) {
            $address = strtolower(trim((string) $person['address']));

            if ($address === '' || $result->refusalOf($address) !== null || in_array($address, $own, true)) {
                continue;
            }

            $party = Parties::known($address);

            if ($party === null) {
                Correspondents::remember($address, (string) ($person['name'] ?? ''));
            } elseif ($party['kind'] === Parties::KIND_PERSON) {
                Correspondents::written($address);
            }
        }
    }

    /**
     * A row of the Messages log for each person the email named
     * (Part 16): sent, failed, or bounced where the server refused
     * that person's address itself, which also marks the address
     * (Mail\Bounces). The rows are what pace the mailbox. The words
     * of the email are kept once, on its own row, so body_rendered
     * stays empty and the row's view draws the email from there
     * (asSent()).
     */
    private static function log(MailItem $item, SendResult $result, string $now): void
    {
        foreach ($item->everyone() as $person) {
            $address = (string) $person['address'];
            $refusal = $result->refusalOf($address);
            $bounced = $refusal !== null ? $refusal['bounced'] : (!$result->isSent() && $result->addressRefused);
            $words   = $refusal !== null ? $refusal['words'] : $result->words;
            $went    = $result->isSent() && $refusal === null;

            $log = new MessageLog();

            $log->type             = 'email';
            $log->source_type      = MessageLog::SOURCE_MAIL;
            $log->source_id        = (int) $item->id;
            $log->recipient_email  = $address;
            $log->sender_user_id   = (int) ($item->sender_user_id ?? 0) ?: null;
            $log->subject_rendered = mb_substr((string) ($item->subject ?? ''), 0, self::SUBJECT_LENGTH, 'UTF-8');
            $log->status           = match (true) {
                $went    => 'sent',
                $bounced => 'bounced',
                default  => 'failed',
            };
            $log->error_message    = $went ? null : self::clip($words);
            $log->sent_at          = $went ? $now : null;
            $log->mailbox_id       = (int) $item->mailbox_id;
            $log->internet_id      = (string) ($item->internet_id ?? '') !== '' ? (string) $item->internet_id : null;
            $log->subject_model    = (string) ($item->subject_model ?? '') !== '' ? (string) $item->subject_model : null;
            $log->subject_id       = (int) ($item->subject_id ?? 0) ?: null;

            $log->save();

            if (!$went && $bounced) {
                Bounces::note($address, '', $words);
            }
        }
    }

    /** Who the server would not take a sent email for, as the row keeps it, or null where it took it for everyone. */
    private static function notTaken(SendResult $result): ?string
    {
        if ($result->refusedRecipients === []) {
            return null;
        }

        $lines = array_map(
            static fn (array $refusal): string => $refusal['address'] . ': ' . $refusal['words'],
            $result->refusedRecipients
        );

        return 'Not delivered to ' . implode('; ', $lines);
    }

    /**
     * The conversation a sent email belongs to: the one it was
     * written in, or the one it is placed in now. 0 in a build that
     * places none.
     */
    private static function conversation(MailItem $item, Mailbox $mailbox, string $now): int
    {
        $threadId = (int) ($item->thread_id ?? 0);

        if ($threadId > 0 || !class_exists(Threader::class)) {
            return $threadId;
        }

        $people = $item->to();
        $thread = Threader::place((int) $mailbox->id, [
            'internet_id'  => (string) ($item->internet_id ?? ''),
            'references'   => self::references($item),
            'subject'      => (string) ($item->subject ?? ''),
            'from_address' => (string) $mailbox->address,
            'from_name'    => (string) ($item->from_name ?? ''),
        ], (string) ($people[0]['address'] ?? ''), $now);

        if ($thread === null) {
            return 0;
        }

        (new MailItemRepository())->joinThread((int) $item->id, (int) $thread->id, $now);

        return (int) $thread->id;
    }

    /**
     * What the mailbox's own server is told of an email that left:
     * the copy for its Sent folder, unless the provider keeps one
     * itself, and the mark on the email this one answers. The row
     * takes the copy's place where the server names it. The email
     * has left whatever becomes of this, so a server that cannot be
     * told is logged and passed: the next visit meets the copy, or
     * finds none.
     */
    private static function tellServer(MailItem $item, Mailbox $mailbox, string $message, string $now): void
    {
        $repo     = new MailItemRepository();
        $answered = Drafts::answered($item);

        if ($answered !== null) {
            $repo->markAnswered((int) $answered->id, $now);
        }

        if (!class_exists(MailSync::class)) {
            return;
        }

        $sent = $message !== '' && $mailbox->appendsSent() ? self::folder((int) $mailbox->id, MailboxFolder::ROLE_SENT) : null;
        $held = $answered !== null && $answered->isPlaced() && (int) $answered->mailbox_id === (int) $mailbox->id
            ? MailboxFolder::find((int) $answered->folder_id)
            : null;

        if ($sent === null && !$held instanceof MailboxFolder) {
            return;
        }

        try {
            $client = MailSync::client($mailbox);

            if ($client === null) {
                return;
            }

            if ($sent !== null) {
                $uid = $client->append((string) $sent->path, $message);

                if ($uid !== null) {
                    $repo->place((int) $item->id, (int) $sent->id, $uid, $now);
                }
            }

            if ($held instanceof MailboxFolder) {
                $client->select((string) $held->path);
                $client->setFlags([(int) $answered->uid], ['answered'], true);
            }

            $client->signOut();
        } catch (\RuntimeException $e) {
            Log::debug('[Mail] email ' . (int) $item->id . ' left, and its mailbox could not be told: ' . $e->getMessage());
        }
    }

    /** The folder of a mailbox that plays a part, as the last visit found it. */
    private static function folder(int $mailboxId, string $role): ?MailboxFolder
    {
        foreach ((new MailboxFolderRepository())->ofMailbox($mailboxId) as $folder) {
            if ((string) $folder->role === $role) {
                return $folder;
            }
        }

        return null;
    }

    // -- The email as it leaves

    /**
     * The email as the transport takes it, or the sentence that says
     * why it cannot leave: a file of it can no longer be read, or a
     * promotional email's unsubscribe link cannot be made. A file is
     * never left off an email a person sent, and a promotional email
     * never leaves without its footer and its client's own link
     * (EmailService::promotional()).
     */
    private static function compose(MailItem $item, Mailbox $mailbox): OutgoingMail|string
    {
        $files = [];

        foreach ($item->files() as $file) {
            $path = (string) get_attached_file((int) $file->attachment_id);

            if ($path === '' || !is_readable($path)) {
                return 'The file ' . (string) $file->file_name . ' could not be read. Take it off the email, add it again and send.';
            }

            $files[] = ['path' => $path, 'name' => (string) $file->file_name, 'type' => (string) ($file->file_type ?? '')];
        }

        $people  = $item->to();
        $subject = (string) ($item->subject ?? '');
        $body    = self::words($item, (int) ($item->sender_user_id ?? 0));
        $html    = EmailService::preview($subject, $body, false);
        $headers = [];

        if ($item->isPromotional()) {
            $lands    = Promotional::lands($item);
            $document = $lands !== null ? EmailService::promotional($subject, $body, $lands) : null;

            if ($document === null) {
                return 'The unsubscribe link this promotional email carries could not be made. Try again, or turn off This is promotional if the email does not sell.';
            }

            $html    = $document['html'];
            $body   .= $document['footer'];
            $headers = $document['headers'];
        }

        return new OutgoingMail(
            to: (string) ($people[0]['address'] ?? ''),
            subject: $subject,
            html: $html,
            fromName: EmailService::fromName((int) ($item->sender_user_id ?? 0) ?: null),
            headers: $headers,
            toList: $people,
            cc: $item->cc(),
            bcc: $item->bcc(),
            internetId: (string) ($item->internet_id ?? ''),
            inReplyTo: (string) ($item->in_reply_to ?? ''),
            references: self::references($item),
            files: $files,
            text: EmailService::plainText($body),
            keepCopy: class_exists(MailSync::class) && $mailbox->appendsSent(),
        );
    }

    /**
     * A sent email as it left, for the Messages log's view of its rows
     * (Part 16), from the words its own row keeps, in the document
     * compose() wraps them in, for the person viewing it: what rode
     * underneath is drawn as far as they may read it (underneath()).
     * A promotional email shows its footer, whose unsubscribe link is
     * drawn and leads nowhere, as the email editor's Preview draws it:
     * the link was made for the client it reached, and a log page is
     * no place to press it.
     */
    public static function asSent(MailItem $item, int $viewerId): string
    {
        $promotional = $item->isPromotional();

        return EmailService::preview((string) ($item->subject ?? ''), self::words($item, $viewerId), $promotional, $promotional);
    }

    /**
     * What the person wrote, with the earlier email underneath an
     * answer or a forward, as far as $readerId may read it: the
     * sender as it leaves, the viewer in the log.
     */
    private static function words(MailItem $item, int $readerId): string
    {
        return (string) ($item->body_html ?? '') . self::underneath($item, $readerId);
    }

    /**
     * The Message-IDs of the conversation before an answer, oldest
     * first: what the email it answers itself answered, then that
     * email. [] for an email that answers nothing.
     *
     * @return list<string>
     */
    private static function references(MailItem $item): array
    {
        $answers = (string) ($item->in_reply_to ?? '');

        if ($answers === '') {
            return [];
        }

        $before = (string) (Drafts::answered($item)?->in_reply_to ?? '');

        return $before !== '' && $before !== $answers ? [$before, $answers] : [$answers];
    }

    /**
     * A Message-ID for an email about to be queued, at its mailbox's
     * own domain, as the transport names automatic mail. Each copy of
     * an email sent separately is given its own (Copies::split()).
     */
    public static function newId(Mailbox $mailbox): string
    {
        return '<' . bin2hex(random_bytes(16)) . '@' . $mailbox->domain() . '>';
    }

    // -- The earlier email, underneath

    /**
     * The email this one names as riding underneath, as markup: under
     * an answer, who wrote it and when, and its words set in from the
     * margin. Under a forward, its own lines and its words as they
     * were. '' where the email names none, the build reads no
     * mailbox, or the earlier email's words cannot be had.
     *
     * $depth counts the emails written here that this one reaches
     * through (wordsOf()), so a chain of them stops at MOST_UNDERNEATH.
     *
     * The chain also stops at the first earlier email $readerId may
     * not read, which is neither drawn nor fetched from its server. An
     * answer moved to another mailbox with Change still names the
     * email it answers, which may sit in a mailbox the new one's
     * members do not open, and a forward of the answer would carry it
     * to them (SECURITY.md, SEC-154).
     */
    private static function underneath(MailItem $item, int $readerId, int $depth = 0): string
    {
        $earlier = (int) ($item->quoted_item_id ?? 0) > 0 && class_exists(SafeHtml::class)
            ? MailItem::find((int) $item->quoted_item_id)
            : null;

        $words = $earlier instanceof MailItem && $earlier->canActOn('view', $readerId) ? self::wordsOf($earlier, $readerId, $depth) : '';

        if ($words === '') {
            return '';
        }

        $who  = self::person((string) ($earlier->from_name ?? ''), (string) ($earlier->from_address ?? ''));
        $when = (string) ($earlier->received_at ?? $earlier->sent_at ?? '');
        $day  = trim(FormatUtils::date($when, 'M j, Y') . ' at ' . FormatUtils::date($when, 'g:i A'));
        $grey = 'margin:0 0 8px;color:#5a6577;';

        if ((string) ($item->in_reply_to ?? '') !== '') {
            return '<br><div><p style="' . $grey . '">On ' . esc_html($day) . ', ' . esc_html($who) . ' wrote:</p>'
                . '<blockquote style="margin:0;padding:0 0 0 12px;border-left:2px solid #c8ced8;">' . $words . '</blockquote></div>';
        }

        $lines = array_filter([
            'From: ' . $who,
            'Date: ' . $day,
            'Subject: ' . (string) ($earlier->subject ?? ''),
            'To: ' . self::people($earlier->to()),
            $earlier->cc() !== [] ? 'Cc: ' . self::people($earlier->cc()) : '',
        ]);

        return '<br><div><p style="' . $grey . '"><strong>Forwarded message</strong><br>'
            . implode('<br>', array_map('esc_html', $lines)) . '</p>' . $words . '</div>';
    }

    /**
     * An earlier email's words, made fit to ride under another
     * (SafeHtml::quote()). One that was never opened has its words
     * fetched and kept first, as opening it would.
     *
     * An email written here keeps only its writer's words on its row,
     * and what rode under it was put there as it left, so that is put
     * back under it again: a forward of an answer carries the
     * conversation the answer carried, as a mail app's would. Until
     * 3.1.1 it carried the answer alone (Grok's receipt of rc.1).
     */
    private static function wordsOf(MailItem $earlier, int $readerId, int $depth = 0): string
    {
        if ((string) ($earlier->body_html ?? '') === '' && (string) ($earlier->body_text ?? '') === ''
            && $earlier->isPlaced() && class_exists(BodyReader::class) && BodyReader::keep($earlier)
        ) {
            $earlier = MailItem::find((int) $earlier->id) ?? $earlier;
        }

        $stored = (string) ($earlier->body_html ?? '');

        if ($stored === '' && (string) ($earlier->body_text ?? '') !== '') {
            $stored = SafeHtml::fromText((string) $earlier->body_text);
        }

        if ($stored !== '' && $earlier->isOutgoing() && $depth < self::MOST_UNDERNEATH) {
            $stored .= self::underneath($earlier, $readerId, $depth + 1);
        }

        return $stored === '' ? '' : SafeHtml::quote($stored);
    }

    /** A person as a line of an email names one. */
    private static function person(string $name, string $address): string
    {
        return $name !== '' && $name !== $address ? $name . ' <' . $address . '>' : $address;
    }

    /** @param list<array{name?: string, address?: string}> $people */
    private static function people(array $people): string
    {
        return implode(', ', array_map(
            static fn (array $person): string => self::person((string) ($person['name'] ?? ''), (string) ($person['address'] ?? '')),
            $people
        ));
    }

    // -- The same words, plain

    /** The start of an email's own words, as a list shows it under the subject. */
    private static function snippet(MailItem $item): string
    {
        $words = (string) preg_replace('/\s+/u', ' ', EmailService::plainText((string) ($item->body_html ?? '')));

        return mb_substr(trim($words), 0, self::SNIPPET_LENGTH, 'UTF-8');
    }

    /** The email's files by name, as its row keeps them once it has left. Null for none. */
    private static function filesJson(MailItem $item): ?string
    {
        $files = array_map(static fn ($file): array => [
            'name' => (string) $file->file_name,
            'type' => (string) ($file->file_type ?? ''),
            'size' => (int) ($file->file_size ?? 0),
        ], $item->files());

        if ($files === []) {
            return null;
        }

        $json = wp_json_encode(array_values($files), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($json) ? $json : null;
    }

    // -- The clock, and words kept short

    /** This moment on the site's clock, as a row keeps one. */
    private static function now(): string
    {
        return current_datetime()->format('Y-m-d H:i:s');
    }

    private static function later(int $seconds): string
    {
        return current_datetime()->modify(($seconds < 0 ? '-' : '+') . abs($seconds) . ' seconds')->format('Y-m-d H:i:s');
    }

    /** A time a person gave, as a row keeps one, or null where it is none. The site's clock, to the minute or the second. */
    private static function moment(string $given): ?string
    {
        foreach (['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i'] as $format) {
            $read = \DateTimeImmutable::createFromFormat('!' . $format, trim($given), wp_timezone());

            if ($read !== false && $read->format($format) === trim($given)) {
                return $read->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    private static function clip(string $words): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $words)), 0, self::WORDS_LENGTH, 'UTF-8');
    }
}

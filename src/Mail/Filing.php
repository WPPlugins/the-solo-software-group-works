<?php
// src/Mail/Filing.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Model\MailLink;
use TSSG\Works\Model\MailThread;
use TSSG\Works\Repository\MailItemRepository;
use TSSG\Works\Repository\MailLinkRepository;
use TSSG\Works\Repository\MessageLogRepository;

/**
 * Which records a conversation is filed on (MAIL.md, Part 11,
 * Filing): its party, a client, a vendor, a person, and what it is
 * about, a proposal, an invoice, a job or a meeting, with that
 * record's client. A record is named by its own class and id, as the
 * files table and the message queue name one, so core files mail on
 * an app's records without naming a class of the app's.
 *
 * The apps say which of their records mail can be about in
 * AbstractApp::mailRecords(): a label, the model, and how to find a
 * record's client and the further records a conversation about it is
 * filed on (records(), clientOf(), alsoOf()). That is also what Send
 * Email on a record and the timeline read.
 *
 * A conversation's filed mark follows its links: the first sets it
 * and the last clears it, and with it whether its emails keep their
 * words through a trim of the cache (Part 7).
 *
 * Both editions carry it. The free edition has no conversations, so
 * nothing is filed there; its record types answer Send Email on a
 * record and the timeline all the same.
 */
final class Filing
{
    /** @var ?array<string, array{label: string, model: class-string<AbstractModel>, client: string, also?: string, app: string}> */
    private static ?array $records = null;

    // -- A conversation's links

    /** Files a conversation on a record, once a pair: a second filing of the pair keeps the first. how is auto or hand. */
    public static function link(int $threadId, string $model, int $modelId, string $how = 'auto'): void
    {
        $model = self::modelName($model);

        if ($threadId <= 0 || $modelId <= 0 || $model === '') {
            return;
        }

        $how  = in_array($how, MailLink::HOWS, true) ? $how : MailLink::HOW_AUTO;
        $now  = current_time('mysql');
        $repo = new MailLinkRepository();

        if ($repo->link($threadId, $model, $modelId, $how, $now)) {
            $repo->markFiled($threadId, true, $now);
        }
    }

    public static function unlink(int $threadId, string $model, int $modelId): void
    {
        $model = self::modelName($model);

        if ($threadId <= 0 || $modelId <= 0 || $model === '') {
            return;
        }

        $repo = new MailLinkRepository();
        $repo->unlink($threadId, $model, $modelId);

        if ($repo->of($threadId) === []) {
            $repo->markFiled($threadId, false, current_time('mysql'));
        }
    }

    /**
     * The records a conversation is filed on, the first filed first.
     *
     * @return list<array{model: string, id: int, how: string}>
     */
    public static function of(int $threadId): array
    {
        return $threadId > 0 ? (new MailLinkRepository())->of($threadId) : [];
    }

    /**
     * The conversations filed on one record, the one with the newest
     * email first. Who may read each is the caller's question.
     *
     * @return list<int> thread ids, newest first
     */
    public static function threadsOf(string $model, int $modelId, int $limit = 50): array
    {
        $model = self::modelName($model);

        if ($model === '' || $modelId <= 0) {
            return [];
        }

        return (new MailLinkRepository())->threadsOf($model, $modelId, $limit);
    }

    /**
     * A party became another record (a person saved as a client):
     * their conversations follow, each still filed the way it was.
     * Class names are compared as the database compares them, without
     * regard to case, so a record is never moved onto itself.
     *
     * @return int how many conversations followed
     */
    public static function moveParty(string $fromModel, int $fromId, string $toModel, int $toId): int
    {
        $from = self::modelName($fromModel);
        $to   = self::modelName($toModel);

        if ($from === '' || $to === '' || $fromId <= 0 || $toId <= 0 || (strcasecmp($from, $to) === 0 && $fromId === $toId)) {
            return 0;
        }

        return (new MailLinkRepository())->moveParty($from, $fromId, $to, $toId);
    }

    // -- Filing an email as it is placed

    /**
     * Files a conversation by Part 11's order, called when an email is
     * placed in it: by the sync, for an email that arrived or left from
     * another mail app, and by the Outbox, for one sent here.
     *
     *   1. The record the email is about: the one an email written here
     *      carries (subject_model), or, for an answer, the one the send
     *      it answers was about, found by the Message-ID Works kept for
     *      that send in the Messages log or on the email written here.
     *      With it, its client and the records its type names
     *      (linkRecord()).
     *   2. The party a known address belongs to: the sender of an email
     *      that arrived, everyone an email sent went to. A teammate is
     *      no record, so nothing is filed on one.
     *
     * By hand is Link to... (MailHandler). An address alone proves
     * nothing of who wrote, so an email the mailbox's own server found
     * false, one a website form sent and one judged junk file nobody by
     * their address. Rule 1 still holds for them: the Message-ID it
     * answers is one Works made itself.
     */
    public static function file(MailThread $thread, MailItem $item): void
    {
        $threadId = (int) $thread->id;

        if ($threadId <= 0) {
            return;
        }

        $about = self::aboutOf($item);

        // An email written from a record is filed on it by hand, as
        // Link to... files; an answer to one, by the rules
        if ($about !== null) {
            self::linkRecord($threadId, $about, $item->isOutgoing() ? MailLink::HOW_HAND : MailLink::HOW_AUTO);
        }

        foreach (self::partiesOf($item) as $party) {
            self::link($threadId, $party['model'], $party['id']);
        }
    }

    /**
     * Files a conversation on a record and on what the record brings
     * with it: its client (clientRecord()), and the further records its
     * type names, a meeting's job.
     */
    public static function linkRecord(int $threadId, AbstractModel $record, string $how = MailLink::HOW_AUTO): void
    {
        self::link($threadId, get_class($record), (int) $record->id, $how);

        $client = self::clientRecord($record);

        if ($client !== null) {
            self::link($threadId, get_class($client), (int) $client->id, $how);
        }

        foreach (self::alsoOf($record) as $also) {
            self::link($threadId, $also['model'], $also['id'], $how);
        }
    }

    /**
     * The record a send is about among the objects it was written
     * with (a notifier's merge objects): one of a type mail can be
     * about, passing over one another of them brings with it, a
     * proposal's client or a meeting's job, so a meeting's email is
     * about the meeting and a quote's about the quote.
     *
     * @param array<array-key, mixed> $objects
     */
    public static function recordAmong(array $objects): ?AbstractModel
    {
        $found = [];

        foreach ($objects as $object) {
            if ($object instanceof AbstractModel && (int) ($object->id ?? 0) > 0 && self::typeOf($object) !== null) {
                $found[] = $object;
            }
        }

        foreach ($found as $record) {
            $under = false;

            foreach ($found as $other) {
                if ($other !== $record && self::brings($other, $record)) {
                    $under = true;
                    break;
                }
            }

            if (!$under) {
                return $record;
            }
        }

        return $found[0] ?? null;
    }

    /**
     * The client a record belongs to, as a record of its own: found by
     * its id (clientOf()) among the record types that are written to
     * themselves, a model with recipientEmail(), as the CRM's client
     * is. A client is its own. Null where the record has no client or
     * no such type is named.
     */
    public static function clientRecord(object $record): ?AbstractModel
    {
        $clientId = self::clientOf($record);

        if ($clientId === null) {
            return null;
        }

        foreach (self::records() as $type) {
            if (!method_exists($type['model'], 'recipientEmail')) {
                continue;
            }

            if ($record instanceof $type['model'] && $record instanceof AbstractModel && (int) ($record->id ?? 0) === $clientId) {
                return $record;
            }

            $client = self::recordOf($type['model'], $clientId);

            if ($client !== null && self::clientOf($client) === $clientId) {
                return $client;
            }
        }

        return null;
    }

    /** A record by its class and id, where the build carries the class and the record is not in the trash. */
    public static function recordOf(string $model, int $id): ?AbstractModel
    {
        $model = self::modelName($model);

        if ($model === '' || $id <= 0 || !class_exists($model) || !is_subclass_of($model, AbstractModel::class)) {
            return null;
        }

        try {
            $record = method_exists($model, 'resolveById') ? $model::resolveById($id) : $model::find($id);
        } catch (\Throwable $e) {
            return null;
        }

        return $record instanceof AbstractModel && !$record->isDeleted() ? $record : null;
    }

    /**
     * The record an email is about: the one it carries, else, for an
     * answer, the one the send it answers was about. Only a record of
     * a type mail can be about counts: a send the queue made about a
     * visit is about nothing a conversation is filed on.
     */
    private static function aboutOf(MailItem $item): ?AbstractModel
    {
        $carried = self::recordOf((string) ($item->subject_model ?? ''), (int) ($item->subject_id ?? 0));

        if ($carried !== null && self::typeOf($carried) !== null) {
            return $carried;
        }

        $answers = (string) ($item->in_reply_to ?? '');

        if ($item->isOutgoing() || $answers === '') {
            return null;
        }

        $sends = array_merge(
            (new MessageLogRepository())->ofInternetId($answers),
            array_filter(
                (new MailItemRepository())->ofInternetId($answers),
                static fn (MailItem $sent): bool => $sent->isOutgoing() && (int) $sent->id !== (int) $item->id
            )
        );

        foreach ($sends as $send) {
            $record = self::recordOf((string) ($send->subject_model ?? ''), (int) ($send->subject_id ?? 0));

            if ($record !== null && self::typeOf($record) !== null) {
                return $record;
            }
        }

        return null;
    }

    /**
     * The parties an email's addresses belong to: whoever wins an
     * address, and every other of that kind there (two clients who
     * share an address are both filed on).
     *
     * @return list<array{model: string, id: int}>
     */
    private static function partiesOf(MailItem $item): array
    {
        $doubted = in_array((string) ($item->judged ?? ''), [MailItem::JUDGED_FORM, MailItem::JUDGED_JUNK], true)
            || (string) ($item->auth ?? '') === MailItem::AUTH_FAIL;

        if (!$item->isOutgoing() && $doubted) {
            return [];
        }

        $people    = $item->isOutgoing() ? array_merge($item->to(), $item->cc()) : [['address' => (string) ($item->from_address ?? '')]];
        $addresses = array_values(array_unique(array_filter(array_map(
            static fn (array $person): string => strtolower(trim((string) ($person['address'] ?? ''))),
            $people
        ))));
        $known     = Parties::byAddress($addresses);
        $found     = [];

        // In the order the email names them, the first written to first
        foreach ($addresses as $address) {
            $parties = $known[$address] ?? [];
            $kind    = (string) ($parties[0]['kind'] ?? '');

            if ($kind === '' || $kind === Parties::KIND_TEAM) {
                continue;
            }

            foreach ($parties as $party) {
                if ((string) $party['kind'] === $kind) {
                    $found[] = ['model' => (string) $party['model'], 'id' => (int) $party['id']];
                }
            }
        }

        return $found;
    }

    /** Whether one record brings another with it: the other is its client, or one of its further records. */
    private static function brings(AbstractModel $record, AbstractModel $other): bool
    {
        $otherId = (int) $other->id;

        // Only a record written to itself is a client: a job whose id
        // happens to be its client's is not one
        if (method_exists($other, 'recipientEmail') && self::clientOf($record) === $otherId && self::clientOf($other) === $otherId) {
            return true;
        }

        foreach (self::alsoOf($record) as $also) {
            if ($also['id'] === $otherId && strcasecmp($also['model'], get_class($other)) === 0) {
                return true;
            }
        }

        return false;
    }

    // -- The apps' records

    /**
     * The kinds of record mail can be about, by type: each app's
     * mailRecords(), app by app as Apps::all() lists them, so each
     * type keeps the app that named it, and the first app to name a
     * type keeps it. A type whose model the build does not carry, or
     * that is no model, is passed over, so the free build may strip
     * one. client is '' and also and search absent where the app's
     * answer cannot be called. search finds the type's records for
     * Link to... where the model's own repository cannot (a family
     * whose repository is abstract, the CRM's proposals and jobs).
     * logged is the notifiers whose sends the record's Activity lists,
     * by slug, which the Conversation panel leaves out (decision 212),
     * absent where the app names none.
     *
     * @return array<string, array{label: string, model: class-string, client: string, app: string, logged?: list<string>, also?: string, search?: string}> the apps' mailRecords(), checked with class_exists()
     */
    public static function records(): array
    {
        if (self::$records !== null) {
            return self::$records;
        }

        self::$records = [];

        foreach (Apps::all() as $slug => $app) {
            foreach ($app::mailRecords() as $type => $record) {
                $model = is_array($record) ? (string) ($record['model'] ?? '') : '';

                if (!is_string($type) || $type === '' || isset(self::$records[$type])
                    || !class_exists($model) || !is_subclass_of($model, AbstractModel::class)
                ) {
                    continue;
                }

                $entry = [
                    'label'  => (string) ($record['label'] ?? $type),
                    'model'  => $model,
                    'client' => self::callable($record['client'] ?? ''),
                    'app'    => (string) $slug,
                ];

                $logged = array_values(array_filter(
                    (array) ($record['logged'] ?? []),
                    static fn ($notifier): bool => is_string($notifier) && $notifier !== ''
                ));

                if ($logged !== []) {
                    $entry['logged'] = $logged;
                }

                $also = self::callable($record['also'] ?? '');

                if ($also !== '') {
                    $entry['also'] = $also;
                }

                $search = self::callable($record['search'] ?? '');

                if ($search !== '') {
                    $entry['search'] = $search;
                }

                self::$records[$type] = $entry;
            }
        }

        return self::$records;
    }

    /** The client a record belongs to, by its type's `client` callable, or null. */
    public static function clientOf(object $record): ?int
    {
        $type = self::typeOf($record);

        if ($type === null || $type['client'] === '') {
            return null;
        }

        $client = (int) call_user_func($type['client'], $record);

        return $client > 0 ? $client : null;
    }

    /**
     * The further records a conversation about a record is filed on,
     * by its type's `also` callable: a meeting's job.
     *
     * @return list<array{model: string, id: int}>
     */
    public static function alsoOf(object $record): array
    {
        $type = self::typeOf($record);

        if ($type === null || !isset($type['also'])) {
            return [];
        }

        $also = [];

        foreach ((array) call_user_func($type['also'], $record) as $one) {
            $model = is_array($one) ? self::modelName((string) ($one['model'] ?? '')) : '';
            $id    = is_array($one) ? (int) ($one['id'] ?? 0) : 0;

            if ($model !== '' && $id > 0) {
                $also[] = ['model' => $model, 'id' => $id];
            }
        }

        return $also;
    }

    /** What a person calls a record's type, 'Proposal', or '' for a record of no type mail can be about. */
    public static function typeLabel(object $record): string
    {
        return self::typeOf($record)['label'] ?? '';
    }

    /**
     * The notifiers, by slug, whose sends a record's own Activity lists
     * (mailRecords()' logged), which its Conversation panel leaves out.
     *
     * @return list<string>
     */
    public static function loggedOf(object $record): array
    {
        return self::typeOf($record)['logged'] ?? [];
    }

    /**
     * The type a record is of: the one named for its own class, else
     * the first named for a class it extends.
     *
     * @return ?array{label: string, model: class-string, client: string, also?: string, app: string}
     */
    private static function typeOf(object $record): ?array
    {
        $records = self::records();

        foreach ($records as $type) {
            if (get_class($record) === $type['model']) {
                return $type;
            }
        }

        foreach ($records as $type) {
            if ($record instanceof $type['model']) {
                return $type;
            }
        }

        return null;
    }

    /** A 'Class::method' an app named, where it can be called, else ''. */
    private static function callable(mixed $value): string
    {
        return is_string($value) && $value !== '' && is_callable($value) ? $value : '';
    }

    /** A class name as the links table keeps it: no leading backslash, and '' for anything that is no class name or is longer than the column. */
    private static function modelName(string $model): string
    {
        $model = ltrim(trim($model), '\\');

        if (strlen($model) > MailLink::MODEL_LENGTH || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $model) !== 1) {
            return '';
        }

        return $model;
    }
}

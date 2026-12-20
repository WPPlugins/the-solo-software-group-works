<?php
// src/Mail/Drafts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\File;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Repository\MailItemRepository;
use TSSG\Works\Repository\MailThreadRepository;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Utils\EmailBody;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\UploadProtection;

/**
 * The emails a person is writing (MAIL.md, Part 10, Drafts, as Gmail
 * keeps them). A draft is a row from the moment it is started, so
 * nothing typed is lost and nobody is asked to save: who it is to,
 * its subject and its words save themselves through the generic
 * autosave, and each file is a file of the draft's own, as a
 * record's files are.
 *
 * This class starts a draft and ends one. A new email starts empty.
 * An answer starts addressed, and names the email it answers, which
 * rides underneath when the answer leaves (decision 97) unless the
 * person switches that off for this one email. A forward names the
 * email it carries and takes that email's files as its own, so they
 * show and can be removed like any attachment. The earlier email's
 * words are never copied into the draft: Mail\Outbox adds them as
 * the email is sent, and the draft keeps what its writer wrote.
 *
 * Both editions keep it. What reads a mailbox (Mail\Attachments) is
 * reached only where the build has it.
 */
final class Drafts
{
    /** The most one email's files may weigh together, in bytes: 25 MB. */
    public const MOST_BYTES = 26214400;

    /**
     * What a caller may fill a new draft with, and the column each is
     * kept in. separately and as_business are Mail\Copies' switches,
     * which a caller passes only once it has asked Copies::allowed().
     */
    private const FIELDS = [
        'to'          => 'to_json',
        'cc'          => 'cc_json',
        'bcc'         => 'bcc_json',
        'subject'     => 'subject',
        'body_html'   => 'body_html',
        'promotional' => 'promotional',
        'separately'  => 'separately',
        'as_business' => 'as_business',
    ];

    private const NAME_LENGTH = 255;

    // -- Starting one

    /**
     * A new email, written as a mailbox the person may send as. Each
     * value is cleaned as the autosave cleans that field. An email
     * started from a record carries it (subject_model, subject_id):
     * it waits on that record as a draft, its Messages log rows say
     * what it was about, and its conversation is filed on the record
     * when it leaves (MAIL.md, Part 11).
     *
     * @param array{to?: mixed, cc?: mixed, bcc?: mixed, subject?: string, body_html?: string, promotional?: bool, separately?: bool, as_business?: bool} $with to, cc and bcc are lists of name and address
     */
    public static function start(int $userId, Mailbox $from, array $with = [], ?AbstractModel $record = null): MailItem
    {
        return self::begin($userId, $from, $with, self::about($record));
    }

    /**
     * A new email the assistant wrote for a person (AI\Traits\
     * WritesEmails), started as start() starts one and marked as the
     * assistant's. The Drafts view says so until the person changes
     * what it says (MAIL.md, Part 10).
     *
     * @param array{to?: mixed, cc?: mixed, bcc?: mixed, subject?: string, body_html?: string} $with as start() takes it
     */
    public static function startForAssistant(int $userId, Mailbox $from, array $with, ?AbstractModel $record): MailItem
    {
        return self::begin($userId, $from, $with, self::about($record) + ['via_ai' => 1]);
    }

    /** @return array<string, mixed> the record an email is started from, by class and id */
    private static function about(?AbstractModel $record): array
    {
        return $record !== null && (int) $record->id > 0
            ? ['subject_model' => get_class($record), 'subject_id' => (int) $record->id]
            : [];
    }

    /**
     * An answer to an email, to its sender, or with $all to everyone
     * who was on it but the mailbox it is written as. One draft a
     * person an email: asked twice, the draft there is comes back as
     * it stands.
     */
    public static function reply(int $userId, MailItem $to, bool $all): MailItem
    {
        $draft = (new MailItemRepository())->replyDraft($userId, $to);

        if ($draft !== null) {
            return $draft;
        }

        $from              = self::mailboxOf($to);
        [$people, $copied] = self::answering($to, $from, $all);
        $internetId        = (string) ($to->internet_id ?? '');

        $draft = self::begin($userId, $from, [
            'to'      => $people,
            'cc'      => $copied,
            'subject' => self::marked((string) ($to->subject ?? ''), 'Re'),
        ], [
            'in_reply_to'    => $internetId !== '' ? $internetId : null,
            'quoted_item_id' => (int) $to->id,
            'thread_id'      => (int) ($to->thread_id ?? 0) ?: null,
        ]);

        self::recount((int) ($draft->thread_id ?? 0));

        return $draft;
    }

    /**
     * An email sent on to someone else, with its files. It answers
     * nobody, so it names no one and joins no conversation until it
     * is sent.
     */
    public static function forward(int $userId, MailItem $of): MailItem
    {
        $draft = self::begin($userId, self::mailboxOf($of), [
            'subject' => self::marked((string) ($of->subject ?? ''), 'Fwd'),
        ], [
            'quoted_item_id' => (int) $of->id,
        ]);

        if ((int) ($draft->id ?? 0) > 0) {
            self::carryFiles($draft, $of);
        }

        return $draft;
    }

    /**
     * @param array<string, mixed> $with  what a caller may fill (FIELDS), cleaned here
     * @param array<string, mixed> $names columns Works sets itself: what the email answers or carries
     */
    private static function begin(int $userId, Mailbox $from, array $with, array $names): MailItem
    {
        $draft = new MailItem(array_merge([
            'mailbox_id'     => (int) $from->id,
            'direction'      => MailItem::DIRECTION_OUT,
            'state'          => MailItem::STATE_DRAFT,
            'from_address'   => (string) $from->address,
            'from_name'      => mb_substr(EmailService::fromName($userId), 0, self::NAME_LENGTH, 'UTF-8'),
            'sender_user_id' => $userId,
            'seen'           => 1,
        ], $names));

        foreach (self::FIELDS as $key => $column) {
            if (array_key_exists($key, $with)) {
                $draft->$column = $draft->sanitizeField($column, $with[$key]);
            }
        }

        // Only a new email goes as copies, and one sent as the
        // business always does (Mail\Copies)
        if (!$draft->isNewEmail()) {
            $draft->separately  = 0;
            $draft->as_business = 0;
        } elseif ($draft->asBusiness()) {
            $draft->separately = 1;
        }

        $draft->save();

        return $draft;
    }

    private static function mailboxOf(MailItem $item): Mailbox
    {
        $mailbox = $item->mailbox();

        if ($mailbox === null) {
            throw new \LogicException('An email whose mailbox is gone cannot be answered or sent on.');
        }

        return $mailbox;
    }

    // -- Who an answer goes to

    /**
     * Who an answer is to and who is copied. An email that came in is
     * answered to its sender. One the mailbox sent itself is followed
     * up to the people it went to. Everyone keeps their place with
     * $all, and the mailbox the answer is written as is on neither
     * line: it would only write to itself.
     *
     * @return array{0: list<array{name: string, address: string}>, 1: list<array{name: string, address: string}>}
     */
    private static function answering(MailItem $to, Mailbox $from, bool $all): array
    {
        $sender = ['name' => (string) ($to->from_name ?? ''), 'address' => (string) ($to->from_address ?? '')];
        $people = $to->isOutgoing() ? $to->to() : [$sender];
        $copied = [];

        if ($all) {
            $people = $to->isOutgoing() ? $people : array_merge($people, $to->to());
            $copied = $to->cc();
        }

        $own    = strtolower((string) $from->address);
        $people = self::without($people, [$own]);
        $copied = self::without($copied, array_merge([$own], array_column($people, 'address')));

        // An email the mailbox wrote to itself is still answered to someone
        return [$people !== [] ? $people : [$sender], $copied];
    }

    /**
     * A list of people without some addresses, each person once.
     *
     * @param list<array{name?: string, address?: string}> $people
     * @param list<string>                                 $addresses lower case
     * @return list<array{name: string, address: string}>
     */
    private static function without(array $people, array $addresses): array
    {
        $kept = [];

        foreach ($people as $person) {
            $address = strtolower((string) ($person['address'] ?? ''));

            if ($address === '' || isset($kept[$address]) || in_array($address, $addresses, true)) {
                continue;
            }

            $kept[$address] = ['name' => (string) ($person['name'] ?? ''), 'address' => $address];
        }

        return array_values($kept);
    }

    /** A subject with the mark of an answer (Re) or of a forward (Fwd) before it, once. */
    private static function marked(string $subject, string $mark): string
    {
        $subject = trim($subject);
        $already = $mark === 'Re' ? '/^re\s*:/i' : '/^fwd?\s*:/i';

        return preg_match($already, $subject) === 1 ? $subject : trim($mark . ': ' . $subject);
    }

    // -- Changing what Works set

    /**
     * Writes the draft as another mailbox. A conversation is one
     * mailbox's, so an answer moved to another leaves the conversation
     * it was started in, and takes it up again if it is moved back. A
     * draft that was to go as the business goes from the mailbox now,
     * the one it was kept in included, with Send separately left on.
     */
    public static function sendFrom(MailItem $draft, Mailbox $from): bool
    {
        if (!$draft->isDraftEmail()) {
            return false;
        }

        if ((int) $draft->mailbox_id === (int) $from->id) {
            if (!$draft->asBusiness()) {
                return true;
            }

            $draft->as_business = 0;

            return $draft->save();
        }

        $left     = (int) ($draft->thread_id ?? 0);
        $answered = self::answered($draft);
        $joined   = $answered !== null && (int) $answered->mailbox_id === (int) $from->id ? (int) ($answered->thread_id ?? 0) : 0;

        $draft->mailbox_id   = (int) $from->id;
        $draft->from_address = (string) $from->address;
        $draft->thread_id    = $joined ?: null;
        $draft->as_business  = 0;

        if (!$draft->save()) {
            return false;
        }

        self::recount($left);
        self::recount($joined);

        return true;
    }

    /**
     * Sends a new email as the business (Mail\Copies, decision 178):
     * each person in To gets a copy of their own from the automatic
     * mailbox, through the send's confirm, so Send separately is on
     * and stays on. The draft stays its writer's, in the mailbox it
     * was written in, until it leaves. True where it now stands so.
     * The caller has asked Copies::allowed().
     */
    public static function asBusiness(MailItem $draft): bool
    {
        if (!$draft->isDraftEmail() || !$draft->isNewEmail()) {
            return false;
        }

        if ($draft->asBusiness() && $draft->sendsSeparately()) {
            return true;
        }

        $draft->as_business = 1;
        $draft->separately  = 1;

        return $draft->save();
    }

    /**
     * Send separately (Mail\Copies, decision 177): whether each person
     * in To gets a copy of their own. Only a new email has the switch,
     * and one sent as the business keeps it on. True where the draft
     * now stands as asked. The caller has asked Copies::allowed() of
     * turning it on.
     */
    public static function separately(MailItem $draft, bool $on): bool
    {
        if (!$draft->isDraftEmail() || !$draft->isNewEmail() || ($draft->asBusiness() && !$on)) {
            return false;
        }

        if ($draft->sendsSeparately() === $on) {
            return true;
        }

        $draft->separately = $on ? 1 : 0;

        return $draft->save();
    }

    /**
     * The switch in the email modal (decision 97): whether the email
     * this one answers rides underneath when it leaves. True where
     * the draft now stands as asked. A forward always carries its
     * email, and a new email has none to carry.
     */
    public static function quoteEarlier(MailItem $draft, bool $on): bool
    {
        if (!$draft->isDraftEmail() || (string) ($draft->in_reply_to ?? '') === '') {
            return false;
        }

        $quoted = $on ? (int) (self::answered($draft)?->id ?? 0) : 0;

        if ($on && $quoted === 0) {
            return false;
        }

        $draft->quoted_item_id = $quoted ?: null;

        return $draft->save();
    }

    /**
     * The email a draft answers, by the Message-ID it names: the one
     * in the draft's own mailbox first, else one in a mailbox its
     * writer may open, since an answer may be written as another
     * mailbox than the one the email came to.
     */
    public static function answered(MailItem $draft): ?MailItem
    {
        $internetId = (string) ($draft->in_reply_to ?? '');

        if ($internetId === '') {
            return null;
        }

        $repo = new MailItemRepository();
        $held = $repo->findByInternetIds((int) $draft->mailbox_id, [$internetId]);

        foreach ($held !== [] ? $held : $repo->ofInternetId($internetId) as $item) {
            if (!$item->isUnsent() && $item->canActOn('view', (int) ($draft->sender_user_id ?? 0))) {
                return $item;
            }
        }

        return null;
    }

    // -- Ending one

    /**
     * Whether the person has put nothing in the draft, so it can go
     * without a question (Part 10). Their words and a picture among
     * them always count. A new email also counts who it is to, its
     * subject and its files. An answer and a forward begin with those
     * filled in by Works, so for them it is the words, and for a
     * forward anyone the person named.
     */
    public static function isEmpty(MailItem $draft): bool
    {
        if (self::hasWords(self::unsigned($draft))) {
            return false;
        }

        if ((string) ($draft->in_reply_to ?? '') !== '') {
            return $draft->files() === [];
        }

        if ((int) ($draft->quoted_item_id ?? 0) > 0) {
            return $draft->everyone() === [];
        }

        return $draft->everyone() === [] && trim((string) ($draft->subject ?? '')) === '' && $draft->files() === [];
    }

    /**
     * Whether a body says anything: a word, or a picture. The empty
     * paragraph an editor leaves behind says nothing.
     */
    private static function hasWords(string $body): bool
    {
        if (stripos($body, '<img') !== false) {
            return true;
        }

        return self::wordsOf($body) !== '';
    }

    /** A body's words alone, one space between them. */
    private static function wordsOf(string $body): string
    {
        $words = html_entity_decode(wp_strip_all_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $words)));
    }

    /**
     * A new email's body without the signature it was started with
     * (signature()), which is Works' and says nothing of the person's
     * own: a draft that holds only the signature goes without a
     * question. An answer and a forward start with none.
     */
    private static function unsigned(MailItem $draft): string
    {
        $body    = (string) ($draft->body_html ?? '');
        $mailbox = $draft->mailbox();

        if ($mailbox === null || (string) ($draft->in_reply_to ?? '') !== '' || (int) ($draft->quoted_item_id ?? 0) > 0) {
            return $body;
        }

        $signed = self::wordsOf(self::signature($mailbox, (int) ($draft->sender_user_id ?? 0)));

        return $signed !== '' && self::wordsOf($body) === $signed ? '' : $body;
    }

    // -- The signature

    /**
     * What a new email's body starts as (MAIL.md, Part 10): a line to
     * write on, then the signature of the mailbox it is written as,
     * or the writer's sign-off from My Profile, each of its lines a
     * line of one paragraph. '' where there is none, and the editor
     * opens on its empty line.
     */
    public static function signature(Mailbox $from, int $userId): string
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/u', Mailboxes::signatureOf($from, $userId)) ?: []),
            static fn (string $line): bool => $line !== ''
        ));

        if ($lines === []) {
            return '';
        }

        return '<p></p><p>' . implode('<br>', array_map('esc_html', $lines)) . '</p>';
    }

    /**
     * The signature alone, without the line to write on: what the
     * editor's Insert puts in as Signature (MAIL.md, decision 172) and
     * what signatureKept() looks for at a body's end.
     */
    public static function signatureAlone(Mailbox $from, int $userId): string
    {
        return (string) preg_replace('#^<p></p>#', '', self::signature($from, $userId));
    }

    /**
     * The signature a draft's body still ends with, the one a new
     * email started with or one put in from Insert, as the body holds
     * it: what a press that writes over the body or adds to it keeps
     * last. '' where the body does not end with it, as an answer and a
     * forward, which start with none, mostly do not.
     */
    public static function signatureKept(MailItem $draft): string
    {
        $mailbox = $draft->mailbox();

        if ($mailbox === null) {
            return '';
        }

        return self::signatureAtEnd((string) ($draft->body_html ?? ''), self::signatureAlone($mailbox, (int) ($draft->sender_user_id ?? 0)));
    }

    /**
     * The end of a body from its signature on, as the body spells it,
     * with any empty line under it, or '' where the body does not end
     * with the signature. The last paragraph is held to the signature
     * by its words, since the editor keeps a word but not always its
     * spelling: an apostrophe esc_html() wrote as &#039; is saved back
     * as one, and a saved reply went under a signature with O'Brien
     * in it (Grok's receipt of 3.1.1-rc.2).
     */
    public static function signatureAtEnd(string $body, string $signature): string
    {
        $wanted = self::wordsOf($signature);
        $blocks = $wanted !== '' ? EmailBody::blocks(rtrim($body)) : [];
        $tail   = '';

        while ($blocks !== []) {
            $block = array_pop($blocks);
            $tail  = EmailBody::source($block) . $tail;
            $words = self::wordsOf(EmailBody::source($block));

            // The space between blocks, or an empty line under it
            if ($block['type'] === 'gap' || ($block['type'] === 'text' && $words === '')) {
                continue;
            }

            return $block['type'] === 'text' && $words === $wanted ? $tail : '';
        }

        return '';
    }

    // -- Who it may go to

    /**
     * Why the draft's writer may not send it to someone it names, as
     * the sentence they read, or null where they may (MAIL.md, Part
     * 19, and Part 21's row of MailComposeHandler). Everyone writes
     * to the team, to the address book and to whoever is on the email
     * they answer. A client, and an address nobody answers for, need
     * the core tier, and a record of an app the app's own grant. An
     * address is judged by every record it belongs to, so a client's
     * address in the address book too is still a client's
     * (Parties::closing(), security pass 6).
     *
     * The email modal never offers what this refuses: its To search
     * is Parties::search(), which holds back the same, and its field
     * takes no typed address below the core tier. So this is the
     * rule Mail\Outbox::queue() keeps for a request the page did not
     * make.
     *
     * The sentence names no record. Below the core tier every address
     * refused reads as one nobody answers for, and at the core tier
     * as the address alone, so typing an address tells a writer
     * nothing of a client or a vendor closed to them (SECURITY.md,
     * SEC-153).
     */
    public static function writeRefusal(MailItem $draft): ?string
    {
        $userId  = (int) ($draft->sender_user_id ?? 0);
        $core    = Access::isCrmUser($userId);
        $people  = $draft->everyone();
        $earlier = self::onEarlier($draft);
        $known   = Parties::byAddress(array_column($people, 'address'));

        foreach ($people as $person) {
            $address = strtolower((string) ($person['address'] ?? ''));
            $parties = $known[$address] ?? [];

            if ($address === '' || in_array($address, $earlier, true)) {
                continue;
            }

            $open = $parties === [] ? $core : Parties::closing($parties, $userId) === null;

            if ($open) {
                continue;
            }

            return $core
                ? 'Your role does not write to ' . $address . '. Take it off the email to send it.'
                : 'Your role writes to the team and to the address book. Take ' . $address . ' off the email to send it.';
        }

        return null;
    }

    /**
     * The addresses of the email a draft answers: who wrote it and
     * everyone it went to. [] for a draft that answers nothing.
     *
     * @return list<string> lower case
     */
    private static function onEarlier(MailItem $draft): array
    {
        $answered = self::answered($draft);

        if ($answered === null) {
            return [];
        }

        $people = array_merge([['address' => (string) ($answered->from_address ?? '')]], $answered->to(), $answered->cc());

        return array_values(array_filter(array_map(
            static fn (array $person): string => strtolower(trim((string) ($person['address'] ?? ''))),
            $people
        )));
    }

    /**
     * Removes an email that has not left, and its files. One that is
     * waiting for its time is taken back first, so an email is never
     * removed from under the request that is sending it, and one that
     * has left stays.
     */
    public static function discard(MailItem $draft): void
    {
        if ($draft->isWaiting() && !Outbox::undo($draft)) {
            return;
        }

        $fresh = MailItem::find((int) $draft->id);

        if (!$fresh instanceof MailItem || !($fresh->isDraftEmail() || $fresh->hasFailed())) {
            return;
        }

        $threadId = (int) ($fresh->thread_id ?? 0);

        $fresh->forceDelete();

        self::recount($threadId);
    }

    /**
     * The person's emails that have not left, in these mailboxes: the
     * drafts and the ones with a time, with one being sent and the
     * ones that failed, the one touched last first.
     *
     * @param list<int> $mailboxIds
     * @return MailItem[]
     */
    public static function of(int $userId, array $mailboxIds, int $limit = 50): array
    {
        return (new MailItemRepository())->unsentOf($userId, $mailboxIds, $limit);
    }

    /**
     * Has a conversation count itself again, after an email of it was
     * started, moved, sent or removed: whether it holds a draft, and
     * which email is its newest.
     */
    public static function recount(int $threadId): void
    {
        if ($threadId > 0 && method_exists(MailThreadRepository::class, 'recount')) {
            (new MailThreadRepository())->recount($threadId);
        }
    }

    // -- Files

    /**
     * How much a draft's files weigh together, in bytes.
     */
    public static function bytesOf(MailItem $draft): int
    {
        return (int) array_sum(array_map(static fn (File $file): int => (int) ($file->file_size ?? 0), $draft->files()));
    }

    /**
     * Gives a forward the files of the email it carries, as files of
     * its own, while they fit in one email. What the gate blocks is
     * not carried (Mail\Attachments). An email written here keeps its
     * files as its own rows until a visit has met its copy in the
     * mailbox, and those are copied where the mailbox cannot be asked.
     */
    private static function carryFiles(MailItem $draft, MailItem $of): void
    {
        $room = self::MOST_BYTES;

        if (!class_exists(Attachments::class) || !$of->isPlaced()) {
            foreach ($of->files() as $file) {
                $path = (string) get_attached_file((int) $file->attachment_id);

                if ($path === '' || !is_readable($path) || (int) filesize($path) > $room) {
                    continue;
                }

                $kept = self::keepFile($draft, (string) $file->file_name, (string) file_get_contents($path));
                $room -= $kept !== null ? (int) $kept->file_size : 0;
            }

            return;
        }

        foreach (Attachments::of($of) as $attachment) {
            if ($room <= 0 || ($attachment['kind'] ?? '') === 'blocked') {
                continue;
            }

            $fetched = Attachments::fetch($of, (int) $attachment['index'], $room);

            if ($fetched === null) {
                continue;
            }

            $kept = self::keepFile($draft, (string) $fetched['name'], (string) $fetched['bytes']);
            $room -= $kept !== null ? strlen((string) $fetched['bytes']) : 0;
        }
    }

    /**
     * Stores bytes as one of a draft's own files, where the files
     * system keeps every record's: under the private uploads, by a
     * name nobody can guess, shown and removed like a file the person
     * attached. Null for a kind of file WordPress does not keep, and
     * the email goes without it.
     *
     * The bytes are kept as they came. Nothing opens a picture to
     * make it smaller: the file may be a stranger's, and what is sent
     * on is what arrived. Its type is read from the bytes themselves,
     * never from what its sender called it.
     */
    public static function keepFile(MailItem $draft, string $name, string $bytes): ?File
    {
        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        if ($bytes === '' || !$draft->isDraftEmail() || $extension === '' || empty(wp_check_filetype('file.' . $extension)['ext'])) {
            return null;
        }

        UploadProtection::ensure();

        $place = static function (array $dirs): array {
            $subdir         = '/tssg-works/private/mail';
            $dirs['path']   = $dirs['basedir'] . $subdir;
            $dirs['url']    = $dirs['baseurl'] . $subdir;
            $dirs['subdir'] = $subdir;

            return $dirs;
        };

        add_filter('upload_dir', $place);
        $stored = wp_upload_bits(bin2hex(random_bytes(16)) . '.' . $extension, null, $bytes);
        remove_filter('upload_dir', $place);

        if (!empty($stored['error'])) {
            Log::debug('[Mail] a file was not kept on a draft: ' . (string) $stored['error']);

            return null;
        }

        $path = (string) $stored['file'];
        $type = (string) finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $bytes);

        $attachmentId = wp_insert_attachment([
            'post_mime_type' => $type !== '' ? $type : 'application/octet-stream',
            'post_title'     => sanitize_file_name((string) pathinfo($name, PATHINFO_FILENAME)) ?: 'attachment',
            'post_content'   => '',
            'post_status'    => 'inherit',
        ], $path);

        if (is_wp_error($attachmentId) || (int) $attachmentId <= 0) {
            wp_delete_file($path);

            return null;
        }

        $file = $draft->attachFile((int) $attachmentId);

        if (!$file instanceof File) {
            wp_delete_attachment((int) $attachmentId, true);

            return null;
        }

        return $file;
    }
}

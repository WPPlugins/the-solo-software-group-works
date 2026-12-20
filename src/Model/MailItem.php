<?php
// src/Model/MailItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Repository\MailItemRepository;

/**
 * One email in a mailbox, as Works keeps it (MAIL.md, Part 7, The
 * store, and Part 10, Drafts): who, when, the subject, a preview,
 * the attachments by name, and its words once it has been opened.
 *
 * An email that arrived is written by Mail\MailSync alone, from what
 * the mailbox's server says. An email a person writes here is a row
 * from its first keystroke: a draft, whose composing fields (who it
 * is to, the subject, the body) save themselves through the generic
 * autosave, as any record's fields do. Once it is no draft the
 * autosave takes nothing, and Mail\Outbox alone moves it on.
 *
 * Whoever may open its mailbox may read it. Only a draft is ever
 * changed, its words and its files alike, and only by the person who
 * is writing it (canActOn()).
 *
 * subject_model and subject_id name the record the email is about,
 * where it was started from one (MAIL.md, Part 11, Send Email): the
 * draft carries it to the send, whose rows in the Messages log say
 * it too. body_kept holds its words through a trim of the cache,
 * since its conversation is filed (Mail\Filing). via_ai marks a
 * draft the assistant wrote, until its writer changes what it says
 * (MAIL.md, Part 10). promotional is This is promotional, a field of
 * the draft like its subject (Mail\Promotional). separately and
 * as_business are the draft's two switches for a list (Mail\Copies):
 * each person in To gets a copy of their own, and the copies go as
 * the business. Neither is a field the autosave takes: the modal sets
 * each through its own action, which asks the writer's role first.
 */
class MailItem extends AbstractModel implements RowScoped
{
    /** Where a draft's files are kept, under the private uploads. */
    protected static string $uploadDir = 'mail';

    public const DIRECTION_IN  = 'in';
    public const DIRECTION_OUT = 'out';

    public const STATE_RECEIVED = 'received';
    public const STATE_SENT     = 'sent';

    /** Being written. Works' own until it is sent: no other mail app sees it. */
    public const STATE_DRAFT = 'draft';

    /** Waiting for its time: ten seconds for Undo, or the time it was scheduled for. */
    public const STATE_OUTGOING = 'outgoing';

    /** Held by one run of Mail\Outbox, which is handing it to the server. */
    public const STATE_SENDING = 'sending';

    /**
     * The server refused it, its sign-in or its certificate failed, or
     * four tries all went wrong: the first and the three retries of
     * Mail\Outbox::RETRY_AFTER.
     */
    public const STATE_FAILED = 'failed';

    /** No longer where the row says: deleted, or moved to a folder Works does not follow. */
    public const STATE_GONE = 'gone';

    /** What Mail\SenderJudge made of who sent it (MAIL.md, Part 12). */
    public const JUDGED_KNOWN    = 'known';
    public const JUDGED_OURS     = 'ours';
    public const JUDGED_STRANGER = 'stranger';
    public const JUDGED_BULK     = 'bulk';
    public const JUDGED_FORM     = 'form';
    public const JUDGED_JUNK     = 'junk';

    /** What the mailbox's own server said of the sender's address. */
    public const AUTH_PASS    = 'pass';
    public const AUTH_FAIL    = 'fail';
    public const AUTH_NONE    = 'none';
    public const AUTH_UNKNOWN = 'unknown';

    /** What a draft says: who it is to, its subject and its words. */
    private const COMPOSING = ['to_json', 'cc_json', 'bcc_json', 'subject', 'body_html'];

    /** The fields a draft's writer changes in the modal: what it says, and This is promotional (MAIL.md, Part 18). */
    private const EDITABLE = [...self::COMPOSING, 'promotional'];

    /** The most people one of To, Cc and Bcc keeps, each list on its own (peopleJson()). */
    public const MOST_PEOPLE = 100;

    private const NAME_LENGTH    = 100;
    private const SUBJECT_LENGTH = 255;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'thread_id'      => 'fk',
            'mailbox_id'     => 'fk',
            'folder_id'      => 'fk',
            'sender_user_id' => 'fk',
            'quoted_item_id' => 'fk',
            'subject'        => 'text',
            'body_html'      => 'email_body',
            'subject_model'  => 'text',
            'subject_id'     => 'fk',
            'body_kept'      => 'bool',
            'via_ai'         => 'bool',
            'promotional'    => 'bool',
            'separately'     => 'bool',
            'as_business'    => 'bool',
        ];
    }

    /** A draft's fields the modal saves, and nothing once it is no draft. */
    protected function editableFields(): array
    {
        return $this->isDraftEmail() ? self::EDITABLE : [];
    }

    public function fieldSaveRefusal(): ?string
    {
        return $this->isDraftEmail() ? null : 'This email is no longer a draft, so it cannot be changed.';
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /**
     * The assistant's mark comes off with the first save that changes
     * what the draft says: who it is to, the subject or the words,
     * typed in the modal or put there any other way. The save that
     * sets the mark keeps it, and a save of the draft's files, its
     * place or This is promotional leaves it alone: the words are
     * still the assistant's.
     */
    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id || (int) ($this->via_ai ?? 0) !== 1 || $this->isDirtyField('via_ai')) {
            return;
        }

        foreach (self::COMPOSING as $field) {
            if ($this->isDirtyField($field)) {
                $this->via_ai = 0;

                return;
            }
        }
    }

    /**
     * The row says what the mailbox's server holds. An email is
     * deleted in the mailbox, and the next visit marks its row gone.
     * A draft is discarded from the email it is written in
     * (Mail\Drafts::discard()), never by a list's delete.
     */
    public function deleteRefusal(): ?string
    {
        return $this->isDraftEmail()
            ? 'A draft is discarded from the email itself.'
            : 'An email is kept while its mailbox is. Delete it in the mailbox itself.';
    }

    // -- A draft's fields, as they are kept

    protected function sanitizeToJson(mixed $value): ?string
    {
        return self::peopleJson($value);
    }

    protected function sanitizeCcJson(mixed $value): ?string
    {
        return self::peopleJson($value);
    }

    protected function sanitizeBccJson(mixed $value): ?string
    {
        return self::peopleJson($value);
    }

    protected function sanitizeSubject(mixed $value): string
    {
        $subject = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $value)));

        return mb_substr($subject, 0, self::SUBJECT_LENGTH, 'UTF-8');
    }

    /**
     * A list of people as its column keeps it: each an address
     * WordPress calls valid, once, with the name beside it as plain
     * text. Null for none. It takes the JSON a page posts and the
     * list a service hands over alike.
     */
    public static function peopleJson(mixed $value): ?string
    {
        $list = is_string($value) ? json_decode($value, true) : $value;
        $kept = [];

        foreach (is_array($list) ? $list : [] as $person) {
            $address = strtolower(trim((string) (is_array($person) ? ($person['address'] ?? '') : $person)));

            if ($address === '' || isset($kept[$address]) || !is_email($address) || count($kept) >= self::MOST_PEOPLE) {
                continue;
            }

            $name = is_array($person) ? sanitize_text_field((string) ($person['name'] ?? '')) : '';

            $kept[$address] = [
                'name'    => mb_substr(str_replace(['<', '>', '"'], '', $name), 0, self::NAME_LENGTH, 'UTF-8'),
                'address' => $address,
            ];
        }

        if ($kept === []) {
            return null;
        }

        $json = wp_json_encode(array_values($kept), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($json) ? $json : null;
    }

    // -- What the row says

    public function isOutgoing(): bool
    {
        return (string) $this->direction === self::DIRECTION_OUT;
    }

    public function isGone(): bool
    {
        return (string) $this->state === self::STATE_GONE;
    }

    public function isDraftEmail(): bool
    {
        return (string) $this->state === self::STATE_DRAFT;
    }

    /** Its writer said it sells (Mail\Promotional): it leaves with the footer and one client's unsubscribe link. */
    public function isPromotional(): bool
    {
        return (int) ($this->promotional ?? 0) === 1;
    }

    /** Send separately: each person in To gets a copy of their own (Mail\Copies). */
    public function sendsSeparately(): bool
    {
        return (int) ($this->separately ?? 0) === 1;
    }

    /** A draft its writer sends as the business, through the send's confirm (Mail\Copies). */
    public function asBusiness(): bool
    {
        return (int) ($this->as_business ?? 0) === 1;
    }

    /** A new email: it answers nothing and carries nothing underneath. */
    public function isNewEmail(): bool
    {
        return (string) ($this->in_reply_to ?? '') === '' && (int) ($this->quoted_item_id ?? 0) === 0;
    }

    /** A draft the assistant wrote that its writer has not changed yet. */
    public function byAssistant(): bool
    {
        return $this->isDraftEmail() && (int) ($this->via_ai ?? 0) === 1;
    }

    /** Waiting for its time: Undo and a change of mind still reach it. */
    public function isWaiting(): bool
    {
        return (string) $this->state === self::STATE_OUTGOING;
    }

    public function hasFailed(): bool
    {
        return (string) $this->state === self::STATE_FAILED;
    }

    /** Written here and not yet sent: a draft, one waiting, one being sent, one that failed. */
    public function isUnsent(): bool
    {
        return in_array((string) $this->state, [self::STATE_DRAFT, self::STATE_OUTGOING, self::STATE_SENDING, self::STATE_FAILED], true);
    }

    /** Whether the server holds it where the row says, so its text and files can be fetched. */
    public function isPlaced(): bool
    {
        return (int) ($this->folder_id ?? 0) > 0 && (int) ($this->uid ?? 0) > 0 && !$this->isGone();
    }

    /** The state of an email that is where its row says, by the way it travelled. */
    public function placedState(): string
    {
        return $this->isOutgoing() ? self::STATE_SENT : self::STATE_RECEIVED;
    }

    /** @return list<array{name: string, address: string}> who the email was to */
    public function to(): array
    {
        return self::listOf($this->to_json);
    }

    /** @return list<array{name: string, address: string}> who was copied */
    public function cc(): array
    {
        return self::listOf($this->cc_json);
    }

    /** @return list<array{name: string, address: string}> who was copied unseen, known only for an email written here */
    public function bcc(): array
    {
        return self::listOf($this->bcc_json);
    }

    /** @return list<array{name: string, address: string}> everyone the email goes to, each address once */
    public function everyone(): array
    {
        $all = [];

        foreach (array_merge($this->to(), $this->cc(), $this->bcc()) as $person) {
            $all[strtolower((string) ($person['address'] ?? ''))] ??= $person;
        }

        unset($all['']);

        return array_values($all);
    }

    /** @return list<array{name: string, type: string, size: int}> the files it carries, by name */
    public function attachments(): array
    {
        return self::listOf($this->attachments_json);
    }

    public function displayTitle(): string
    {
        return (string) ($this->subject ?? '') !== '' ? (string) $this->subject : '(no subject)';
    }

    private static function listOf(mixed $json): array
    {
        $list = json_decode((string) ($json ?? ''), true);

        return is_array($list) ? array_values($list) : [];
    }

    // -- Who may open it

    public function mailbox(): ?Mailbox
    {
        return Mailboxes::find((int) $this->mailbox_id);
    }

    /**
     * Reading is the mailbox's own answer, for an email that arrived
     * or was sent, and nobody else's (decision 211): a record it is
     * filed on opens none of it. An email still being written is its
     * writer's alone: two people on a shared mailbox each have their
     * own drafts.
     *
     * Changing is a draft's alone, and its writer's. The autosave
     * and the file handlers both ask for edit before they write, so
     * this is what keeps a file off an email that arrived, and off
     * one that has been sent. What a person does with an email that
     * arrived (done, spam, assign) is asked of its conversation.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        $mailbox = $this->mailbox();

        if ($mailbox === null || !$mailbox->canActOn($ability === 'manage' ? 'edit' : $ability, $userId)) {
            return false;
        }

        $own = (int) ($this->sender_user_id ?? 0) === $userId;

        if ($ability === 'view') {
            return !$this->isUnsent() || $own;
        }

        return $this->isDraftEmail() && $own;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MailItemRepository::class;
    }
}

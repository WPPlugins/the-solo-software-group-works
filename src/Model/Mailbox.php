<?php
// src/Model/Mailbox.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Mail\ServerPresets;
use TSSG\Works\Repository\MailboxMemberRepository;
use TSSG\Works\Repository\MailboxRepository;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Utils\Crypt;

/**
 * A business mailbox Works signs in to (MAIL.md, Part 4). Whoever
 * connects one declares it the business's, which is why a Works
 * Admin connects, disconnects and reassigns it, whoever uses it.
 *
 * Who may open one is the row's own answer (canActOn()): a shared
 * mailbox its members and every Works Admin, a personal one its
 * holder. A Works Admin opens a personal mailbox only by taking it
 * over, which is asked for, logged and shown to its holder.
 *
 * Mail\Mailboxes is its only writer. No generic save or list action
 * reaches a row (HandlesAjaxDispatch::resolveModelClass(),
 * ListHandler): the row holds a password, and a disconnect has to
 * empty it before the row is trashed. The password is read through
 * password() and written through keepPassword(), so the column only
 * ever holds what Crypt returns.
 *
 * consumer is the key of the app that takes the mailbox's mail for
 * itself (AbstractApp::mailConsumers(), MAIL.md, Part 11, A mailbox
 * an app consumes), or empty.
 */
class Mailbox extends AbstractModel implements RowScoped
{
    public const SOURCE_HOST     = 'host';
    public const SOURCE_EXTERNAL = 'external';

    public const KIND_SHARED   = 'shared';
    public const KIND_PERSONAL = 'personal';

    /** Works adds the copy of an email a person sent to the Sent folder. */
    public const SENT_APPEND = 'append';

    /** The provider keeps that copy itself, as Gmail does, and a second would double it. */
    public const SENT_SERVER = 'server';

    /**
     * How long a Works Admin who took a personal mailbox over may
     * read it, in minutes. Reading through a mailbox takes longer
     * than the ten minutes the password is held for, and a mailbox
     * that is to stay open is reassigned.
     */
    public const TAKE_OVER_MINUTES = 60;

    /** TLS from the first byte, port 465 by custom. */
    public const SECURITY_IMPLICIT = 'implicit';

    /** A plain greeting upgraded by STARTTLS before anything is said, port 587 by custom. */
    public const SECURITY_STARTTLS = 'starttls';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ERROR  = 'error';

    /**
     * How long a mailbox whose server could not be reached is left
     * alone, in minutes. A page waits on a dead server once, and
     * automatic mail goes by the site's mailer until the rest is over.
     */
    public const REST_MINUTES = 15;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'consumer' => 'text',
        ];
    }

    // -- The password

    /** The mailbox's password as its server takes it, or '' where none is kept. */
    public function password(): string
    {
        return Crypt::decrypt((string) ($this->password ?? ''));
    }

    public function keepPassword(string $password): void
    {
        $this->password = $password === '' ? null : Crypt::encrypt($password);
    }

    public function hasPassword(): bool
    {
        return (string) ($this->password ?? '') !== '';
    }

    // -- What the row says

    /** The part of the address after the at sign, lower case. */
    public function domain(): string
    {
        return strtolower((string) substr(strrchr((string) $this->address, '@') ?: '', 1));
    }

    /** The name the server's certificate is checked against. */
    public function tlsName(): string
    {
        return (string) ($this->tls_name ?? '') !== ''
            ? (string) $this->tls_name
            : (string) $this->smtp_host;
    }

    public function isHosted(): bool
    {
        return (string) $this->source === self::SOURCE_HOST;
    }

    /** Whether Works made the mailbox at its host: host_adapter names the adapter that did. */
    public function madeByWorks(): bool
    {
        return (string) ($this->host_adapter ?? '') !== '';
    }

    public function hasError(): bool
    {
        return (string) $this->status === self::STATUS_ERROR;
    }

    /**
     * Whether the mailbox is being left alone after its server could
     * not be reached. The mark is written with the row's stamp, and
     * nothing else writes a row in error but a new mark or the send
     * that clears it, so updated_at is when the rest began.
     */
    public function isResting(): bool
    {
        if (!$this->hasError()) {
            return false;
        }

        // A mark made after this moment is still inside its rest
        $cutoff = wp_date('Y-m-d H:i:s', time() - self::REST_MINUTES * MINUTE_IN_SECONDS);

        return (string) $this->updated_at > $cutoff;
    }

    public function displayTitle(): string
    {
        return (string) $this->address;
    }

    /** What the business calls the mailbox, or '' where it was given no name. */
    public function name(): string
    {
        return trim((string) ($this->display_name ?? ''));
    }

    /**
     * Whether the mailbox is at a provider Works knows by name, as
     * one at Google is: an account of its own there, with its own
     * allowance and its own password page, whatever domain its
     * address is on. Every other mailbox is at the business's web
     * host or at a server Works knows nothing more of.
     */
    public function isAtProvider(): bool
    {
        return ServerPresets::keyOfServer((string) ($this->smtp_host ?? '')) !== null;
    }

    // -- Whose it is

    public function isPersonal(): bool
    {
        return (string) ($this->kind ?? '') === self::KIND_PERSONAL;
    }

    public function isShared(): bool
    {
        return !$this->isPersonal();
    }

    /** The holder of a personal mailbox, 0 for a shared one and for one whose holder is gone. */
    public function holderId(): int
    {
        return $this->isPersonal() ? (int) ($this->user_id ?? 0) : 0;
    }

    /** A personal mailbox nobody holds: its person left, and a Works Admin names the next. */
    public function needsHolder(): bool
    {
        return $this->isPersonal() && $this->holderId() === 0;
    }

    /** Whether Works adds what a person sent to the Sent folder, or the provider keeps its own copy. */
    public function appendsSent(): bool
    {
        return (string) ($this->sent_copy ?? self::SENT_APPEND) !== self::SENT_SERVER;
    }

    /** Whether this person took the mailbox over and the time that gave them is not up. */
    public function isTakenOverBy(int $userId): bool
    {
        if ($userId <= 0 || (int) ($this->opened_by ?? 0) !== $userId || (string) ($this->opened_at ?? '') === '') {
            return false;
        }

        $cutoff = wp_date('Y-m-d H:i:s', time() - self::TAKE_OVER_MINUTES * MINUTE_IN_SECONDS);

        return (string) $this->opened_at > $cutoff;
    }

    /**
     * When this person's take over ends, on the site's clock, or ''
     * where they hold none: what the page says beside the mailbox
     * while it is open to them.
     */
    public function takenOverUntil(int $userId): string
    {
        if (!$this->isTakenOverBy($userId)) {
            return '';
        }

        $opened = strtotime((string) $this->opened_at . ' UTC');

        return $opened === false ? '' : gmdate('Y-m-d H:i:s', $opened + self::TAKE_OVER_MINUTES * MINUTE_IN_SECONDS);
    }

    /**
     * Who may open the mailbox, past the field tier the caller has
     * checked (MAIL.md, Part 4, Who may open what). Manage is a
     * Works Admin's: connect, disconnect, members, reassign, a new
     * password, take over. Everything else is reading and writing
     * its mail: a shared mailbox's members and every Works Admin, a
     * personal mailbox's holder, and a Works Admin for as long as a
     * take over lasts. A disconnected mailbox is nobody's.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        if ($userId <= 0 || $this->isDeleted()) {
            return false;
        }

        $admin = user_can($userId, Access::CAP_ADMIN);

        if ($ability === 'manage') {
            return $admin;
        }

        if ($this->isPersonal()) {
            return $this->holderId() === $userId || ($admin && $this->isTakenOverBy($userId));
        }

        return $admin || (new MailboxMemberRepository())->isMember((int) $this->id, $userId);
    }

    // -- Deleting

    /**
     * A disconnected mailbox stays in the trash while the Messages
     * log names it, as a Library item stays while a line names it:
     * a send in the log says which mailbox it left through. The
     * refusal is the trash's, where a delete is for good; a
     * connected mailbox is disconnected, never deleted.
     */
    public function deleteRefusal(): ?string
    {
        if (!$this->isDeleted()) {
            return null;
        }

        $sends = $this->sendsNaming();
        if ($sends === 0) {
            return null;
        }

        return $this->displayTitle() . ' sent ' . $sends . ($sends === 1 ? ' email' : ' emails')
            . ' still in the Messages log, so its record is kept.';
    }

    /** The same rule where no one is asked: the daily cleanup of the trash. */
    public function forceDelete(): bool
    {
        return $this->sendsNaming() === 0 && parent::forceDelete();
    }

    private function sendsNaming(): int
    {
        return (new MessageLogRepository())->countForMailbox((int) $this->id);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MailboxRepository::class;
    }
}

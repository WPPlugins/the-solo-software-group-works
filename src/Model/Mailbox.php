<?php
// src/Model/Mailbox.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MailboxRepository;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Utils\Crypt;

/**
 * A business mailbox Works signs in to (MAIL.md, Part 4). Whoever
 * connects one declares it the business's, which is why it belongs to
 * no person and a Works Admin connects and disconnects it.
 *
 * Mail\Mailboxes is its only writer. No generic save or list action
 * reaches a row (HandlesAjaxDispatch::resolveModelClass(),
 * ListHandler): the row holds a password, and a disconnect has to
 * empty it before the row is trashed. The password is read through
 * password() and written through keepPassword(), so the column only
 * ever holds what Crypt returns.
 */
class Mailbox extends AbstractModel
{
    public const SOURCE_HOST     = 'host';
    public const SOURCE_EXTERNAL = 'external';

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

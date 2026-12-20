<?php
// src/Components/RecordSendEmail.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\MailCompose;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Mail\Bounces;

/**
 * Send Email on a record (MAIL.md, Part 11, Send Email): the button
 * in the Actions of a proposal, an invoice and a job, and the envelope
 * beside an address, a contact's and the client's own (decision 210).
 * A press opens the email modal with the record named
 * (TSSGMail.compose({record}), crm-mail.js), so the draft waits on the
 * record it was started from and the reply is filed on it. An envelope
 * starts To with the address it stands beside: a contact's names the
 * contact's client, and a client's own, a person's Email Address or a
 * business's Company Email, is that address and not the primary
 * contact's the client's email would otherwise go to.
 *
 * An envelope is drawn only while its address is there, and greyed,
 * writing nothing, while the address reads Bounced: the Bounced row
 * above it says why and offers Try again. ContactStatus::renderFor()
 * draws it again with the status rows on every save, so it follows
 * the address as they do.
 *
 * Both editions draw it, since sending is in both (Part 22). It is
 * drawn only for a person who has a mailbox they may send as
 * (MailCompose::offered()). A button is drawn only for a record that
 * is kept; an envelope on a draft client is drawn hidden in a draft
 * gate, which the save that keeps the client shows (AUTOSAVE.md).
 *
 * Usage:
 *   <x-tssg.record-send-email :record="$model" />
 *   <x-tssg.record-send-email :record="$model" variant="envelope" />
 *   <x-tssg.record-send-email :record="$contact" variant="envelope" />
 */
class RecordSendEmail extends Component
{
    public string $variant;
    public string $model = '';
    public int $id = 0;

    /** The JSON of who To starts with, or '' to leave it to the record's client. */
    public string $to = '';

    /** Whom the envelope writes to, for its label. */
    public string $whom = '';

    /** The envelope's address reads Bounced: it is drawn greyed and writes nothing. */
    public bool $bounced = false;

    /** The envelope stands on a draft client: hidden until the save that keeps it. */
    public bool $gated = false;

    public function __construct(object $record, string $variant = 'button')
    {
        $this->variant = $variant === 'envelope' ? 'envelope' : 'button';

        if ($record instanceof Contact) {
            $client  = AbstractClient::resolveById((int) ($record->client_id ?? 0));
            $address = trim((string) ($record->email ?? ''));
            $name    = trim(trim((string) ($record->first_name ?? '')) . ' ' . trim((string) ($record->last_name ?? '')));

            if ($client === null || $address === '' || $record->isDraft()) {
                return;
            }

            $record = $client;
        } elseif ($this->variant === 'envelope') {
            // A person is named as an email names them, Dana Whitfield
            // and not the list's Whitfield, Dana; a business's Company
            // Email by the business's own name
            $address = trim((string) ($record->email ?? ''));
            $person  = trim(trim((string) ($record->first_name ?? '')) . ' ' . trim((string) ($record->last_name ?? '')));
            $name    = method_exists($record, 'fullName') && $person !== ''
                ? $person
                : (method_exists($record, 'displayTitle') ? trim((string) $record->displayTitle()) : '');

            if ($address === '') {
                return;
            }
        }

        if ($this->variant === 'envelope') {
            $this->whom    = $name !== '' ? $name : $address;
            $this->to      = (string) wp_json_encode([['address' => $address, 'name' => $name]]);
            $this->bounced = Bounces::markOf($address) !== null;
        }

        $kept = !(method_exists($record, 'isDraft') && $record->isDraft());

        if ((int) ($record->id ?? 0) > 0 && ($kept || $this->variant === 'envelope')) {
            $this->model = get_class($record);
            $this->id    = (int) $record->id;
            $this->gated = !$kept;
        }
    }

    /**
     * The envelope beside a record's address as the status rows are
     * drawn again after a save (ContactStatus::renderFor()), or '' where
     * none stands: no address, a draft contact, or a person with no
     * mailbox to send as.
     */
    public static function envelopeFor(object $record): string
    {
        $envelope = new self($record, 'envelope');

        return $envelope->shouldRender()
            ? tssg_works_render_view('admin.components.record-send-email', $envelope->data())
            : '';
    }

    public function shouldRender(): bool
    {
        return $this->id > 0 && MailCompose::offered();
    }

    public function render(): string
    {
        return 'admin.components.record-send-email';
    }
}

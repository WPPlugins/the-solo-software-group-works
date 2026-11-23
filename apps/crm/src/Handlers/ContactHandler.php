<?php
// src/Handlers/ContactHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Components\ContactStatus;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Notifications\SentNotifierLog;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Service\EmailVerificationService;
use TSSG\Works\Crm\Triggers\RequestSmsOptinTrigger;
use TSSG\Works\Crm\Triggers\WelcomeClientTrigger;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Handlers\HandlesSaveSequence;

/**
 * Contact AJAX operations: autosave, add, delete, set
 * primary. Dispatches via action_type POST param.
 *
 * Every response carries recipient_state, a deliverability
 * snapshot for the client's send-notifier gating. Contact
 * edits change how the commercial client resolves its
 * outbound recipient, so the sidebar attributes must follow
 * without a reload.
 *
 * Every response carries client_draft as well: whether the client
 * is still a draft and how many contacts it has, for the notice on
 * its page that says what a draft still needs (ClientDraftNotice).
 * A contact added or saved asks the client's promotion again
 * first, because a business client's criteria read its contacts
 * (CommercialClient::draftNeeds()): a company entered by its name
 * and a contact with a phone number stayed a draft until one of
 * the company's own fields was saved, and the cleanup took it a
 * day later when none was.
 */
final class ContactHandler extends AbstractAjaxHandler
{
    use HandlesSaveSequence;

    private const MAX_CONTACTS = 10;

    protected static function nonceAction(): string
    {
        return 'tssg_contact';
    }

    protected static function actions(): array
    {
        return ['tssg_contact' => 'route'];
    }

    public static function route(): array
    {
        $actionType = self::optionalKey('action_type');

        return match ($actionType) {
            'save'        => self::save(),
            'add'         => self::add(),
            'delete'      => self::delete(),
            'set_primary' => self::setPrimary(),
            default       => throw new AjaxException('Invalid action type.'),
        };
    }

    private static function save(): array
    {
        $contactId = self::requireInt('contact_id');
        $field     = self::optionalKey('field');

        if (!$field) {
            throw new AjaxException('Missing field name.');
        }

        $contact = Contact::find($contactId);
        if (!$contact) {
            throw new AjaxException('Contact not found.', 404);
        }

        $value       = self::postedFieldValue($contact, $field);
        $emailBefore = trim((string) ($contact->email ?? ''));

        $result = self::runSaveSequence($contact, $field, $value);

        if ($field === 'email') {
            self::maybeSendVerification($contact, $emailBefore);
        }

        if ($field === 'phone' && class_exists(RequestSmsOptinTrigger::class)) {
            RequestSmsOptinTrigger::afterContactPhoneChange($contact);
        }

        // After the sends above: an email on the primary contact
        // promotes through the welcome, which must fire once.
        $state = self::clientState((int) $contact->client_id, true);

        return self::mergeWarning([
            'message'      => 'Saved.',
            'field'        => $field,
            'contact_id'   => $contactId,
            'status_html'  => ContactStatus::renderFor($contact, $field, false, (int) $contact->id),
            'sent_message' => SentNotifierLog::message(),
        ] + $state, $result);
    }

    private static function add(): array
    {
        $clientId = self::requireInt('client_id');

        $client = CommercialClient::find($clientId);
        if (!$client) {
            throw new AjaxException('Client not found.', 404);
        }

        $repo  = new ContactRepository();
        $count = $repo->countByClient($clientId);

        if ($count >= self::MAX_CONTACTS) {
            throw new AjaxException('Maximum of ' . self::MAX_CONTACTS . ' contacts reached.');
        }

        $contact = $client->addContact();

        return [
            'contact_id' => $contact->id,
            'is_primary' => $contact->isPrimary(),
            'sort_order' => $contact->sort_order,
        ] + self::clientState($clientId, true);
    }

    private static function delete(): array
    {
        $contactId = self::requireInt('contact_id');
        $clientId  = self::requireInt('client_id');

        $contact = Contact::find($contactId);
        if (!$contact) {
            throw new AjaxException('Contact not found.', 404);
        }

        // The contact's own client decides, never the one posted beside
        // it: a mismatch promoted another client's first contact and
        // left this one with none (security pass 5, R7 C8).
        if ((int) $contact->client_id !== $clientId) {
            throw new AjaxException('That contact is not this client\'s.', 400);
        }

        $wasPrimary = $contact->isPrimary();

        $repo = new ContactRepository();
        $repo->softDelete($contactId);

        $newPrimaryId = null;
        if ($wasPrimary) {
            $remaining = $repo->findByClientId($clientId);
            if (!empty($remaining)) {
                $repo->setPrimary($clientId, $remaining[0]->id);
                $newPrimaryId = $remaining[0]->id;
            }
        }

        return [
            'contact_id'  => $contactId,
            'new_primary' => $newPrimaryId,
        ] + self::clientState($clientId);
    }

    private static function setPrimary(): array
    {
        $contactId = self::requireInt('contact_id');
        $clientId  = self::requireInt('client_id');

        $contact = Contact::find($contactId);
        if (!$contact) {
            throw new AjaxException('Contact not found.', 404);
        }

        // As delete(): a mismatch cleared the other client's primary
        // and then failed, leaving it with none (R7 C8).
        if ((int) $contact->client_id !== $clientId) {
            throw new AjaxException('That contact is not this client\'s.', 400);
        }

        $repo   = new ContactRepository();
        $result = $repo->setPrimary($clientId, $contactId);

        if (!$result) {
            throw new AjaxException('Failed to set primary contact.');
        }

        return [
            'contact_id' => $contactId,
            'message'    => 'Primary contact updated.',
        ] + self::clientState($clientId);
    }

    /**
     * Auto-send a verification email when a contact's address
     * is first set or changed to a new valid one. The Unverified
     * pill offers Resend, so an initial send must actually
     * happen for that label to be honest.
     *
     * For the primary contact the welcome supersedes the bare
     * verification (it carries the verify CTA itself), so that
     * path is routed through welcomePrimaryContact() and only
     * falls back to a standalone verification when the welcome
     * cannot fire yet.
     */
    private static function maybeSendVerification(
        Contact $contact,
        string $emailBefore
    ): bool {
        $emailAfter = trim((string) ($contact->email ?? ''));

        if ($emailAfter === '' || $emailAfter === $emailBefore) {
            return false;
        }

        if (!is_email($emailAfter) || !empty($contact->email_verified_at)) {
            return false;
        }

        $client = CommercialClient::find((int) $contact->client_id);
        if (!$client) {
            return false;
        }

        if ($contact->isPrimary() && self::welcomePrimaryContact($client)) {
            return true;
        }

        return EmailVerificationService::generateAndSend($contact, $client);
    }

    /**
     * Deliver the company welcome to a newly reachable primary
     * contact, returning whether it was handled.
     *
     * An active client missed the promotion-time send, so the
     * welcome is dispatched directly. A still-draft client is
     * promoted first so the welcome fires once through the standard
     * promotion hook, now with the contact email in place. Either
     * path carries the verification block, so no separate
     * verification is sent.
     *
     * Returns false only when the client is a draft that does not
     * yet meet its promotion criteria (e.g. no company name): the
     * caller then sends a standalone verification, and the welcome
     * fires later when the client promotes with this address set.
     */
    private static function welcomePrimaryContact(CommercialClient $client): bool
    {
        if (!$client->isDraft()) {
            WelcomeClientTrigger::handle($client);
            return true;
        }

        return $client->promoteIfReady();
    }

    /**
     * What the client's page keeps in step after a contact changed:
     * recipient_state, the deliverability snapshot for the
     * send-notifier gating, and client_draft, whether the client is
     * still a draft and how many contacts it has. Both are null when
     * the client cannot resolve.
     *
     * $settle asks the client's promotion again before either is
     * read, for the two actions that can complete a draft: a contact
     * added and a contact saved.
     *
     * @return array{recipient_state: ?array, client_draft: ?array{draft: bool, contacts: int}}
     */
    private static function clientState(int $clientId, bool $settle = false): array
    {
        $client = CommercialClient::find($clientId);

        if (!$client) {
            return ['recipient_state' => null, 'client_draft' => null];
        }

        if ($settle) {
            $client->promoteIfReady();
        }

        return [
            'recipient_state' => $client->recipientState(),
            'client_draft'    => [
                'draft'    => $client->isDraft(),
                'contacts' => $client->contactCount(),
            ],
        ];
    }
}

<?php
// src/Handlers/MailComposeHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Components\MailCompose;
use TSSG\Works\Contracts\SendAudience;
use TSSG\Works\Mail\Copies;
use TSSG\Works\Mail\Drafts;
use TSSG\Works\Mail\Filing;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\Outbox;
use TSSG\Works\Mail\Parties;
use TSSG\Works\Mail\SavedReplies;
use TSSG\Works\Mail\Transports\SendResult;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\File;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Repository\MailItemRepository;
use TSSG\Works\Sending\Sends;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Utils\FormatUtils;

/**
 * The email a person is writing (MAIL.md, Part 10, The email modal
 * and Drafts): start one, answer or forward one, change who it
 * leaves as, send it, think better of it, discard it. Each action is
 * one question of Mail\Drafts or Mail\Outbox, and each answers the
 * email as it then stands, so the modal draws what the row says. The
 * modal's own body, the lines under To and the To search are asked
 * here too (draftForm(), draftLines(), search()).
 *
 * What a person types is not saved here. A draft's To, Cc, Bcc,
 * subject and words save themselves through the generic autosave
 * (ModelSaveHandler), and its files through the upload handlers,
 * which ask the draft's own row first (MailItem::canActOn()).
 *
 * The door is the field tier: whoever holds a mailbox may write as
 * it. Past the door every action asks the row. A new email asks the
 * mailbox it is written as, an answer or a forward the email it
 * starts from, and everything else that the email is the person's
 * own, which nobody else's draft ever is, on a shared mailbox too.
 * An email that is missing is refused in the words somebody else's
 * gets, so ids cannot be probed.
 *
 * A list is asked more (Mail\Copies, decision 179): the Client
 * picker (clients()), Send separately (draftSeparately()) and The
 * business under Change (draftFrom() with mailbox 0, then business())
 * are each refused to a person whose role does not send to a list,
 * a draft that asks for either as it starts included.
 *
 * Both editions keep it and no license holds it: sending is free
 * (Part 22).
 */
final class MailComposeHandler extends AbstractAjaxHandler
{
    private const NOT_YOURS = 'You do not have permission to do that.';

    /** How many people the To search answers at once. */
    private const MOST_FOUND = 10;

    /** What a person the To search finds is, as the row says it. */
    private const KIND_WORDS = [
        Parties::KIND_CLIENT => 'client',
        Parties::KIND_VENDOR => 'vendor',
        Parties::KIND_TEAM   => 'team',
        Parties::KIND_PERSON => 'address book',
    ];

    protected static function nonceAction(): string
    {
        return 'tssg_mail_compose';
    }

    protected static function actions(): array
    {
        return [
            'tssg_mail_draft_new'        => 'draftNew',
            'tssg_mail_draft_reply'      => 'draftReply',
            'tssg_mail_draft_forward'    => 'draftForward',
            'tssg_mail_draft_from'       => 'draftFrom',
            'tssg_mail_draft_quote'      => 'draftQuote',
            'tssg_mail_draft_separately' => 'draftSeparately',
            'tssg_mail_clients'          => 'clients',
            'tssg_mail_business'         => 'business',
            'tssg_mail_send'             => 'send',
            'tssg_mail_undo'             => 'undo',
            'tssg_mail_send_due'         => 'sendDue',
            'tssg_mail_discard'          => 'discard',
            'tssg_mail_retry'            => 'retry',
            'tssg_mail_draft_form'       => 'draftForm',
            'tssg_mail_draft_lines'      => 'draftLines',
            'tssg_mail_people'           => 'search',
            'tssg_mail_replies'          => 'replies',
            'tssg_mail_reply_insert'     => 'replyInsert',
        ];
    }

    // -- The modal

    /**
     * POST: id, an email the person wrote, in whatever state; or none,
     * for a new email that has no row yet, written as mailbox_id or
     * the first mailbox the person sends from, with what the page asks
     * it to start with: to (a list of name and address), subject, and
     * the two switches of a list, separately and business, for a
     * person whose role sends to one (Mail\Copies). Answers the
     * modal's body (MailCompose::form()) and the email as it stands.
     */
    public static function draftForm(): array
    {
        $userId = get_current_user_id();

        if (self::optionalInt('id') > 0) {
            $item = self::own();

            return ['html' => MailCompose::form($item, $userId)] + self::answer($item);
        }

        // Send Email on a record opens the draft the person already
        // started there, else a new one to the record's client.
        $record = self::record();

        if ($record !== null) {
            $waiting = (new MailItemRepository())->recordDraft($userId, get_class($record), (int) $record->id);

            if ($waiting !== null) {
                return ['html' => MailCompose::form($waiting, $userId)] + self::answer($waiting);
            }
        }

        $with = ['to' => self::people('to') ?: self::addressOf(self::party()) ?: self::clientOf($record), 'subject' => self::optionalString('subject')];

        if (Copies::allowed($userId)) {
            $with += ['separately' => self::optionalBool('separately'), 'as_business' => self::optionalBool('business')];
        }

        return ['html' => MailCompose::form(null, $userId, self::from(), $with), 'email' => null];
    }

    /**
     * POST: id. What the modal draws again as the email changes: the
     * lines under To (who on it has bounced, anyone the person may not
     * send it to), the weight of its files and whether it is empty.
     * The modal asks each time who it is to, or its files, change, and
     * before Discard.
     */
    public static function draftLines(): array
    {
        return MailCompose::lines(self::own());
    }

    /**
     * POST: term. Who the person may write to, for To, Cc and Bcc
     * (MAIL.md, Part 19): Mail\Parties::search() holds back a client
     * from a Servicer and an app's records from whoever was not given
     * the app.
     *
     * @return array{people: list<array{name: string, address: string, kind: string, label: string}>}
     */
    public static function search(): array
    {
        $people = [];

        foreach (Parties::search(self::optionalString('term'), self::MOST_FOUND, get_current_user_id()) as $party) {
            $name     = (string) $party['name'];
            $address  = (string) $party['address'];
            $people[] = [
                'name'    => $name,
                'address' => $address,
                'kind'    => (string) $party['kind'],
                'label'   => ($name !== '' ? $name . ' <' . $address . '>' : $address) . ', ' . (self::KIND_WORDS[$party['kind']] ?? ''),
            ];
        }

        return ['people' => $people];
    }

    // -- Starting one

    /**
     * POST: mailbox_id, the mailbox it is written as, or none for
     * the first the person may send from; and whatever was typed
     * first: to, cc, bcc (lists of name and address), subject,
     * body_html, promotional where This is promotional was the first
     * thing touched, and separately and as_business where the email
     * was to go as copies or as the business before it had a row. The
     * modal asks on the first keystroke, and from then on the draft's
     * fields save themselves.
     */
    public static function draftNew(): array
    {
        $userId = get_current_user_id();
        $with   = array_filter([
            'to'          => self::people('to'),
            'cc'          => self::people('cc'),
            'bcc'         => self::people('bcc'),
            'subject'     => self::optionalString('subject'),
            'body_html'   => self::optionalHtml('body_html'),
            'promotional' => self::optionalBool('promotional'),
            'separately'  => self::optionalBool('separately'),
            'as_business' => self::optionalBool('as_business'),
        ], static fn ($value): bool => $value !== '' && $value !== [] && $value !== false);

        if ((isset($with['separately']) || isset($with['as_business'])) && !Copies::allowed($userId)) {
            throw new AjaxException('Your role sends one email to everyone in To.', 403);
        }

        return self::answer(Drafts::start($userId, self::from(), $with, self::record()));
    }

    /**
     * POST: item_id, the email answered; all, for Reply all. The
     * answer is written as the mailbox that email is in. Asked twice,
     * the draft there is comes back as it stands.
     */
    public static function draftReply(): array
    {
        return self::answer(Drafts::reply(get_current_user_id(), self::earlier(), self::optionalBool('all')));
    }

    /** POST: item_id, the email forwarded. Its files become the draft's own. */
    public static function draftForward(): array
    {
        return self::answer(Drafts::forward(get_current_user_id(), self::earlier()));
    }

    // -- Saved replies (Mail\SavedReplies)

    /** The saved replies Insert lists, by title. */
    public static function replies(): array
    {
        return ['replies' => SavedReplies::listed()];
    }

    /**
     * POST: id, message_id. A saved reply put in the draft, filled for
     * the person it goes to, and the draft as the modal draws it again.
     */
    public static function replyInsert(): array
    {
        $draft   = self::draft();
        $refusal = SavedReplies::insert($draft, self::optionalInt('message_id'));

        if ($refusal !== null) {
            throw new AjaxException($refusal, 409);
        }

        return self::answer(MailItem::find((int) $draft->id) ?? $draft);
    }

    // -- A draft's switches

    /**
     * POST: id, mailbox_id. The draft leaves as another mailbox the
     * person may send from, or, at 0, as the business: each person in
     * To a copy of their own from the automatic mailbox, through the
     * send's confirm (Mail\Copies, decision 178), for a new email of a
     * person whose role sends to a list.
     */
    public static function draftFrom(): array
    {
        $draft = self::draft();

        if (self::requireInt('mailbox_id') === 0) {
            if (!Copies::allowed(get_current_user_id())) {
                throw new AjaxException('Your role does not send as the business. Choose a mailbox under Change.', 403);
            }

            if (!Drafts::asBusiness($draft)) {
                throw new AjaxException('An answer or a forward leaves from its mailbox. Choose a mailbox under Change.');
            }

            return self::answer($draft);
        }

        if (!Drafts::sendFrom($draft, self::mailbox('mailbox_id'))) {
            throw new AjaxException('The mailbox could not be changed. Try again.', 500);
        }

        return self::answer($draft);
    }

    /**
     * POST: id, on. Send separately (Mail\Copies, decision 177): each
     * person in To gets a copy of their own. Turning it on is for a
     * person whose role sends to a list; anyone may turn it off, but
     * on an email sent as the business, which is always copies.
     */
    public static function draftSeparately(): array
    {
        $draft = self::draft();
        $on    = self::optionalBool('on');

        if ($on && !Copies::allowed(get_current_user_id())) {
            throw new AjaxException('Your role sends one email to everyone in To.', 403);
        }

        if (!Drafts::separately($draft, $on)) {
            throw new AjaxException($draft->asBusiness()
                ? 'Sent as the business, each person always gets their own copy.'
                : 'Only a new email is sent separately.');
        }

        return self::answer($draft);
    }

    /** POST: id, on. Whether the earlier email rides under this answer (decision 97). */
    public static function draftQuote(): array
    {
        $draft = self::draft();

        if (!Drafts::quoteEarlier($draft, self::optionalBool('on'))) {
            throw new AjaxException('The earlier email is no longer there to add.');
        }

        return self::answer($draft);
    }

    // -- A list (Mail\Copies)

    /**
     * POST: to, who To holds now (a list of name and address); ids,
     * the clients picked in the Client picker, or all with filters for
     * every client they match, less the ones unticked since (except);
     * marketing, whether the picker's This is a marketing email was
     * on. To as it now stands, with the clients picked after the people
     * it held, each at the address a send to them uses, and the
     * sentence that says who was left off and why (Copies::add()).
     * Every client is read as the picker listed them (SendKind::
     * picker()), and held to the marketing opt-out where the email is
     * marketing, whether it leaves from a mailbox or as the business
     * (decision 189). It changes no row: the modal puts the list in
     * To, which saves itself.
     *
     * @return array{to: list<array{name: string, address: string}>, added: int, said: string}
     */
    public static function clients(): array
    {
        $audience  = self::clientsList();
        $marketing = self::optionalBool('marketing');
        $kind      = (string) Sends::kind(Copies::KIND);
        $picker    = $kind::picker(null, $kind::options(null, ['marketing' => $marketing]));
        $posted    = self::optionalJson('filters');
        $ids       = self::optionalBool('all')
            ? array_values(array_diff(
                $audience->idsFor(
                    Sends::narrowed($audience, is_array($posted) ? $posted : [], (bool) $picker['emailed'], $marketing),
                    SendHandler::MOST
                ),
                self::optionalIds('except')
            ))
            : array_slice(self::optionalIds('ids'), 0, SendHandler::MOST);

        return Copies::add($ids, self::people('to'), $marketing);
    }

    /**
     * POST: id. Next, on a draft sent as the business: the clients
     * its To names, by the ids the send's confirm takes, or the
     * sentence that says why it cannot go on (Copies::
     * businessRefusal()). The send itself is the send's (mail.bulk),
     * which takes its words from the draft and discards it once the
     * copies are queued.
     *
     * @return array{kind: string, ids: list<int>, email: array<string, mixed>}
     */
    public static function business(): array
    {
        $draft = self::draft();

        if (!$draft->asBusiness()) {
            throw new AjaxException('This email leaves from its mailbox. Press Send.');
        }

        if ($draft->to() === []) {
            throw new AjaxException('Add who this email is to.');
        }

        $refusal = Copies::businessRefusal($draft);

        if ($refusal !== null) {
            throw new AjaxException($refusal);
        }

        $ids = Copies::clientsIn($draft);

        return ['kind' => Copies::KIND, 'ids' => is_array($ids) ? $ids : []] + self::answer($draft);
    }

    /** The clients list, for a person whose role sends to one (Copies::allowed()). */
    private static function clientsList(): SendAudience
    {
        $audience = Copies::allowed(get_current_user_id()) ? Copies::audience() : null;

        if ($audience === null) {
            throw new AjaxException('Your role does not pick from the clients list.', 403);
        }

        return $audience;
    }

    // -- Sending

    /**
     * POST: id; send_after, a time on the site's clock, for Schedule.
     * The email waits ten seconds, or until that time, and Undo takes
     * it back meanwhile. A draft that cannot leave is answered with
     * the sentence that says why.
     */
    public static function send(): array
    {
        $draft  = self::draft();
        $when   = trim(self::optionalString('send_after'));
        $reason = Outbox::queue($draft, $when !== '' ? $when : null);

        if ($reason !== null) {
            throw new AjaxException($reason);
        }

        return ['undo_seconds' => Outbox::UNDO_SECONDS, 'scheduled' => $when !== ''] + self::answer($draft);
    }

    /**
     * POST: id. Undo, or a change of mind about an email given a
     * time: it is a draft again. Too late is an answer and no error,
     * and the email is answered as it stands.
     */
    public static function undo(): array
    {
        $item   = self::own();
        $undone = Outbox::undo($item);

        return [
            'undone'  => $undone,
            'message' => $undone ? '' : 'This email has already left.',
        ] + self::answer($item);
    }

    /**
     * POST: id; leaving, where the page is closing. The modal asks
     * when an email's ten seconds are up, and the page as a person
     * leaves sooner: nobody is left to press Undo, so the email goes
     * now (Outbox::hasten()). Whatever the scheduler would do a
     * minute later happens here instead, once.
     */
    public static function sendDue(): array
    {
        $item = self::own();

        if (self::optionalBool('leaving') && Outbox::hasten($item)) {
            $item = MailItem::find((int) $item->id) ?? $item;
        }

        return self::sent($item, Outbox::sendDue($item));
    }

    /** POST: id. A failed email is tried again, now. */
    public static function retry(): array
    {
        $item = self::own();

        if (!Outbox::retry($item)) {
            throw new AjaxException('This email is not waiting to be tried again.');
        }

        $item = MailItem::find((int) $item->id) ?? $item;

        return self::sent($item, Outbox::sendDue($item));
    }

    /**
     * POST: id. Removes a draft and its files. An email that waits
     * for its time is taken back first, and one that failed goes as
     * a draft does. The page asks before it posts, unless the draft
     * is empty (answer(), empty).
     */
    public static function discard(): array
    {
        $item = self::own();

        Drafts::discard($item);

        if (MailItem::find((int) $item->id) !== null) {
            throw new AjaxException('This email has already left.');
        }

        return ['discarded' => true];
    }

    // -- Who and what the request names

    /** The person's own email the request names, in whatever state it is. */
    private static function own(): MailItem
    {
        $item = MailItem::find(self::requireInt('id'));

        if (!$item instanceof MailItem
            || (int) ($item->sender_user_id ?? 0) !== get_current_user_id()
            || !Access::canActOn($item, 'view')
        ) {
            throw new AjaxException(self::NOT_YOURS, 403);
        }

        return $item;
    }

    /** The person's own draft the request names. */
    private static function draft(): MailItem
    {
        $item = self::own();

        if (!$item->isDraftEmail()) {
            throw new AjaxException('This email is no longer a draft.');
        }

        if (!Access::canActOn($item, 'edit')) {
            throw new AjaxException(self::NOT_YOURS, 403);
        }

        return $item;
    }

    /**
     * The email an answer or a forward starts from: one that arrived
     * or was sent, which the person may read, in a mailbox they may
     * send from.
     */
    private static function earlier(): MailItem
    {
        $item    = MailItem::find(self::requireInt('item_id'));
        $mailbox = $item instanceof MailItem && !$item->isUnsent() ? $item->mailbox() : null;

        if ($mailbox === null || !Access::canActOn($item, 'view') || !Access::canActOn($mailbox, 'edit')) {
            throw new AjaxException(self::NOT_YOURS, 403);
        }

        return $item;
    }

    /**
     * The record a new email is about (record_model, record_id) and
     * the party it is to (party_model, party_id), where the request
     * names them (TSSGMail.compose({party, record})): one the person
     * may open, by its app, its tier and its row, and a record of a
     * type mail can be about (Mail\Filing::records()). One the person
     * may not open is passed over, as if none were named.
     */
    private static function record(): ?AbstractModel
    {
        return self::named(self::optionalString('record_model'), self::optionalInt('record_id'), true);
    }

    private static function party(): ?AbstractModel
    {
        return self::named(self::optionalString('party_model'), self::optionalInt('party_id'), false);
    }

    private static function named(string $model, int $id, bool $aboutOnly): ?AbstractModel
    {
        $record = $model !== '' && $id > 0 ? Filing::recordOf($model, $id) : null;
        $class  = $record !== null ? get_class($record) : '';

        if ($record === null || ($aboutOnly && Filing::typeLabel($record) === '') || !Apps::holds($class)
            || !current_user_can(Access::capabilityForModel($class)) || !Access::canActOn($record, 'view')
        ) {
            return null;
        }

        return $record;
    }

    /**
     * Who an email about a record starts to: the record's client, at
     * the address a notifier would use for them, or nobody.
     *
     * @return list<array{name: string, address: string}>
     */
    private static function clientOf(?AbstractModel $record): array
    {
        return self::addressOf($record !== null ? Filing::clientRecord($record) : null);
    }

    /**
     * Who an email to a party starts to: the party, at the address a
     * notifier would use for them, or nobody.
     *
     * @return list<array{name: string, address: string}>
     */
    private static function addressOf(?AbstractModel $party): array
    {
        $address = $party !== null ? (string) NotificationService::resolveEmail($party) : '';

        return $address !== '' && is_email($address) ? [['name' => $party->displayTitle(), 'address' => $address]] : [];
    }

    /** A connected mailbox the request names, which the person may send from. */
    private static function mailbox(string $key): Mailbox
    {
        $mailbox = Mailboxes::find(self::requireInt($key));

        if ($mailbox === null || !Access::canActOn($mailbox, 'edit')) {
            throw new AjaxException('That mailbox is not one you send from.', 403);
        }

        return $mailbox;
    }

    /** The mailbox a new email is written as: the one named, or the first the person may send from. */
    private static function from(): Mailbox
    {
        if (self::optionalInt('mailbox_id') > 0) {
            return self::mailbox('mailbox_id');
        }

        $open = Mailboxes::openTo(get_current_user_id());

        if ($open === []) {
            throw new AjaxException('There is no mailbox for you to send from yet.', 403);
        }

        return $open[0];
    }

    /**
     * People as the request lists them: name and address, each read
     * as text. The draft's own field keeps the ones that are real
     * addresses (MailItem::peopleJson()).
     *
     * @return list<mixed>
     */
    private static function people(string $key): array
    {
        $people = self::optionalJson($key);

        if ($people === null) {
            throw new AjaxException('Who this email is to did not arrive whole. Try again.');
        }

        return array_values($people);
    }

    // -- What is answered

    /**
     * The email as it now stands (describe()), under the key every
     * action answers it by.
     *
     * @return array{email: array<string, mixed>}
     */
    private static function answer(MailItem $item): array
    {
        return ['email' => self::describe(MailItem::find((int) $item->id) ?? $item)];
    }

    /**
     * What a try made of an email, with the sentence a person reads.
     * No try (it is not yet time, or another request has the email)
     * says nothing: the email is answered as it stands, and the page
     * reads its state.
     *
     * @return array<string, mixed>
     */
    private static function sent(MailItem $item, ?SendResult $result): array
    {
        $after = MailItem::find((int) $item->id) ?? $item;
        $state = (string) $after->state;
        $words = trim((string) ($after->error_message ?? ''));

        $message = match (true) {
            $state === MailItem::STATE_SENT && $words !== '' => 'Sent. ' . $words,
            $state === MailItem::STATE_SENT                  => 'Sent.',
            $state === MailItem::STATE_FAILED                => trim('This email could not be sent. ' . $words),
            $result !== null                                 => 'The mail server did not take this email. Works will try again in a moment.',
            default                                          => '',
        };

        return [
            'sent'    => $state === MailItem::STATE_SENT,
            'failed'  => $state === MailItem::STATE_FAILED,
            'message' => $message,
        ] + self::answer($after);
    }

    /**
     * An email written here as the modal holds it: where it stands,
     * who it leaves as and goes to, its words as its writer left
     * them, its files, and what the earlier email does. kind is
     * reply, forward or new. quotes says the earlier email rides
     * underneath, and can_quote that the switch has something to
     * switch. empty is a draft Discard removes without asking.
     * separately and as_business are its two switches for a list, and
     * copies how many emails it leaves as when each person in To gets
     * their own (Mail\Copies), else 0.
     *
     * @return array<string, mixed>
     */
    public static function describe(MailItem $item): array
    {
        $answers = (string) ($item->in_reply_to ?? '') !== '';
        $quotes  = (int) ($item->quoted_item_id ?? 0) > 0;
        $when    = (string) ($item->send_after ?? '');

        return [
            'id'          => (int) $item->id,
            'state'       => (string) $item->state,
            'mailbox_id'  => (int) $item->mailbox_id,
            'from'        => (string) ($item->from_address ?? ''),
            'to'          => $item->to(),
            'cc'          => $item->cc(),
            'bcc'         => $item->bcc(),
            'subject'     => (string) ($item->subject ?? ''),
            'body_html'   => (string) ($item->body_html ?? ''),
            'thread_id'   => (int) ($item->thread_id ?? 0),
            'kind'        => match (true) {
                $answers => 'reply',
                $quotes  => 'forward',
                default  => 'new',
            },
            'quotes'      => $quotes,
            'can_quote'   => $answers && ($quotes || Drafts::answered($item) !== null),
            'separately'  => $item->sendsSeparately(),
            'as_business' => $item->asBusiness(),
            'copies'      => Copies::apart($item) ? count($item->to()) : 0,
            'empty'       => $item->isDraftEmail() && Drafts::isEmpty($item),
            'send_after'  => $when,
            'when'        => $when !== '' ? FormatUtils::date($when, 'M j, Y') . ' at ' . FormatUtils::date($when, 'g:i A') : '',
            'error'       => (string) ($item->error_message ?? ''),
            'bytes'       => Drafts::bytesOf($item),
            'most_bytes'  => Drafts::MOST_BYTES,
            'files'       => array_map(static fn (File $file): array => [
                'id'   => (int) $file->id,
                'name' => (string) $file->file_name,
                'type' => (string) ($file->file_type ?? ''),
                'size' => (int) ($file->file_size ?? 0),
            ], $item->files()),
        ];
    }
}

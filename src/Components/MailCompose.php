<?php
// src/Components/MailCompose.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Mail\Bounces;
use TSSG\Works\Mail\Copies;
use TSSG\Works\Mail\Drafts;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\Outbox;
use TSSG\Works\Mail\Promotional;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Sending\SendContent;
use TSSG\Works\Sending\Sends;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Utils\FormatUtils;

/**
 * The email modal (MAIL.md, Part 10, The email modal and Drafts): the
 * window an email is written in, opened by TSSGMail.compose() from
 * any Works page.
 *
 * The admin layout draws it once, as one docked sheet
 * (x-tssg.sheet dock): a sheet that slides up on a phone, and at a
 * desk a panel at the bottom right with no scrim, so the record
 * behind it stays in reach. The sheet is drawn empty. Its body is
 * the email it is opened on, answered by MailComposeHandler as the
 * modal opens (form()), so a page carries no email it was not asked
 * for and the body always says what the row says.
 *
 * It is drawn only for a person who may send: someone with a
 * mailbox they may write as that can send (sendable()). Both
 * editions keep it (Part 22). Nothing it draws names a paid class:
 * the To search is Mail\Parties, which both editions keep, and the
 * earlier email under an answer is added by Mail\Outbox as it
 * leaves, where the build reads mailboxes at all.
 *
 * Usage, once, in the admin layout:
 *   <x-tssg.mail-compose />
 */
class MailCompose extends Component
{
    /** The sheet's id, which mail-compose.js opens and fills. */
    public const SHEET_ID = 'tssg-mail-compose';

    /** Where the To search asks (MailComposeHandler::people()). */
    public const SEARCH_ACTION = 'tssg_mail_people';

    /** What sending one email from a mailbox of one's own means. */
    private const MAILBOX_NOTE = 'One email from this mailbox. It sits in its Sent, and a reply comes back to it.';

    /**
     * The line under This is promotional (MAIL.md, decision 183). For a
     * person who may send to a list it follows the email (promoteLine()):
     * what the switch adds to one email, or to each copy; the way to
     * Send separately while two people are in To and the switch is off;
     * and, with the copies apart and the switch off, a quiet question.
     * PROMOTE_PLAIN is the line of a person who sends one email at a time.
     */
    private const PROMOTE_PLAIN = 'Adds your postal address and an unsubscribe link. It goes to one client at a time.';
    private const PROMOTE_ONE   = 'Adds your postal address and an unsubscribe link.';
    private const PROMOTE_EACH  = 'Adds your postal address and an unsubscribe link to each copy.';
    private const PROMOTE_MANY  = 'A promotional email goes to one client at a time. With more than one person in To, turn on Send separately above, so each gets their own copy.';
    private const PROMOTE_APART = 'Selling something? Turn this on to add the unsubscribe line.';

    /**
     * What sending a new email as the business means (Mail\Copies,
     * decisions 178 and 189): the opt-out holds only where the email is
     * marked This is promotional, as it does from a mailbox.
     */
    private const BUSINESS_NOTE = 'Each client in To gets their own copy from the business\'s automatic mailbox. A promotional email leaves out whoever opted out of marketing email.';

    /**
     * For a person who may send as a mailbox, and for one who may send
     * as the business (Sends::offered()), whose send writes its email
     * in this window with no mailbox of their own.
     */
    public function shouldRender(): bool
    {
        return self::offered() || Sends::offered();
    }

    public function sheetId(): string
    {
        return self::SHEET_ID;
    }

    public function undoSeconds(): int
    {
        return Outbox::UNDO_SECONDS;
    }

    public function render(): string
    {
        return 'admin.components.mail-compose';
    }

    // -- Who it is for

    /** Whether the person signed in may send, so the modal is drawn and its scripts loaded. */
    public static function offered(?int $userId = null): bool
    {
        return self::sendable($userId ?? get_current_user_id()) !== [];
    }

    /**
     * The mailboxes a person may write as that can send, as Change
     * lists them: their own work email first, then the shared ones
     * they are on (Mailboxes::openTo()). One without a password or a
     * server to send through is left out: nothing written as it
     * could leave.
     *
     * @return list<Mailbox>
     */
    public static function sendable(int $userId): array
    {
        return array_values(array_filter(
            Mailboxes::openTo($userId),
            static fn (Mailbox $mailbox): bool => $mailbox->hasPassword() && (string) ($mailbox->smtp_host ?? '') !== ''
        ));
    }

    // -- The body, fetched as the modal opens

    /**
     * The modal's body for an email written here, in whatever state
     * it is, or for a new email that has no row yet ($draft null),
     * written as $from or as the first mailbox the person sends from.
     * A new email has its row from the first keystroke on, so what
     * a page asks it to start with ($with: to, subject) is drawn in
     * its fields and kept only once the person writes.
     *
     * @param array{to?: mixed, subject?: string} $with
     */
    public static function form(?MailItem $draft, int $userId, ?Mailbox $from = null, array $with = []): string
    {
        return (string) tssg_works_render_view('admin.modules.mail.mail-compose-form', self::formData($draft, $userId, $from, $with));
    }

    /**
     * The modal's body in a send's mode (MAIL.md, Part 25): the email
     * step of a send from a record or a list, filled in by the kind,
     * with no draft row. It reads "Sending as the business", over the
     * address the business's email leaves from; Change is
     * offered only where the send has one recipient ($single) and the
     * build reads mailboxes, and lists the mailboxes the person may
     * send as, the business first. A list is always sent as the
     * business, each person a copy of their own.
     *
     * @param array{kind: string, subject_model: string, subject_id: int, options: array} $target
     */
    public static function sendForm(array $target, SendContent $content, ?object $one, bool $single, int $userId): string
    {
        $mailboxId = (int) ($content->mailboxId ?? 0);
        $choices   = [];
        $picked    = null;

        if ($single && Access::available(Access::FEATURE_MAIL)) {
            foreach (self::sendable($userId) as $box) {
                if ((int) $box->id === $mailboxId) {
                    $picked = $box;
                }

                $choices[] = [
                    'value'   => (string) $box->id,
                    'label'   => $box->name() !== '' ? $box->name() : (string) $box->address,
                    'note'    => $box->name() !== '' ? (string) $box->address : Mailboxes::whose($box),
                    'checked' => (int) $box->id === $mailboxId,
                    'inputId' => 'tssg-send-from-' . $box->id,
                ];
            }
        }

        // The email is drawn as sent from a mailbox only where Change
        // lists it, and as the business otherwise, so a kept id draws
        // no name or address of a mailbox the person may not send as
        // (SECURITY.md, SEC-152)
        $mailboxId = $picked instanceof Mailbox ? $mailboxId : 0;

        if ($choices !== []) {
            array_unshift($choices, [
                'value'   => '0',
                'label'   => 'The business',
                'note'    => 'Sent as automatic mail: logged, and held to who has opted out.',
                'checked' => $mailboxId === 0,
                'inputId' => 'tssg-send-from-0',
            ]);
        }

        $name    = $one !== null && method_exists($one, 'recipientName') ? (string) $one->recipientName() : '';
        $address = $one !== null ? (string) NotificationService::resolveEmail($one) : '';

        // Sent as the business, an email leaves through the automatic
        // mailbox, or by this website's own mailer where there is none
        $business     = (string) (Mailboxes::automatic()?->address ?? '') ?: EmailService::mailerFrom();
        $businessNote = $single
            ? self::businessNote()
            : 'Each person gets a copy of their own, with their own details, from the business\'s automatic mailbox.';

        return (string) tssg_works_render_view('admin.modules.mail.mail-compose-send', [
            'target'       => $target,
            'item'         => (object) ['body_html' => $content->bodyHtml],
            'tags'         => MergeTags::all(),
            'subject'      => $content->subject,
            'to'           => $one === null ? '' : ($address !== '' ? $name . ' <' . $address . '>' : $name),
            'fromNote'     => $picked instanceof Mailbox ? self::MAILBOX_NOTE : $businessNote,
            'businessNote' => $businessNote,
            'mailboxNote'  => self::MAILBOX_NOTE,
            'choices'      => $choices,
            'mailboxId'    => $mailboxId,
            'fromWho'      => $picked instanceof Mailbox ? ($picked->name() !== '' ? $picked->name() : (string) $picked->address) : 'The business',
            'fromAddress'  => $picked instanceof Mailbox ? ($picked->name() !== '' ? (string) $picked->address : '') : $business,
            'business'     => $business,
            'kept'         => false,
        ]);
    }

    /**
     * What sending one email as the business means: it leaves from the
     * automatic mailbox, and a reply comes to the address its Reply-To
     * names, the main mailbox's where one is named. Until 3.1.1 it
     * said the main one on a site that had none.
     */
    private static function businessNote(): string
    {
        $reply = EmailService::replyAddress();

        if ($reply === '') {
            return 'It leaves from the business\'s automatic mailbox.';
        }

        return 'It leaves from the business\'s automatic mailbox, and a reply comes to '
            . (Mailboxes::main() !== null ? 'the main mailbox, ' : '') . $reply . '.';
    }

    /**
     * What the modal draws again as the email changes: the lines under
     * To (an address on it whose mail has bounced, Part 8, a client on
     * it who opted out of marketing email, Part 18, and why it may not
     * be sent as it stands: anyone on it the writer may not send to,
     * Drafts::writeRefusal(), copies or a send as the business that
     * may not go as they stand, Mail\Copies, or a promotional email
     * that may not go as one, Mail\Promotional), whether This is
     * promotional is offered, the weight of its files, and whether it
     * is empty, so Discard knows whether to ask.
     *
     * @return array{bounced: list<string>, opted_out: list<string>, refusal: string, promotable: bool, bytes: string, empty: bool}
     */
    public static function lines(MailItem $draft): array
    {
        $draft   = MailItem::find((int) $draft->id) ?? $draft;
        $open    = $draft->isDraftEmail();
        $refusal = $open ? (string) (Drafts::writeRefusal($draft) ?? self::listRefusal($draft) ?? Promotional::refusal($draft)) : '';

        return [
            'bounced'    => self::bounced($draft->everyone()),
            // A refusal that already says who opted out is not said twice
            'opted_out'  => array_values(array_filter(
                Promotional::optedOutLines($draft),
                static fn (string $line): bool => !str_starts_with($refusal, $line)
            )),
            'refusal'    => $refusal,
            'promotable' => $open && Promotional::offered($draft),
            'bytes'      => self::bytesLine(Drafts::bytesOf($draft)),
            'empty'      => $open && Drafts::isEmpty($draft),
        ];
    }

    /**
     * Why an email for a list may not go as it stands (Mail\Copies):
     * one sent as the business, by what its confirm would refuse, and
     * one sent separately, by what its copies would. Null otherwise.
     */
    private static function listRefusal(MailItem $draft): ?string
    {
        return $draft->asBusiness() ? Copies::businessRefusal($draft) : Copies::refusal($draft);
    }

    /**
     * @param array{to?: mixed, subject?: string, separately?: bool, as_business?: bool} $with
     * @return array<string, mixed> what the form's view reads
     */
    private static function formData(?MailItem $draft, int $userId, ?Mailbox $from, array $with): array
    {
        $sendable = self::sendable($userId);
        $mailbox  = $draft?->mailbox() ?? $from ?? ($sendable[0] ?? null);
        $item     = $draft ?? new MailItem([
            'mailbox_id' => (int) ($mailbox->id ?? 0),
            'state'      => MailItem::STATE_DRAFT,
            'body_html'  => $mailbox !== null ? Drafts::signature($mailbox, $userId) : '',
        ]);

        if ($draft === null) {
            $item->to_json     = $item->sanitizeField('to_json', $with['to'] ?? null);
            $item->subject     = $item->sanitizeField('subject', (string) ($with['subject'] ?? ''));
            $item->as_business = !empty($with['as_business']) ? 1 : 0;
            $item->separately  = !empty($with['separately']) || !empty($with['as_business']) ? 1 : 0;
        }

        $kind     = self::kindOf($item);
        $editable = $item->isDraftEmail();
        $earlier  = self::earlier($item, $kind);
        $quotes   = self::quoted($item) !== null;
        $bytes    = $draft !== null ? Drafts::bytesOf($draft) : 0;
        $tomorrow = current_datetime()->modify('+1 day');

        // A list, for a new email of a person whose role sends to one
        // (Mail\Copies, decision 179): the Client picker, Send
        // separately and The business under Change.
        $lists    = $editable && $kind === 'new' && Copies::allowed($userId);
        $business = $item->asBusiness();
        $choices  = array_map(static fn (Mailbox $box): array => [
            'value'   => (string) $box->id,
            'label'   => $box->name() !== '' ? $box->name() : (string) $box->address,
            'note'    => $box->name() !== '' ? (string) $box->address : Mailboxes::whose($box),
            'checked' => !$business && (int) $box->id === (int) ($mailbox->id ?? 0),
            'inputId' => 'tssg-mail-from-' . $box->id,
        ], $sendable);

        if ($lists) {
            $choices[] = [
                'value'   => '0',
                'label'   => 'The business',
                'note'    => self::BUSINESS_NOTE,
                'checked' => $business,
                'inputId' => 'tssg-mail-from-0',
            ];
        }

        return [
            'sheetId'     => self::SHEET_ID,
            'id'          => (int) ($draft->id ?? 0),
            'modelClass'  => MailItem::class,
            'item'        => $item,
            'title'       => match ($kind) {
                'reply'   => 'Reply',
                'forward' => 'Forward',
                default   => 'New email',
            },
            'kind'        => $kind,
            'state'       => (string) $item->state,
            'threadId'    => (int) ($item->thread_id ?? 0),
            'editable'    => $editable,
            'notice'      => self::notice($item),
            'canEdit'     => $item->isWaiting() || $item->hasFailed(),
            'canRetry'    => $item->hasFailed(),
            'mailboxId'   => (int) ($mailbox->id ?? 0),
            'fromName'    => $business ? 'The business' : EmailService::fromName($userId),
            'fromAddress' => $business
                ? ((string) (Mailboxes::automatic()?->address ?? '') ?: EmailService::mailerFrom())
                : (string) ($mailbox->address ?? ''),
            'fromNote'    => $business ? self::BUSINESS_NOTE : '',
            'choices'     => $choices,
            'business'    => $business,
            'to'          => $item->to(),
            'cc'          => $item->cc(),
            'bcc'         => $item->bcc(),
            'copies'      => $item->cc() !== [] || $item->bcc() !== [],
            'typed'       => Access::isCrmUser($userId),
            'search'      => self::SEARCH_ACTION,
            'subject'     => (string) ($item->subject ?? ''),
            'bounced'     => self::bounced($item->everyone()),
            'optedOut'    => Promotional::optedOutLines($item),
            'promotional' => $item->isPromotional(),
            'promotable'  => $editable && Promotional::offered($item),
            'promoteNote' => self::promoteLine(
                $lists,
                $business || ($item->sendsSeparately() && count($item->to()) > 1),
                $item->isPromotional(),
                count($item->to())
            ),
            'promoteLines' => $lists ? [
                'one'   => self::PROMOTE_ONE,
                'each'  => self::PROMOTE_EACH,
                'many'  => self::PROMOTE_MANY,
                'apart' => self::PROMOTE_APART,
            ] : [],
            'canQuote'    => $kind === 'reply' && ($quotes || $earlier !== null),
            'quotes'      => $quotes,
            'quoteNote'   => self::quoteNote($earlier),
            'carries'     => $kind === 'forward' ? self::carries($earlier, $item) : '',
            'signature'   => $mailbox !== null && $editable ? Drafts::signatureAlone($mailbox, $userId) : '',
            'bytesLine'   => self::bytesLine($bytes),
            'day'         => $tomorrow->format('Y-m-d'),
            'time'        => '08:00',
            'today'       => current_datetime()->format('Y-m-d'),
            'lists'       => $lists,
            'separately'  => $item->sendsSeparately() || $business,
        ];
    }

    /**
     * The line under This is promotional as the email stands: apart is
     * whether it leaves as copies (as the business, or sent separately
     * to more than one person in To), on whether the switch is on, and
     * people how many are in To. mail-compose.js says it again from the
     * lines the form carries as these change.
     */
    public static function promoteLine(bool $lists, bool $apart, bool $on, int $people): string
    {
        return match (true) {
            !$lists       => self::PROMOTE_PLAIN,
            $apart && $on => self::PROMOTE_EACH,
            $apart        => self::PROMOTE_APART,
            $people > 1   => self::PROMOTE_MANY,
            default       => self::PROMOTE_ONE,
        };
    }

    /** reply, forward or new, as MailComposeHandler::describe() says it. */
    private static function kindOf(MailItem $item): string
    {
        if ((string) ($item->in_reply_to ?? '') !== '') {
            return 'reply';
        }

        return (int) ($item->quoted_item_id ?? 0) > 0 ? 'forward' : 'new';
    }

    /** The email an answer answers, or a forward carries, where its writer may still read it. */
    private static function earlier(MailItem $item, string $kind): ?MailItem
    {
        if ($kind === 'reply') {
            return Drafts::answered($item);
        }

        return $kind === 'forward' ? self::quoted($item) : null;
    }

    /**
     * The email a draft names to ride underneath, where its writer may
     * still read it. Outbox carries no other as the draft leaves, so
     * the modal promises no other: an answer's switch reads on, and a
     * forward says what goes underneath, only while this is there
     * (SECURITY.md, SEC-154).
     */
    private static function quoted(MailItem $item): ?MailItem
    {
        $quoted = (int) ($item->quoted_item_id ?? 0) > 0 ? MailItem::find((int) $item->quoted_item_id) : null;

        return $quoted instanceof MailItem && $quoted->canActOn('view', (int) ($item->sender_user_id ?? 0)) ? $quoted : null;
    }

    /**
     * Where an email that is no longer a draft stands, as the modal
     * says it over its fields: given a time, leaving now, or failed
     * with the server's words. '' for a draft.
     */
    private static function notice(MailItem $item): string
    {
        $when = (string) ($item->send_after ?? '');

        return match (true) {
            $item->isWaiting() && (int) $item->attempts > 0 => 'This email is waiting to be tried again. ' . trim((string) ($item->error_message ?? '')),
            $item->isWaiting()                              => 'This email is scheduled for ' . self::moment($when) . '. It waits in Drafts until then.',
            $item->hasFailed()                              => trim('This email could not be sent. ' . (string) ($item->error_message ?? '')),
            (string) $item->state === MailItem::STATE_SENDING => 'This email is being sent now.',
            $item->isDraftEmail()                           => '',
            default                                         => 'This email has been sent.',
        };
    }

    /** "Dec 14, 2026 at 9:00 AM", as the Drafts view and the toast say a time. */
    public static function moment(string $when): string
    {
        return $when !== '' ? FormatUtils::date($when, 'M j, Y') . ' at ' . FormatUtils::date($when, 'g:i A') : '';
    }

    /** The line under the switch that carries the earlier email under an answer (decision 97). */
    private static function quoteNote(?MailItem $earlier): string
    {
        $from = $earlier !== null ? self::whoWrote($earlier) : 'the sender';

        return 'While it is on, the email from ' . $from . ' goes underneath yours when it is sent, so they see what you are answering.';
    }

    /** What a forward carries, said over its files (decision 96). */
    private static function carries(?MailItem $earlier, MailItem $item): string
    {
        if ($earlier === null) {
            return 'The email this forwards is no longer here, so only what you write is sent.';
        }

        $subject = (string) ($earlier->subject ?? '') !== '' ? ', "' . $earlier->subject . '",' : '';
        $files   = $item->files() !== [] ? ' Its files are attached below, and any can be taken off.' : '';

        return 'The email from ' . self::whoWrote($earlier) . $subject . ' goes underneath yours when it is sent.' . $files;
    }

    /** Who wrote an email and on what day: "Ava Collins on 3 December". */
    private static function whoWrote(MailItem $earlier): string
    {
        $name = trim((string) ($earlier->from_name ?? ''));
        $who  = $name !== '' ? $name : (string) ($earlier->from_address ?? '');
        $when = (string) ($earlier->received_at ?? $earlier->sent_at ?? '');

        return $when !== '' ? $who . ' on ' . Bounces::dayOf($when) : $who;
    }

    /**
     * The line under To for each address on the email whose mail has
     * bounced (Part 8, Bounces), read from the mark itself.
     *
     * @param list<array{name?: string, address?: string}> $people
     * @return list<string>
     */
    private static function bounced(array $people): array
    {
        $lines = [];

        foreach ($people as $person) {
            $mark = Bounces::markOf((string) ($person['address'] ?? ''));

            if ($mark !== null) {
                $lines[] = 'Email to ' . $mark->address . ' bounced on ' . Bounces::dayOf((string) $mark->bounced_at)
                    . ', so this one may not arrive either. Check the address before you send.';
            }
        }

        return $lines;
    }

    /** How much the files weigh, against what one email may carry. */
    public static function bytesLine(int $bytes): string
    {
        $most = size_format(Drafts::MOST_BYTES);

        return $bytes > 0
            ? size_format($bytes, 1) . ' of ' . $most . ' an email.'
            : 'Up to ' . $most . ' an email.';
    }
}

<?php
// src/Mail/Copies.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\SendAudience;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Model\File;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Repository\MailItemRepository;
use TSSG\Works\Sending\Sends;
use TSSG\Works\Service\NotificationService;

/**
 * An email to a list, written in the email modal (MAIL.md, Part 25,
 * and decisions 176 to 179): the Client picker, which fills To from
 * the clients list, Send separately, which gives each person in To a
 * copy of their own, and The business under Change, whose copies go
 * through the send's confirm and the queue as Send to many's did,
 * held to the clients To names (BulkMailSend::held()).
 *
 * All three are one rule's (decision 179): whoever may send to a list
 * of clients, which is a Works Manager or a Works Admin, on a license
 * with the bulk send, given the CRM (Sends::allowed('mail.bulk')).
 * The modal offers none of them to anyone else, the actions that set
 * them refuse anyone else, and an email sent separately is asked again
 * as it leaves, since its writer's role may change while it waits. A
 * Works User writes to several people as one email, and keeps Bcc to
 * keep their addresses apart.
 *
 * Copies sent from a mailbox are made as the email leaves
 * (Outbox::through() hands it to split()). The email the person sent
 * goes to the first person in To, and each other person gets a row of
 * their own, queued at once, with its own Message-ID, the same words
 * and the same files. Each is then an email like any other: it is
 * paced as a list's emails are, leaving a fifth of the mailbox's hour
 * to single emails (decision 126), lands in the mailbox's Sent, starts
 * a conversation of its own and is filed on its own person. The record
 * the email was written from stays only on the copy to that record's
 * own person.
 *
 * Both editions keep it. The free build carries no bulk send, so
 * allowed() is false there and nothing of it is offered.
 */
final class Copies
{
    /** The send whose rules a list from the email modal is held to: Mail's bulk send. */
    public const KIND = 'mail.bulk';

    /**
     * The rules a client is read by for an email that sells nothing:
     * in the Client picker while its switch This is a marketing email
     * is off, and at the confirm of an email sent as the business that
     * is not marked This is promotional (BulkMailSend::rules()). One
     * email to one client, which reaches a client who opted out of
     * marketing email as any email that sells nothing does (decisions
     * 182 and 189). The CRM reads it as a send held to no opt-out (its
     * ClientReach). Never a kind of its own: nothing is sent under it.
     */
    public const PLAIN = 'mail.copies';

    // -- Who may

    /** Whether the person may pick clients, send separately and send as the business. */
    public static function allowed(int $userId): bool
    {
        return $userId > 0 && Sends::allowed(self::KIND, $userId);
    }

    /**
     * Whether an email goes as copies from its mailbox: it is sent
     * separately, it is a new email, and To names more than one
     * person. An answer and a forward are one email, whatever the
     * switch says.
     */
    public static function apart(MailItem $item): bool
    {
        return $item->sendsSeparately() && !$item->asBusiness() && $item->isNewEmail() && count($item->to()) > 1;
    }

    // -- What may not go

    /**
     * Why an email may not leave from its mailbox as its switches
     * stand, or null: one sent as the business, which leaves through
     * Next; one sent separately by a writer who may not send to a
     * list, or with people in Cc or Bcc, who would be on every copy.
     * Mail\Outbox::queue() asks it, the modal says it under To, and
     * the assistant's send_email asks it before the person is asked.
     */
    public static function refusal(MailItem $draft): ?string
    {
        if ($draft->asBusiness()) {
            return 'This email is sent as the business. Open it in the email modal and press Next to look over who gets it.';
        }

        if (!self::apart($draft)) {
            return null;
        }

        if (!self::allowed((int) ($draft->sender_user_id ?? 0))) {
            return 'Your role sends one email to everyone in To. Turn off Send separately to send it.';
        }

        if ($draft->cc() !== [] || $draft->bcc() !== []) {
            return 'Each person in To gets their own copy, so Cc and Bcc are not used. Move them to To, or take them off.';
        }

        return null;
    }

    /**
     * Why a draft sent as the business may not go on to its confirm,
     * or null: its writer may not send to a list; it answers or
     * carries an email; Cc or Bcc names anyone; it has files, which a
     * copy sent as the business does not carry; or someone in To is
     * no client at the address their record sends to (clientsIn()).
     */
    public static function businessRefusal(MailItem $draft): ?string
    {
        if (!self::allowed((int) ($draft->sender_user_id ?? 0))) {
            return 'Your role does not send as the business. Choose a mailbox under Change.';
        }

        if (!$draft->isNewEmail()) {
            return 'An answer or a forward leaves from its mailbox. Choose a mailbox under Change.';
        }

        if ($draft->cc() !== [] || $draft->bcc() !== []) {
            return 'Sent as the business, each person in To gets their own copy, so Cc and Bcc are not used. Move them to To, or take them off.';
        }

        if ($draft->files() !== []) {
            return 'Sent as the business, an email carries no files. Take them off, or choose a mailbox under Change.';
        }

        $clients = self::clientsIn($draft);

        return is_string($clients) ? $clients : null;
    }

    /**
     * The clients To names, by the ids the clients list knows them by,
     * each at the address their record sends to, or the sentence that
     * names the first person who is not: a copy sent as the business
     * goes to a client's record, so an address of anyone else, or a
     * client's other address, would not be the one the copy reaches.
     *
     * @return list<int>|string
     */
    public static function clientsIn(MailItem $draft): array|string
    {
        $people = $draft->to();
        $known  = Parties::byAddress(array_column($people, 'address'));
        $ids    = [];

        foreach ($people as $person) {
            $address = strtolower(trim((string) ($person['address'] ?? '')));
            $id      = 0;

            foreach ($known[$address] ?? [] as $party) {
                $client = $party['kind'] === Parties::KIND_CLIENT ? Filing::recordOf($party['model'], (int) $party['id']) : null;

                if ($client !== null && strtolower(trim((string) NotificationService::resolveEmail($client))) === $address) {
                    $id = (int) $client->id;

                    break;
                }
            }

            if ($id === 0) {
                $name = trim((string) ($person['name'] ?? ''));
                $who  = $name !== '' && strtolower($name) !== $address ? $name . ' (' . $address . ')' : $address;

                return 'Sent as the business, each copy goes to a client at the address on their record. Take '
                    . $who . ' off, or choose a mailbox under Change.';
            }

            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    // -- The Client picker

    /**
     * The clients picked in the Client picker, as people for To: each
     * at the address a send to them uses, after the people To already
     * holds, each address once, To's MailItem::MOST_PEOPLE at most.
     * Whoever the picker's list would not email (no address, an
     * address that bounced, and where the email is marketing a client
     * who opted out of marketing email) is left off, and said with how
     * many. An email that sells nothing reaches the opted-out as any
     * such email does (PLAIN), from a mailbox or as the business, and
     * the line under To still names them.
     *
     * @param list<int>                                    $ids       the clients picked
     * @param list<array{name?: string, address?: string}> $to        who To holds now
     * @param bool                                         $marketing held to the marketing opt-out
     * @return array{to: list<array{name: string, address: string}>, added: int, said: string}
     */
    public static function add(array $ids, array $to, bool $marketing = true): array
    {
        $audience = self::audience();
        $people   = [];
        $left     = [];
        $added    = 0;
        $over     = 0;

        foreach ($to as $person) {
            $address = strtolower(trim((string) ($person['address'] ?? '')));

            if ($address !== '' && !isset($people[$address])) {
                $people[$address] = ['name' => (string) ($person['name'] ?? ''), 'address' => $address];
            }
        }

        $reach = $audience !== null && $ids !== [] ? $audience->reach($ids, $marketing ? self::KIND : self::PLAIN) : [];

        foreach ($reach as $id => $answer) {
            $why = $answer['email_why'] ?? null;

            if ($why !== null) {
                $left[(string) $why] = ($left[(string) $why] ?? 0) + 1;

                continue;
            }

            if (count($people) >= MailItem::MOST_PEOPLE) {
                $over++;

                continue;
            }

            $client  = $audience->recipient((int) $id);
            $address = $client !== null ? strtolower(trim((string) NotificationService::resolveEmail($client))) : '';

            if ($address === '' || !is_email($address)) {
                $left[SendAudience::NO_EMAIL] = ($left[SendAudience::NO_EMAIL] ?? 0) + 1;

                continue;
            }

            if (!isset($people[$address])) {
                $people[$address] = ['name' => (string) ($answer['name'] ?? ''), 'address' => $address];
                $added++;
            }
        }

        return ['to' => array_values($people), 'added' => $added, 'said' => self::leftLine($left, $over)];
    }

    /** The clients list the picker reads, where the build and the apps carry it. */
    public static function audience(): ?SendAudience
    {
        $class = Sends::kind(self::KIND);
        $key   = $class !== null ? $class::audience() : null;

        return $key !== null ? Sends::audience($key) : null;
    }

    /**
     * Who the picker's press left off To, and why, as one sentence:
     * "2 clients left off: Opted out of marketing email (1), No email
     * (1)." and "To holds 100 people, so 40 more were not added."
     *
     * @param array<string, int> $left reason => how many
     */
    private static function leftLine(array $left, int $over): string
    {
        $lines = [];
        $count = array_sum($left);

        if ($count > 0) {
            $reasons = [];

            foreach ($left as $why => $many) {
                $reasons[] = $why . ' (' . $many . ')';
            }

            $lines[] = $count . ($count === 1 ? ' client' : ' clients') . ' left off: ' . implode(', ', $reasons) . '.';
        }

        if ($over > 0) {
            $lines[] = 'To holds ' . MailItem::MOST_PEOPLE . ' people, so ' . $over . ' more ' . ($over === 1 ? 'was' : 'were') . ' not added.';
        }

        return implode(' ', $lines);
    }

    // -- The copies, as the email leaves

    /**
     * The email leaves to the first person in its To, and every other
     * person gets a copy of their own, queued now: a row and a
     * Message-ID of its own, the same words, files and switches, and
     * the record the email was written from where the copy goes to
     * that record's own person. One transaction, so a send cut short
     * makes every copy or none, and the email, which this request
     * holds, is not met again. Answers the email as it now stands.
     */
    public static function split(MailItem $item, Mailbox $mailbox, string $now): MailItem
    {
        $repo   = new MailItemRepository();
        $people = $item->to();
        $files  = $item->files();
        $about  = self::aboutAddress($item);
        $id     = (int) $item->id;

        Transaction::run(static function () use ($item, $mailbox, $now, $repo, $people, $files, $about, $id): void {
            foreach (array_slice($people, 1) as $person) {
                $keeps = $about !== '' && strtolower((string) $person['address']) === $about;
                $copy  = new MailItem([
                    'mailbox_id'     => (int) $item->mailbox_id,
                    'direction'      => MailItem::DIRECTION_OUT,
                    'state'          => MailItem::STATE_OUTGOING,
                    'from_address'   => (string) $item->from_address,
                    'from_name'      => (string) ($item->from_name ?? ''),
                    'to_json'        => MailItem::peopleJson([$person]),
                    'subject'        => (string) ($item->subject ?? ''),
                    'body_html'      => (string) ($item->body_html ?? ''),
                    'sender_user_id' => (int) ($item->sender_user_id ?? 0) ?: null,
                    'seen'           => 1,
                    'via_ai'         => (int) ($item->via_ai ?? 0),
                    'promotional'    => (int) ($item->promotional ?? 0),
                    'separately'     => 1,
                    'internet_id'    => Outbox::newId($mailbox),
                    'send_after'     => $now,
                    'subject_model'  => $keeps ? (string) $item->subject_model : null,
                    'subject_id'     => $keeps ? (int) $item->subject_id : null,
                ]);

                if (!$copy->save()) {
                    throw new \RuntimeException('A copy of the email could not be kept.');
                }

                foreach ($files as $file) {
                    self::shareFile($file, $copy);
                }
            }

            $keeps = $about !== '' && strtolower((string) $people[0]['address']) === $about;

            if (!$repo->keepFirst(
                $id,
                (string) MailItem::peopleJson([$people[0]]),
                $keeps ? (string) $item->subject_model : '',
                $keeps ? (int) $item->subject_id : 0,
                $now
            )) {
                throw new \RuntimeException('The email was no longer held while its copies were made.');
            }
        });

        // A nudge asked for in the modal was for one conversation, and
        // the copies start one each, so none of them is nudged. Paid.
        if (class_exists(Reminders::class)) {
            Reminders::nudgeEmail($item, 0);
        }

        return MailItem::find($id) ?? $item;
    }

    /**
     * The address of the person the record an email was written from
     * is about: the record's client, or the record itself where it is
     * written to, a vendor. '' for an email about no record.
     */
    private static function aboutAddress(MailItem $item): string
    {
        $record = Filing::recordOf((string) ($item->subject_model ?? ''), (int) ($item->subject_id ?? 0));

        if ($record === null) {
            return '';
        }

        $party = Filing::clientRecord($record) ?? $record;

        return strtolower(trim((string) NotificationService::resolveEmail($party)));
    }

    /**
     * One of the email's files, as a file of the copy's: the same
     * stored file, which stays while any email still names it
     * (File::destroyAttachment()), under the same name.
     */
    private static function shareFile(File $file, MailItem $copy): void
    {
        $shared = new File();

        $shared->attachable_type = MailItem::class;
        $shared->attachable_id   = (int) $copy->id;
        $shared->attachment_id   = (int) $file->attachment_id;
        $shared->file_name       = (string) $file->file_name;
        $shared->title           = $file->title;
        $shared->file_url        = (string) $file->file_url;
        $shared->file_type       = (string) $file->file_type;
        $shared->file_size       = (int) $file->file_size;
        $shared->upload_dir      = (string) ($file->upload_dir ?? 'mail');
        $shared->uploaded_by     = (int) ($file->uploaded_by ?? 0) ?: null;
        $shared->access_token    = $copy->generatePublicToken();

        if (!$shared->save()) {
            throw new \RuntimeException('A file of a copy could not be kept.');
        }
    }
}

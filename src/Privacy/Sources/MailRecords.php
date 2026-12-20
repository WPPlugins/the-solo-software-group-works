<?php
// src/Privacy/Sources/MailRecords.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Privacy\Sources;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Filing;
use TSSG\Works\Model\Correspondent;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Privacy\PersonalData;
use TSSG\Works\Privacy\PrivacyTools;
use TSSG\Works\Privacy\Subject;
use TSSG\Works\Repository\CorrespondentRepository;
use TSSG\Works\Repository\MailItemRepository;
use TSSG\Works\Repository\MailThreadRepository;

/**
 * What Mail holds about a person (MAIL.md, Part 27, Clients' data):
 * Works' copy of the emails they wrote or were sent, the mail filed
 * on the records the address is, and their entry in the address book.
 *
 * An erasure removes Works' copy of each conversation filed on no
 * record, and the address-book entry. A conversation filed on a
 * record is kept: correspondence about the business's work, its
 * quotes and its invoices, is a business record, which is also why
 * auto-clean never trims it (MailLinkRepository::markFiled()). The
 * originals are the business's, in its own mailboxes on its own mail
 * server, and Works changes nothing there. Both editions carry it:
 * the free one keeps the emails written here, and the tables.
 */
final class MailRecords implements PersonalData
{
    /** The most emails one request reads, a bound on a page's work. */
    private const MOST = 500;

    public static function key(): string
    {
        return 'mail';
    }

    public static function label(): string
    {
        return __('Works mail and address book', 'the-solo-software-group-works');
    }

    /** The address book's phone for the address, so the texts from it are found too. */
    public static function identify(string $email): array
    {
        $entry  = (new CorrespondentRepository())->findByAddress($email);
        $digits = $entry instanceof Correspondent ? preg_replace('/\D+/', '', (string) ($entry->phone ?? '')) : '';

        return $digits !== '' ? ['phones' => [$digits]] : [];
    }

    public static function export(Subject $subject): array
    {
        $items = [];
        $entry = (new CorrespondentRepository())->findByAddress($subject->email);

        if ($entry instanceof Correspondent) {
            $items[] = PrivacyTools::item('tssg-works-address-book', __('Address book', 'the-solo-software-group-works'), 'tssg-works-person-' . (int) $entry->id, [
                __('Name', 'the-solo-software-group-works')    => (string) ($entry->name ?? ''),
                __('Email', 'the-solo-software-group-works')   => (string) ($entry->email ?? ''),
                __('Phone', 'the-solo-software-group-works')   => (string) ($entry->phone ?? ''),
                __('Company', 'the-solo-software-group-works') => (string) ($entry->company ?? ''),
                __('Note', 'the-solo-software-group-works')    => (string) ($entry->note ?? ''),
            ]);
        }

        $group = __('Emails', 'the-solo-software-group-works');

        foreach (self::emails($subject) as $email) {
            $items[] = PrivacyTools::item('tssg-works-mail', $group, 'tssg-works-email-' . (int) $email->id, [
                __('When', 'the-solo-software-group-works')    => (string) ($email->received_at ?? ''),
                __('From', 'the-solo-software-group-works')    => (string) ($email->from_address ?? ''),
                __('To', 'the-solo-software-group-works')      => implode(', ', array_column($email->to(), 'address')),
                __('Subject', 'the-solo-software-group-works') => (string) ($email->subject ?? ''),
                __('Message', 'the-solo-software-group-works') => (string) ($email->body_text ?? '') !== '' ? (string) $email->body_text : (string) ($email->snippet ?? ''),
            ]);
        }

        return $items;
    }

    public static function erase(Subject $subject): array
    {
        $removed  = 0;
        $messages = [];
        $entry    = (new CorrespondentRepository())->findByAddress($subject->email, true);

        if ($entry instanceof Correspondent && $entry->forceDelete()) {
            $removed++;
            $messages[] = __('The address book entry for this address was deleted.', 'the-solo-software-group-works');
        }

        $emails  = self::emails($subject);
        $threads = (new MailThreadRepository())->findByIds(array_values(array_unique(array_map(
            static fn (MailItem $email): int => (int) ($email->thread_id ?? 0),
            $emails
        ))));
        $filed   = [];
        $loose   = [];

        foreach ($threads as $thread) {
            if ((int) ($thread->filed ?? 0) === 1) {
                $filed[(int) $thread->id] = true;
            } else {
                $loose[] = (int) $thread->id;
            }
        }

        $kept = count(array_filter(
            $emails,
            static fn (MailItem $email): bool => isset($filed[(int) ($email->thread_id ?? 0)])
        ));
        $gone = (new MailItemRepository())->forgetUnfiled($loose);

        $removed += $gone['emails'];

        if ($gone['emails'] > 0) {
            $messages[] = sprintf(
                /* translators: %d: number of emails */
                _n(
                    '%d email in a conversation linked to no record was removed from Works.',
                    '%d emails in conversations linked to no record were removed from Works.',
                    $gone['emails'],
                    'the-solo-software-group-works'
                ),
                $gone['emails']
            );
        }

        if ($kept > 0) {
            $messages[] = sprintf(
                /* translators: %d: number of emails */
                _n(
                    '%d email linked to the business\'s records was kept: correspondence about its work, its quotes and its invoices is a business record it must keep.',
                    '%d emails linked to the business\'s records were kept: correspondence about its work, its quotes and its invoices is a business record it must keep.',
                    $kept,
                    'the-solo-software-group-works'
                ),
                $kept
            );
        }

        $busy = count($loose) - $gone['threads'];

        if ($busy > 0) {
            $messages[] = sprintf(
                /* translators: %d: number of conversations */
                _n(
                    '%d conversation was kept because an email in it is still being written or sent. Ask again once it has left.',
                    '%d conversations were kept because an email in each is still being written or sent. Ask again once they have left.',
                    $busy,
                    'the-solo-software-group-works'
                ),
                $busy
            );
        }

        if ($emails !== []) {
            $messages[] = __('Works removes only its own copy: the originals stay in the business\'s mailboxes on its own mail server, where the business can delete them.', 'the-solo-software-group-works');
        }

        return [
            'removed'  => $removed,
            'retained' => $kept + $busy,
            'messages' => $messages,
        ];
    }

    public static function policy(): string
    {
        return '<h3>' . esc_html__('Email', 'the-solo-software-group-works') . '</h3><p>'
            . esc_html__('When you email the business, or it emails you, a copy of the email, who sent it, to whom and when, is kept beside the business\'s mailbox, and your name and address may be added to its address book. Emails linked to the business\'s records, such as a quote or an invoice, are kept as business records. Other emails, and the address book entry, are removed from this site when you ask for your data to be erased; the business\'s own mailbox keeps its copy.', 'the-solo-software-group-works')
            . '</p>';
    }

    // -- What is held

    /**
     * The emails the address wrote or was sent, and those in the
     * conversations filed on each record the address is, once each,
     * the newest first.
     *
     * @return list<MailItem>
     */
    private static function emails(Subject $subject): array
    {
        $repository = new MailItemRepository();
        $threadIds  = [];

        foreach ($subject->records as [$model, $id]) {
            $threadIds = array_merge($threadIds, Filing::threadsOf((string) $model, (int) $id, self::MOST));
        }

        $found = [];

        foreach (array_merge($repository->ofAddress($subject->email, self::MOST), $repository->saidIn($threadIds, self::MOST)) as $email) {
            $found[(int) $email->id] = $email;
        }

        uasort($found, static fn (MailItem $a, MailItem $b): int => strcmp((string) $b->received_at, (string) $a->received_at));

        return array_values($found);
    }
}

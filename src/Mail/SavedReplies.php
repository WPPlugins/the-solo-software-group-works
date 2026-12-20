<?php
// src/Mail/SavedReplies.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Data\MergeTags;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Repository\EmailMessageRepository;
use TSSG\Works\Service\NotificationService;

/**
 * Saved replies (MAIL.md, Part 10 and Part 22): the email notifiers
 * of the category reply, which the business owns and words like any
 * other notifier, offered by the email modal's Insert. Inserting one
 * fills its merge tags for the person the email goes to, the client
 * where they are one, and puts it in the draft, free to edit.
 *
 * In both editions: Part 22 lists saved replies with the email modal,
 * which the free edition keeps.
 */
final class SavedReplies
{
    public const CATEGORY = 'reply';

    /** How many saved replies Insert lists. */
    private const MOST_LISTED = 50;

    /** The line a new email opens on, which a reply is written over. */
    private const EMPTY_LINE = '<p></p>';

    /** The tags a greeting is written with, and what they say where no name is known. */
    private const GREETING_TAGS = ['client_first_name', 'recipient_greeting_name'];
    private const NO_NAME       = 'there';

    /**
     * The saved replies Insert lists, by title.
     *
     * @return list<array{id: int, title: string}>
     */
    public static function listed(): array
    {
        $replies = [];

        foreach ((new EmailMessageRepository())->activeOfCategory(self::CATEGORY, 'email', self::MOST_LISTED) as $message) {
            $replies[] = ['id' => (int) $message->id, 'title' => (string) $message->title];
        }

        return $replies;
    }

    /**
     * Puts a saved reply in a draft: where the body is still the line
     * to write on, in its place; else after what is written. Either
     * way the signature a new email started with stays last. An empty
     * subject takes the reply's.
     *
     * @return string|null why it cannot be put in, or null once it is
     */
    public static function insert(MailItem $draft, int $messageId): ?string
    {
        $message = (new EmailMessageRepository())->find($messageId);

        if ($message === null || (string) $message->category !== self::CATEGORY || (int) $message->active !== 1 || (string) $message->type !== 'email') {
            return 'That saved reply is not here.';
        }

        if (!$draft->isDraftEmail()) {
            return 'This email is no longer a draft, so it cannot be changed.';
        }

        $rendered = NotificationService::renderTemplate(
            ['subject' => (string) $message->subject, 'body_html' => (string) $message->body_html],
            'email',
            self::contextFor($draft)
        );

        $draft->body_html = self::placed((string) ($draft->body_html ?? ''), (string) ($rendered['body'] ?? ''), Drafts::signatureKept($draft));

        if (trim((string) ($draft->subject ?? '')) === '') {
            $draft->subject = (string) ($rendered['subject'] ?? '');
        }

        return $draft->save() ? null : 'That could not be put in. Try again.';
    }

    /**
     * The tags a saved reply is filled with: the writer's own, and the
     * person it goes to, the client's record where they are one and the
     * writer may open it. A client the writer may not open fills only
     * the name and the address typed (the record's own rule): Insert
     * never shows a record's details to someone its page would refuse.
     *
     * Where no name is known, no one on To yet or an address that
     * came with none, the two greeting tags say there, so a reply
     * reads Hello there and never Hello , (Grok's receipt of
     * 3.1.0-rc.1). An address is no greeting either.
     *
     * @return array<string, mixed>
     */
    public static function contextFor(MailItem $draft): array
    {
        $first   = $draft->everyone()[0] ?? null;
        $address = strtolower((string) ($first['address'] ?? ''));
        $name    = trim((string) ($first['name'] ?? ''));
        $party   = $address !== '' ? Parties::known($address) : null;
        $objects = [];

        if ($party !== null && $party['kind'] === Parties::KIND_CLIENT && is_subclass_of($party['model'], AbstractModel::class)) {
            $client = $party['model']::find((int) $party['id']);

            if ($client instanceof AbstractModel && Correspondence::mayOpen($client, get_current_user_id())) {
                $objects['client'] = $client;
            }
        }

        $words = preg_split('/\s+/u', $name !== '' ? $name : (string) ($party['name'] ?? '')) ?: [];

        $context = MergeTags::buildContext($objects, MergeTags::CHANNEL_EMAIL) + MergeTags::directRecipientContext((object) [
            'first_name' => (string) array_shift($words),
            'last_name'  => implode(' ', $words),
            'email'      => $address,
        ]);

        foreach (self::GREETING_TAGS as $tag) {
            $said = trim((string) ($context[$tag] ?? ''));

            if ($said === '' || str_contains($said, '@')) {
                $context[$tag] = self::NO_NAME;
            }
        }

        return $context;
    }

    /**
     * A reply placed in a body: over the empty line to write on, else
     * after what is written and over an empty line left above the
     * signature, which stays under it. Put after the signature, a
     * reply went out signed before it was said (Grok's receipt of
     * 3.1.1-rc.1): a body written on, or written by the assistant,
     * no longer opens with the empty line.
     */
    private static function placed(string $body, string $reply, string $signature): string
    {
        if (str_starts_with($body, self::EMPTY_LINE)) {
            return $reply . substr($body, strlen(self::EMPTY_LINE));
        }

        if ($signature !== '') {
            $written = substr(rtrim($body), 0, -strlen($signature));

            if (str_ends_with($written, self::EMPTY_LINE)) {
                $written = substr($written, 0, -strlen(self::EMPTY_LINE));
            }

            return $written . $reply . $signature;
        }

        return trim($body) === '' ? $reply : $body . $reply;
    }
}

<?php
// src/Sending/Kinds/NotifierSend.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending\Kinds;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Components\MailCompose;
use TSSG\Works\Contracts\SendAudience;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Mail\Bounces;
use TSSG\Works\Mail\Drafts;
use TSSG\Works\Mail\Outbox;
use TSSG\Works\Model\AbstractMessage;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\File;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Repository\EmailMessageRepository;
use TSSG\Works\Repository\MmsMessageRepository;
use TSSG\Works\Sending\SendContent;
use TSSG\Works\Sending\SendKind;
use TSSG\Works\Sending\SendRequest;
use TSSG\Works\Sending\Sends;
use TSSG\Works\Service\BulkMessageScheduler;
use TSSG\Works\Service\MarketingScope;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\PreparedSend;

/**
 * Send Notifier on a record (core.notifier): the client's and the
 * invoice's sidebar, through the one window (MAIL.md, Part 25). The
 * person picks a notifier, not one of its variants: the box offers the
 * channels whose variant exists and is no draft, the email and text
 * steps open on the variants' words, and what is sent is what the
 * person left there, rendered for the client.
 *
 * Both editions keep it. The free edition sends the email through the
 * business; Premium adds the text, a time, and Change, which sends as
 * a mailbox of the person's own through Mail\Outbox as one email
 * (sent as the business it is automatic mail through
 * NotificationService, logged and held to the bounce mark). A
 * promotional notifier is held to the marketing opt-out, which the
 * send by hand did not ask before.
 *
 * The client and the invoice are the CRM's, named here as the
 * handler before this one named them, behind class_exists().
 */
final class NotifierSend extends SendKind
{
    public static function key(): string
    {
        return 'core.notifier';
    }

    public static function label(): string
    {
        return 'Send Notifier';
    }

    /**
     * A notifier named by a variant (the sidebar's row) is kept by its
     * slug; one with no slug by its row and type. A send opened from
     * one channel's menu (the client's Send Email or Send Text, MAIL.md
     * decision 209) keeps that channel too.
     */
    public static function options(?object $subject, array $options): array
    {
        $slug    = is_scalar($options['slug'] ?? null) ? sanitize_key((string) $options['slug']) : '';
        $channel = in_array($options['channel'] ?? '', ['email', 'text'], true) ? ['channel' => $options['channel']] : [];

        if ($slug !== '' && (self::bySlug($slug, 'email') !== null || self::bySlug($slug, 'mms') !== null)) {
            return ['slug' => $slug] + $channel;
        }

        $type    = ($options['type'] ?? '') === 'mms' ? 'mms' : 'email';
        $variant = self::byId((int) ($options['notifier'] ?? 0), $type);

        if ($variant === null) {
            return [];
        }

        return ($variant->hasSlug()
            ? ['slug' => (string) $variant->slug]
            : ['notifier' => (int) $variant->id, 'type' => $type]) + $channel;
    }

    /**
     * The channels whose variant exists. A send opened from one
     * channel's menu offers that channel alone, so the box that asks
     * Email, Text or Both is never drawn for it and the send opens on
     * that channel's step.
     */
    public static function channels(?object $subject, array $options): array
    {
        $can  = [];
        $only = (string) ($options['channel'] ?? '');

        if ($only !== 'text' && self::variant($options, 'email') !== null) {
            $can[] = 'email';
        }

        if ($only !== 'email' && Access::available(Access::FEATURE_SMS) && self::variant($options, 'mms') !== null) {
            $can[] = 'text';
        }

        return ['can' => $can, 'start' => array_slice($can, 0, 1)];
    }

    public static function fill(?object $subject, array $options, int $userId): SendContent
    {
        $email = self::variant($options, 'email');
        $text  = self::variant($options, 'mms');
        $media = $text !== null && method_exists($text, 'files')
            ? array_map(static fn(object $file): int => (int) $file->id, (array) $text->files())
            : [];

        return new SendContent(
            (string) ($email->subject ?? ''),
            (string) ($email->body_html ?? ''),
            (string) ($text->body_text ?? ''),
            $media
        );
    }

    /** The client: the record itself, or the invoice's client. */
    public static function recipient(?object $subject, array $options): ?object
    {
        if (!class_exists(AbstractClient::class) || $subject === null) {
            return null;
        }

        if ($subject instanceof AbstractClient) {
            return $subject;
        }

        if (class_exists(Invoice::class) && $subject instanceof Invoice && (int) ($subject->client_id ?? 0) > 0) {
            return AbstractClient::resolveById((int) $subject->client_id);
        }

        return null;
    }

    public static function reach(?object $subject, array $options): array
    {
        $client = self::recipient($subject, $options);

        if ($client === null) {
            return [];
        }

        $email = self::variant($options, 'email');
        $text  = self::variant($options, 'mms');

        return [(int) $client->id => [
            'name'      => self::nameOf($client),
            'email_why' => $email !== null ? self::emailWhy($client, $email) : 'This notifier has no email',
            'text_why'  => $text !== null ? self::textWhy($client, $text) : 'This notifier has no text',
        ]];
    }

    /** The client, the invoice where the send is about one, and the invoice's payment link. */
    public static function context(?object $subject, array $options, ?object $recipient): array
    {
        $objects = $recipient !== null ? ['client' => $recipient] : [];
        $extra   = [];

        if (class_exists(Invoice::class) && $subject instanceof Invoice) {
            $objects['invoice'] = $subject;
            $link               = (string) $subject->publicUrl();

            if ($link !== '') {
                $extra['payment_link'] = $link;
            }
        }

        return ['objects' => $objects, 'extra' => $extra];
    }

    public static function marketing(?object $subject, array $options): bool
    {
        $email = self::variant($options, 'email');

        return $email !== null && self::promotional($email);
    }

    /** A time rides the queue, which the paid build carries. */
    public static function canSchedule(?object $subject, array $options): bool
    {
        return class_exists(BulkMessageScheduler::class);
    }

    // -- Sending

    public static function send(SendRequest $request): array
    {
        $client   = self::recipient($request->subject, $request->options);
        $channels = $client !== null ? (array) ($request->people[(int) $client->id] ?? []) : [];

        if ($channels === []) {
            return ['ok' => false, 'message' => 'Nobody is left to send this to.', 'queued' => 0];
        }

        $context = self::context($request->subject, $request->options, $client);
        $sent    = [];
        $errors  = [];

        foreach ($channels as $channel) {
            $variant = self::variant($request->options, $channel === 'text' ? 'mms' : 'email');

            if ($variant === null) {
                $errors[] = 'This notifier has no ' . ($channel === 'text' ? 'text' : 'email') . ' to send.';
                continue;
            }

            $error = match (true) {
                $channel === 'email' && $request->content->mailboxId !== null => self::asMailbox($request, $client, $context),
                $request->when !== null                                       => self::later($request, $variant, $channel, $client, $context),
                default                                                       => self::now($request, $variant, $channel, $client, $context),
            };

            if ($error === null) {
                $sent[] = $channel === 'text' ? 'text' : 'email';
            } else {
                $errors[] = $error;
            }
        }

        $name   = self::nameOf($client);
        $result = [
            'ok'      => $errors === [],
            'message' => $sent === []
                ? implode(' ', $errors)
                : ucfirst(implode(' and ', $sent)) . ($request->when !== null ? ' scheduled for ' : ' sent to ') . $name . '.' . ($errors !== [] ? ' ' . implode(' ', $errors) : ''),
            'queued'  => count($sent),
        ];

        if ($request->when !== null && $sent !== []) {
            $result['scheduled_for'] = $request->when;
        }

        return $result;
    }

    /** Sent now as the business: the variant with the person's words, rendered for the client. */
    private static function now(SendRequest $request, AbstractMessage $variant, string $channel, object $client, array $context): ?string
    {
        $content = $request->content;
        $result  = NotificationService::sendAdHoc(
            (int) $variant->id,
            $client,
            $context['objects'],
            $context['extra'],
            $channel === 'email'
                ? ['subject' => $content->subject, 'body_html' => $content->bodyHtml]
                : ['body_text' => $content->bodyText, 'files' => self::files($content->mediaFileIds, $request->userId)]
        );

        return !empty($result['success']) ? null : (string) ($result['error'] ?? 'The send failed.');
    }

    /**
     * Given a time: the copy is rendered now, for the one client, and
     * waits in the queue as a literal row, held at drain to the
     * marketing opt-out where the notifier is promotional. Its
     * pictures wait as ids, which the queue reads back to their files
     * as it sends (QueueMessageContext::files()).
     */
    private static function later(SendRequest $request, AbstractMessage $variant, string $channel, object $client, array $context): ?string
    {
        if (!class_exists(BulkMessageScheduler::class)) {
            return 'A send given a time is part of Premium.';
        }

        $type     = $channel === 'text' ? 'mms' : 'email';
        $values   = array_merge(MergeTags::buildContext($context['objects'], $type), $context['extra']);
        $content  = $request->content;
        $gated    = self::promotional($variant);
        $pictures = $type === 'mms' ? self::files($content->mediaFileIds, $request->userId) : [];
        $prepared = new PreparedSend(
            channel:        $type,
            recipientModel: get_class($client),
            recipientId:    (int) $client->id,
            subject:        $type === 'email' ? MergeTags::resolve($content->subject, $values) : '',
            body:           $type === 'email' ? MergeTags::resolveHtml($content->bodyHtml, $values) : MergeTags::resolve($content->bodyText, $values),
            files:          array_map(static fn(File $file): int => (int) $file->id, $pictures),
            includeFooter:  $type === 'email' && (bool) ($variant->include_footer ?? true),
            sourceType:     'notifier',
            sourceId:       (int) $variant->id,
            senderUserId:   $request->userId,
            gateClass:      $gated ? Sends::class : null,
            gateMethod:     $gated ? 'stillConsented' : null,
        );

        $subject = $request->subject ?? $client;
        $rows    = BulkMessageScheduler::schedule(
            $subject,
            (string) $request->when,
            [$client],
            static fn(object $recipient): array => [$prepared],
            BulkMessageScheduler::batchKey('notifier', (int) $variant->id)
        );

        return $rows > 0 ? null : 'The send could not be given its time.';
    }

    /**
     * Sent as a mailbox of the person's own (Change): one email, in
     * that mailbox's Sent, through the Outbox with its own undo time
     * spent at once, since the confirm was the person's last word.
     */
    private static function asMailbox(SendRequest $request, object $client, array $context): ?string
    {
        $address = (string) NotificationService::resolveEmail($client);
        $mailbox = self::mailboxFor($request->userId, (int) $request->content->mailboxId);

        if ($mailbox === null) {
            return 'That mailbox cannot send for you.';
        }

        if ($address === '') {
            return self::nameOf($client) . ' has no email.';
        }

        $values = array_merge(MergeTags::buildContext($context['objects'], 'email'), $context['extra']);
        $draft  = Drafts::start($request->userId, $mailbox, [
            'to'        => [['name' => self::nameOf($client), 'address' => $address]],
            'subject'   => MergeTags::resolve($request->content->subject, $values),
            'body_html' => MergeTags::resolveHtml($request->content->bodyHtml, $values),
        ]);

        if ($request->subject !== null) {
            $draft->subject_model = get_class($request->subject);
            $draft->subject_id    = (int) ($request->subject->id ?? 0);
            $draft->save();
        }

        $reason = Outbox::queue($draft, $request->when);

        if ($reason !== null) {
            return $reason;
        }

        $item = $request->when === null ? MailItem::find((int) $draft->id) : null;

        if ($item instanceof MailItem && Outbox::hasten($item)) {
            $due = MailItem::find((int) $draft->id);

            if ($due instanceof MailItem) {
                Outbox::sendDue($due);
            }
        }

        return null;
    }

    // -- The notifier's variants

    /** The variant for 'email' or 'mms', where it exists and is no draft. */
    private static function variant(array $options, string $type): ?AbstractMessage
    {
        if (isset($options['slug'])) {
            return self::bySlug((string) $options['slug'], $type);
        }

        return ($options['type'] ?? '') === $type ? self::byId((int) ($options['notifier'] ?? 0), $type) : null;
    }

    private static function bySlug(string $slug, string $type): ?AbstractMessage
    {
        $repo  = $type === 'mms' ? new MmsMessageRepository() : new EmailMessageRepository();
        $found = $slug !== '' ? $repo->findOneBy('slug', $slug) : null;

        return $found instanceof AbstractMessage && !$found->isDraft() ? $found : null;
    }

    private static function byId(int $id, string $type): ?AbstractMessage
    {
        $repo  = $type === 'mms' ? new MmsMessageRepository() : new EmailMessageRepository();
        $found = $id > 0 ? $repo->find($id) : null;

        return $found instanceof AbstractMessage && !$found->isDraft() ? $found : null;
    }

    private static function promotional(AbstractMessage $variant): bool
    {
        return $variant->isPromotional() || MarketingScope::isMarketing((string) ($variant->slug ?? ''));
    }

    // -- What reaches the client

    private static function emailWhy(object $client, AbstractMessage $email): ?string
    {
        $address = (string) NotificationService::resolveEmail($client);

        if ($address === '') {
            return SendAudience::NO_EMAIL;
        }

        if (self::promotional($email) && !MarketingScope::consented($client)) {
            return 'Opted out of marketing email';
        }

        return Bounces::holding($address) !== null ? 'Email to ' . $address . ' bounced' : null;
    }

    private static function textWhy(object $client, AbstractMessage $text): ?string
    {
        $phone = method_exists($client, 'recipientPhone') ? (string) $client->recipientPhone() : (string) ($client->phone ?? '');

        if ($phone === '') {
            return SendAudience::NO_PHONE;
        }

        $required = MarketingScope::smsTierRequired(
            slug:             (string) ($text->slug ?? ''),
            isSystemNotifier: $text->isSystem(),
            isPromotional:    $text->isPromotional()
        );
        $held     = method_exists($client, 'recipientSmsConsentTier') ? (string) $client->recipientSmsConsentTier() : SmsConsentTier::NONE;

        return SmsConsentTier::satisfies($held, $required) ? null : 'No consent to texts';
    }

    private static function nameOf(?object $client): string
    {
        if ($client === null) {
            return '';
        }

        return method_exists($client, 'recipientName') ? (string) $client->recipientName() : (string) ($client->title ?? '');
    }

    // -- Small parts

    /**
     * The pictures a text carries, each a row of the files system on a
     * record the person may view (Access::canActOn()), as the files an
     * email from the assistant carries are (WritesEmails::namedFiles()).
     * A picture leaves as the link its token makes, which opens
     * without a sign-in (SECURITY.md, SEC-146).
     *
     * @param list<int> $ids
     * @return list<File>
     */
    private static function files(array $ids, int $userId): array
    {
        $files = [];

        foreach ($ids as $id) {
            $file   = File::find((int) $id);
            $record = $file instanceof File && !$file->isDeleted() ? $file->attachable() : null;

            if ($record instanceof AbstractModel && !$record->isDeleted() && Access::canActOn($record, 'view', $userId)) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /** A mailbox the person may send as (MailCompose::sendable()), on a build that reads mailboxes. */
    private static function mailboxFor(int $userId, int $mailboxId): ?Mailbox
    {
        if (!Access::available(Access::FEATURE_MAIL)) {
            return null;
        }

        foreach (MailCompose::sendable($userId) as $mailbox) {
            if ((int) $mailbox->id === $mailboxId) {
                return $mailbox;
            }
        }

        return null;
    }
}

<?php
// src/Mail/MailDelivery.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailItem;

/**
 * One arriving email as an app that consumes a mailbox is handed it
 * (MAIL.md, Part 11, A mailbox an app consumes;
 * Contracts\MailConsumer): who sent it, when, its subject and its
 * Message-ID as the row keeps them, and whether the mailbox's own
 * server said the sender's domain passed its check. Its words and its
 * files are fetched only when the consumer asks, since a consumer that
 * turns an email away needs neither.
 *
 * files() hands over what the attachment gate opens to anyone, a
 * picture or a PDF, each proved by its own first bytes and named by
 * the type they prove, never by the one its sender gave (Part 12, The
 * attachment gate). A file the gate would ask a person about, or
 * blocks, never leaves the server here, since no person is there to
 * be asked.
 *
 * Both editions carry the class, as they carry the contract that
 * names it. What it reads with is the paid edition's (BodyReader,
 * Attachments, SafeHtml), so in the free edition, which reads no
 * mailbox and hands no email to a consumer, its words and files are
 * empty.
 */
final class MailDelivery
{
    /** The most an email's files come to together, as one email may carry (Drafts::MOST_BYTES). */
    public const MOST_BYTES = 26214400;

    private ?string $text = null;

    /** @var array<int, list<array{name: string, type: string, bytes: string, inline: bool}>> by the bound they were read to */
    private array $files = [];

    public function __construct(
        public readonly Mailbox $mailbox,
        public readonly MailItem $item,
        public readonly string $fromAddress,
        public readonly string $fromName,
        public readonly string $subject,
        public readonly string $receivedAt,
        public readonly string $messageId,
        public readonly bool $senderVerified
    ) {}

    /**
     * An email as its row has it: the sender's address in lower case
     * and their name, the subject, when the server took it in on the
     * site's clock, its Message-ID, and the server's own verdict on
     * the sender's address (auth pass).
     */
    public static function of(Mailbox $mailbox, MailItem $item): self
    {
        return new self(
            $mailbox,
            $item,
            strtolower(trim((string) ($item->from_address ?? ''))),
            (string) ($item->from_name ?? ''),
            (string) ($item->subject ?? ''),
            (string) ($item->received_at ?? ''),
            (string) ($item->internet_id ?? ''),
            (string) ($item->auth ?? '') === MailItem::AUTH_PASS
        );
    }

    // -- What it says

    /**
     * The email's own words, plain: fetched from its server on the
     * first ask and kept on its row from then on (BodyReader::keep()),
     * so a later ask, here or on the Mail page, visits no server. ''
     * while the server cannot be reached, asked again next time.
     */
    public function text(): string
    {
        if ($this->text !== null) {
            return $this->text;
        }

        if (!class_exists(BodyReader::class) || !class_exists(SafeHtml::class) || !BodyReader::keep($this->item)) {
            return '';
        }

        $words = (string) ($this->item->body_text ?? '');

        if ($words === '' && (string) ($this->item->body_html ?? '') !== '') {
            $words = SafeHtml::text((string) $this->item->body_html);
        }

        return $this->text = $words;
    }

    /**
     * The email's pictures and PDFs, each fetched from the server and
     * kept only where its first bytes prove it one, until the next
     * would take them past $most together. inline is false for each:
     * the row names the files a person would call attachments, and a
     * picture the email's own markup places is none of them
     * (Imap\MailStructure).
     *
     * @return list<array{name: string, type: string, bytes: string, inline: bool}> what the gate allows, each proved by its bytes, $most bytes in all
     */
    public function files(int $most = self::MOST_BYTES): array
    {
        if (isset($this->files[$most])) {
            return $this->files[$most];
        }

        if (!class_exists(Attachments::class)) {
            return [];
        }

        $item = $this->item;

        return $this->files[$most] = self::held(
            Attachments::of($item),
            Attachments::isKnown($item),
            $most,
            static fn (int $index, int $room): ?array => Attachments::fetch($item, $index, $room)
        );
    }

    /**
     * The rule files() keeps, apart from the fetching: a file the
     * gate opens to anyone is fetched, and kept where its bytes prove
     * a picture or a PDF and fit in what is left of $most. A file the
     * gate does not open is never fetched.
     *
     * @param list<array{index: int, name: string, type: string, size: int, kind: string}> $listed the row's files (Attachments::of())
     * @param callable(int, int): ?array{name: string, type: string, bytes: string} $fetch a file's bytes by its place, read to a bound
     * @return list<array{name: string, type: string, bytes: string, inline: bool}>
     */
    private static function held(array $listed, bool $known, int $most, callable $fetch): array
    {
        $room  = $most;
        $files = [];

        foreach ($listed as $file) {
            if ($room <= 0 || Attachments::gate($file, $known) !== Attachments::GATE_OPEN) {
                continue;
            }

            $fetched = $fetch((int) $file['index'], $room);
            $bytes   = is_array($fetched) ? (string) ($fetched['bytes'] ?? '') : '';
            $proved  = Attachments::typeOf($bytes);

            if ($proved === '' || strlen($bytes) > $room) {
                continue;
            }

            $files[] = ['name' => (string) $fetched['name'], 'type' => $proved, 'bytes' => $bytes, 'inline' => false];
            $room   -= strlen($bytes);
        }

        return $files;
    }
}

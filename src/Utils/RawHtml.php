<?php
// src/Utils/RawHtml.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use JsonSerializable;
use Stringable;

/**
 * A merge tag value that is markup by design.
 *
 * Most tag values are data: a client name, a reference number, a
 * reason typed by a client. Those are escaped on the way into an
 * HTML body. A few are markup produced by a builder that already
 * emits its own wrapper and escapes the untrusted content inside
 * it, and escaping those again prints their tags as text.
 *
 * Wrapping the value says so at the point it is built. The
 * substitution pass tests the type rather than consulting a list
 * of tag names, so a new builder is raw automatically and a new
 * plain tag stays escaped automatically. Nothing has to be kept
 * in sync.
 *
 * The type must survive the message queue. A queued notifier
 * stores its context as JSON, and a plain object would come back
 * from json_decode() as an array and lose the marking, escaping
 * the block on exactly the deferred path where that is hardest to
 * notice. jsonSerialize() writes a tagged envelope and hydrate()
 * reads it back.
 */
final class RawHtml implements JsonSerializable, Stringable
{
    /**
     * Envelope key for the JSON round trip. Prefixed so it cannot
     * collide with a merge tag name.
     */
    private const ENVELOPE_KEY = '__raw_html';

    private function __construct(private readonly string $html)
    {
    }

    /**
     * Mark a string as ready-to-render markup.
     *
     * The caller is asserting it has escaped whatever untrusted
     * content the markup carries.
     */
    public static function from(string $html): self
    {
        return new self($html);
    }

    /**
     * An absent block. Renders as nothing and stays raw, so a
     * conditional block can be switched off without the tag
     * printing as literal text.
     */
    public static function none(): self
    {
        return new self('');
    }

    public function html(): string
    {
        return $this->html;
    }

    public function isEmpty(): bool
    {
        return $this->html === '';
    }

    /**
     * Lets a builder compose with string concatenation and lets
     * the plain-text channel read the value without special
     * handling.
     */
    public function __toString(): string
    {
        return $this->html;
    }

    public function jsonSerialize(): array
    {
        return [self::ENVELOPE_KEY => $this->html];
    }

    /**
     * Rebuild a single value coming back from json_decode(),
     * returning it untouched when it is not an envelope.
     */
    public static function hydrate(mixed $value): mixed
    {
        if (
            is_array($value)
            && count($value) === 1
            && array_key_exists(self::ENVELOPE_KEY, $value)
            && is_string($value[self::ENVELOPE_KEY])
        ) {
            return new self($value[self::ENVELOPE_KEY]);
        }

        return $value;
    }

    /**
     * Rebuild every envelope in a decoded context array.
     *
     * Top level only: a context maps tag names to scalar values,
     * and the non-tag keys it also carries (channel, object ids)
     * are not envelopes.
     *
     * @param  array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function hydrateAll(array $context): array
    {
        foreach ($context as $key => $value) {
            $context[$key] = self::hydrate($value);
        }

        return $context;
    }
}

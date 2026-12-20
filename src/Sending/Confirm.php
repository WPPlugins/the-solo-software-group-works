<?php
// src/Sending/Confirm.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\SendAudience;

/**
 * Sorts the people a send was picked for by what reaches them, for
 * the confirm (MAIL.md, Part 25): who gets the email, who gets the
 * text, who gets nothing and why, and who the other channel would
 * reach in one press.
 *
 * The rules are the owner's. Both means both (decision 107): a
 * person either channel reaches gets the two, and one reached by one
 * gets that one. The other channel is offered only to a person with
 * no address at all on the channel picked (no email, or no phone),
 * where the other reaches them; a person who opted out is left out
 * and named, never offered (decision 108). Nothing switches unless
 * the person presses the offer (switch()). Nor is the other channel
 * offered when it has nothing to say (a campaign written for email
 * alone has no text): those people are named with their reason.
 *
 * Pure: the people come in as the audience answered them and go out
 * as the token keeps them, so the smoke proves the rules without
 * WordPress.
 */
final class Confirm
{
    /**
     * @param array<int, array{name: string, email_why: ?string, text_why: ?string}> $reach
     * @param list<string> $channels the box's answer
     * @param bool $offerable whether the other channel has words to send
     * @return array{people: array<int, list<string>>, offer: list<int>, offer_channel: string, left: array<int, array{name: string, why: string}>, missed: array<int, array{name: string, why: string}>, names: array<int, string>, picked: int}
     */
    public static function sort(array $reach, array $channels, bool $offerable = true): array
    {
        $email  = in_array('email', $channels, true);
        $text   = in_array('text', $channels, true);
        $people = [];
        $offer  = [];
        $left   = [];
        $missed = [];
        $names  = [];

        foreach ($reach as $id => $row) {
            $id         = (int) $id;
            $emailWhy   = $row['email_why'] ?? null;
            $textWhy    = $row['text_why'] ?? null;
            $names[$id] = (string) ($row['name'] ?? '');
            $gets       = [];

            if ($email && $emailWhy === null) {
                $gets[] = 'email';
            }

            if ($text && $textWhy === null) {
                $gets[] = 'text';
            }

            if ($gets !== []) {
                $people[$id] = $gets;

                // Both picked and one cannot reach them: named with
                // the reason, as whoever gets nothing is (MAIL.md,
                // Part 25, The confirm).
                if ($email && $text && count($gets) === 1) {
                    $missed[$id] = [
                        'name' => $names[$id],
                        'why'  => $gets === ['email']
                            ? 'Email only. ' . self::sentence((string) $textWhy)
                            : 'Text only. ' . self::sentence((string) $emailWhy),
                    ];
                }

                continue;
            }

            if ($offerable && $email && !$text && $textWhy === null && self::noAddress($emailWhy, 'email')) {
                $offer[] = $id;
                continue;
            }

            if ($offerable && $text && !$email && $emailWhy === null && self::noAddress($textWhy, 'text')) {
                $offer[] = $id;
                continue;
            }

            $left[$id] = ['name' => $names[$id], 'why' => self::why($emailWhy, $textWhy, $email, $text)];
        }

        return [
            'people'        => $people,
            'offer'         => $offer,
            'offer_channel' => $offer === [] ? '' : ($email ? 'text' : 'email'),
            'left'          => $left,
            'missed'        => $missed,
            'names'         => $names,
            'picked'        => count($reach),
        ];
    }

    /**
     * The offer pressed: the people it named get the other channel,
     * and the offer is spent.
     *
     * @param array{people: array<int, list<string>>, offer: list<int>, offer_channel: string} $sorted
     */
    public static function switch(array $sorted): array
    {
        foreach ($sorted['offer'] as $id) {
            $sorted['people'][(int) $id] = [$sorted['offer_channel']];
        }

        $sorted['offer']         = [];
        $sorted['offer_channel'] = '';

        return $sorted;
    }

    /**
     * The counts the confirm says: how many each channel reaches, of
     * how many were picked.
     *
     * @return array{email: int, text: int, picked: int, offer: int, left: int}
     */
    public static function counts(array $sorted): array
    {
        $email = 0;
        $text  = 0;

        foreach ($sorted['people'] as $channels) {
            $email += in_array('email', $channels, true) ? 1 : 0;
            $text  += in_array('text', $channels, true) ? 1 : 0;
        }

        return [
            'email'  => $email,
            'text'   => $text,
            'picked' => (int) $sorted['picked'],
            'offer'  => count($sorted['offer']),
            'left'   => count($sorted['left']),
        ];
    }

    /**
     * The channels the people fixed for a send are to get.
     *
     * @param array<int, list<string>> $people
     * @return list<string>
     */
    public static function channelsUsed(array $people): array
    {
        $used = [];

        foreach ($people as $channels) {
            foreach ((array) $channels as $channel) {
                $used[(string) $channel] = true;
            }
        }

        return array_keys($used);
    }

    /**
     * Whether a send's content has something to say on a channel: an
     * email needs a subject and a body, a text words or a picture.
     */
    public static function hasWords(SendContent $content, string $channel): bool
    {
        if ($channel === 'text') {
            return trim($content->bodyText) !== '' || $content->mediaFileIds !== [];
        }

        return trim($content->subject) !== '' && trim($content->bodyHtml) !== '';
    }

    /**
     * Whether a reason says the person has no address at all on the
     * channel: the audience's own words for it, or the same said
     * another way.
     */
    public static function noAddress(?string $why, string $channel): bool
    {
        if ($why === null) {
            return false;
        }

        if ($channel === 'email') {
            return $why === SendAudience::NO_EMAIL || preg_match('/^no e-?mail( address)?\.?$/i', trim($why)) === 1;
        }

        return $why === SendAudience::NO_PHONE || preg_match('/^no (phone|mobile)( number)?\.?$/i', trim($why)) === 1;
    }

    /** A reason as a sentence: "No phone" is "No phone." */
    private static function sentence(string $why): string
    {
        $why = trim($why);

        return $why === '' || str_ends_with($why, '.') ? $why : $why . '.';
    }

    /** Why a person gets nothing, in the words of the channels picked. */
    private static function why(?string $emailWhy, ?string $textWhy, bool $email, bool $text): string
    {
        $reasons = [];

        if ($email && $emailWhy !== null) {
            $reasons[] = $emailWhy;
        }

        // A reason both channels give (an opt-out of both) is said once.
        if ($text && $textWhy !== null && !in_array(strtolower($textWhy), array_map('strtolower', $reasons), true)) {
            $reasons[] = $reasons === [] ? $textWhy : lcfirst($textWhy);
        }

        return $reasons === [] ? 'Nothing reaches them.' : implode(', and ', $reasons);
    }
}

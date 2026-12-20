<?php
// src/Components/SendFlow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Sending\Sends;

/**
 * The sheets every send walks through (MAIL.md, Part 25, One way to
 * send), drawn once by the admin layout and empty: the box that asks
 * Email, Text or Both, the picker for a list, and the confirm. The
 * email step is the email modal in a send's mode (MailCompose) and
 * the text step is x-tssg.text-compose; send.js (TSSGSend.start())
 * fills each with what SendHandler answers and walks the person from
 * one to the next on the page Send was pressed on.
 *
 * Drawn for a person who may send any kind (Sends::offered()), on
 * every page, because a Send is drawn on many: a record's sidebar, a
 * campaign, a list's header, the email modal. Sending as the business
 * needs no mailbox of the person's own, so this never asks for one.
 *
 * box() and confirm() draw the two bodies both editions use; the
 * picker's is Sending\Picker's, which the paid build carries.
 *
 * Usage, once, in the admin layout:
 *   <x-tssg.send-flow />
 */
class SendFlow extends Component
{
    public const BOX_SHEET     = 'tssg-send-box';
    public const PICKER_SHEET  = 'tssg-send-picker';
    public const CONFIRM_SHEET = 'tssg-send-confirm';

    /** How many names the confirm lists under one line before it says how many more. */
    private const NAMES_SHOWN = 40;

    public function shouldRender(): bool
    {
        return Sends::offered();
    }

    public function render(): string
    {
        return 'admin.components.send-flow';
    }

    // -- The bodies

    /**
     * The box: Email, Text or Both, starting on the kind's start.
     *
     * @param array{can: list<string>, start: list<string>} $channels
     */
    public static function box(string $label, array $channels): string
    {
        $start = count($channels['start']) > 1 ? 'both' : (string) ($channels['start'][0] ?? 'email');

        return (string) tssg_works_render_view('admin.modules.sending.send-box', [
            'label'   => $label,
            'choices' => [
                ['value' => 'email', 'label' => 'Email', 'note' => 'An email to each person it can reach.'],
                ['value' => 'text', 'label' => 'Text', 'note' => 'A text from the business\'s number, to each person who agreed to texts.'],
                ['value' => 'both', 'label' => 'Both', 'note' => 'The two to whoever can get both, and the one to whoever can get one.'],
            ],
            'start'   => $start,
        ]);
    }

    /**
     * The confirm: what each channel reaches of those picked, the
     * offer, who is left out and why, the notes, then Send or a time.
     *
     * @param list<string> $channels
     * @param array{people: array<int, list<string>>, offer: list<int>, offer_channel: string, left: array<int, array{name: string, why: string}>, missed?: array<int, array{name: string, why: string}>, names: array<int, string>, picked: int} $sorted
     * @param list<string> $notes
     */
    public static function confirm(array $channels, array $sorted, array $notes, bool $canSchedule): string
    {
        $email    = 0;
        $text     = 0;
        $tomorrow = current_datetime()->modify('+1 day');

        foreach ($sorted['people'] as $got) {
            $email += in_array('email', $got, true) ? 1 : 0;
            $text  += in_array('text', $got, true) ? 1 : 0;
        }

        $offer  = count($sorted['offer']);
        $left   = array_values($sorted['left']);
        $missed = array_values($sorted['missed'] ?? []);

        return (string) tssg_works_render_view('admin.modules.sending.send-confirm', [
            'lines'       => array_values(array_filter([
                in_array('email', $channels, true) ? 'Email reaches ' . $email . ' of ' . $sorted['picked'] : '',
                in_array('text', $channels, true) ? 'Text reaches ' . $text . ' of ' . $sorted['picked'] : '',
            ])),
            'offerLine'   => match ($sorted['offer_channel']) {
                'text'  => $offer . ($offer === 1 ? ' has no email but can be texted:' : ' have no email but can be texted:'),
                'email' => $offer . ($offer === 1 ? ' has no phone but can be emailed:' : ' have no phone but can be emailed:'),
                default => '',
            },
            'offerNames'  => self::names(array_map(static fn(int $id): string => (string) ($sorted['names'][$id] ?? ''), $sorted['offer'])),
            'offerButton' => $sorted['offer_channel'] === 'email'
                ? 'Send ' . ($offer === 1 ? 'this one' : 'these ' . $offer) . ' the email instead'
                : 'Send ' . ($offer === 1 ? 'this one' : 'these ' . $offer) . ' the text instead',
            'left'        => array_slice($left, 0, self::NAMES_SHOWN),
            'leftMore'    => max(0, count($left) - self::NAMES_SHOWN),
            'missed'      => array_slice($missed, 0, self::NAMES_SHOWN),
            'missedMore'  => max(0, count($missed) - self::NAMES_SHOWN),
            'notes'       => $notes,
            'nobody'      => $sorted['people'] === [],
            'canSchedule' => $canSchedule,
            'day'         => $tomorrow->format('Y-m-d'),
            'time'        => '08:00',
            'today'       => current_datetime()->format('Y-m-d'),
        ]);
    }

    /** Names in a sentence, the list cut short past NAMES_SHOWN: "Ava, Ben and 3 more". */
    private static function names(array $names): string
    {
        $names = array_values(array_filter($names, static fn(string $name): bool => $name !== ''));
        $more  = count($names) - self::NAMES_SHOWN;
        $shown = array_slice($names, 0, self::NAMES_SHOWN);

        if ($more > 0) {
            return implode(', ', $shown) . ' and ' . $more . ' more';
        }

        $last = array_pop($shown);

        return $shown === [] ? (string) $last : implode(', ', $shown) . ' and ' . $last;
    }
}

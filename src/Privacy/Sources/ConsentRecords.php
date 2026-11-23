<?php
// src/Privacy/Sources/ConsentRecords.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Privacy\Sources;

defined('ABSPATH') || exit;

use TSSG\Works\Privacy\PersonalData;
use TSSG\Works\Privacy\PrivacyTools;
use TSSG\Works\Privacy\Subject;
use TSSG\Works\Repository\ConsentRecordRepository;

/**
 * The consent ledger (CONSENT_LEDGER.md): every agreement to texts or
 * marketing email and every request to stop, with the address, the
 * browser and the words the person was shown. It is exported whole
 * and never erased: it is the business's proof of what the person
 * chose, and an opt-out erased would let the messages it stopped
 * start again.
 */
final class ConsentRecords implements PersonalData
{
    public static function key(): string
    {
        return 'consent';
    }

    public static function label(): string
    {
        return __('Works consent records', 'the-solo-software-group-works');
    }

    public static function identify(string $email): array
    {
        $phones = [];
        foreach ((new ConsentRecordRepository())->forPerson($email, []) as $row) {
            $phones[] = (string) ($row->subject_phone_clean ?? '');
        }

        return ['phones' => $phones];
    }

    public static function export(Subject $subject): array
    {
        $group = __('Consent records', 'the-solo-software-group-works');
        $items = [];

        foreach ((new ConsentRecordRepository())->forPerson($subject->email, $subject->phones) as $row) {
            $items[] = PrivacyTools::item('tssg-works-consent', $group, 'tssg-works-consent-' . (int) $row->id, [
                __('Consent', 'the-solo-software-group-works')     => $row->typeLabel(),
                __('Event', 'the-solo-software-group-works')       => $row->eventLabel(),
                __('How', 'the-solo-software-group-works')         => $row->methodLabel(),
                __('When', 'the-solo-software-group-works')        => $row->occurred_at,
                __('Name', 'the-solo-software-group-works')        => $row->subject_name,
                __('Email', 'the-solo-software-group-works')       => $row->subject_email,
                __('Phone', 'the-solo-software-group-works')       => $row->subject_phone,
                __('IP address', 'the-solo-software-group-works')  => $row->ip,
                __('Browser', 'the-solo-software-group-works')     => $row->user_agent,
                __('Words shown', 'the-solo-software-group-works') => $row->disclosure_text,
            ]);
        }

        return $items;
    }

    public static function erase(Subject $subject): array
    {
        $count = count((new ConsentRecordRepository())->forPerson($subject->email, $subject->phones));
        if ($count === 0) {
            return ['removed' => 0, 'retained' => 0, 'messages' => []];
        }

        return [
            'removed'  => 0,
            'retained' => $count,
            'messages' => [sprintf(
                /* translators: %d: number of consent records */
                _n(
                    '%d consent record was kept: it is the proof of what was agreed to and of any request to stop, and an opt-out erased would let the messages it stopped start again.',
                    '%d consent records were kept: they are the proof of what was agreed to and of any request to stop, and an opt-out erased would let the messages it stopped start again.',
                    $count,
                    'the-solo-software-group-works'
                ),
                $count
            )],
        ];
    }

    public static function policy(): string
    {
        return '<h3>' . esc_html__('Consent to messages', 'the-solo-software-group-works') . '</h3><p>'
            . esc_html__('When you agree to receive text messages or marketing email, or ask for them to stop, a record is kept of what you chose, how and when, the IP address and browser you used, and the words you were shown. It is kept for as long as the site uses Works, as proof of your choice, and is not removed when other personal data is erased.', 'the-solo-software-group-works')
            . '</p>';
    }
}

<?php
// src/Privacy/Sources/MessageRecords.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Privacy\Sources;

defined('ABSPATH') || exit;

use TSSG\Works\Privacy\PersonalData;
use TSSG\Works\Privacy\PrivacyTools;
use TSSG\Works\Privacy\Subject;
use TSSG\Works\Repository\ActivityLogRepository;
use TSSG\Works\Repository\InboundSmsLogRepository;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * What core logs about a person's messages and their own actions: the
 * emails and texts sent to them (the message log, by their address
 * and by each record the address is), the texts they sent (the
 * inbound log, by their numbers; the free build carries none), and
 * what they did on a page a document's link opened, with the address
 * it came from (the activity log, by the clients the address is).
 * These are working logs that CleanupMessageLogs deletes after the
 * log retention days anyway, so an erasure deletes the person's rows
 * at once.
 */
final class MessageRecords implements PersonalData
{
    public static function key(): string
    {
        return 'messages';
    }

    public static function label(): string
    {
        return __('Works messages and activity', 'the-solo-software-group-works');
    }

    public static function identify(string $email): array
    {
        return [];
    }

    public static function export(Subject $subject): array
    {
        $items = [];

        $group = __('Messages sent', 'the-solo-software-group-works');
        foreach ((new MessageLogRepository())->forPerson($subject->email, $subject->records) as $row) {
            $items[] = PrivacyTools::item('tssg-works-messages', $group, 'tssg-works-message-' . (int) $row->id, [
                __('When', 'the-solo-software-group-works')    => $row->sent_at ?: $row->created_at,
                __('Sent by', 'the-solo-software-group-works') => $row->type === 'email' ? __('Email', 'the-solo-software-group-works') : __('Text message', 'the-solo-software-group-works'),
                __('To', 'the-solo-software-group-works')      => $row->type === 'email' ? $row->recipient_email : $row->recipient_phone,
                __('Subject', 'the-solo-software-group-works') => $row->subject_rendered,
                __('Message', 'the-solo-software-group-works') => $row->body_rendered,
            ]);
        }

        if (class_exists(InboundSmsLogRepository::class)) {
            $group = __('Texts received', 'the-solo-software-group-works');
            foreach ((new InboundSmsLogRepository())->fromPhones($subject->phones) as $row) {
                $items[] = PrivacyTools::item('tssg-works-texts', $group, 'tssg-works-text-' . (int) $row->id, [
                    __('When', 'the-solo-software-group-works')    => $row->received_at,
                    __('From', 'the-solo-software-group-works')    => $row->from_phone,
                    __('Message', 'the-solo-software-group-works') => $row->body,
                ]);
            }
        }

        $group = __('Activity', 'the-solo-software-group-works');
        foreach ((new ActivityLogRepository())->byClientActors($subject->clientIds) as $row) {
            $items[] = PrivacyTools::item('tssg-works-activity', $group, 'tssg-works-activity-' . (int) $row->id, [
                __('When', 'the-solo-software-group-works')       => $row->created_at,
                __('What', 'the-solo-software-group-works')       => $row->description,
                __('IP address', 'the-solo-software-group-works') => $row->ip_address,
            ]);
        }

        return $items;
    }

    public static function erase(Subject $subject): array
    {
        $removed = (new MessageLogRepository())->deleteForPerson($subject->email, $subject->records)
            + (new ActivityLogRepository())->deleteByClientActors($subject->clientIds);

        if (class_exists(InboundSmsLogRepository::class)) {
            $removed += (new InboundSmsLogRepository())->deleteFromPhones($subject->phones);
        }

        if ($removed === 0) {
            return ['removed' => 0, 'retained' => 0, 'messages' => []];
        }

        return [
            'removed'  => $removed,
            'retained' => 0,
            'messages' => [sprintf(
                /* translators: %d: number of log entries */
                _n(
                    '%d logged message or action was deleted.',
                    '%d logged messages and actions were deleted.',
                    $removed,
                    'the-solo-software-group-works'
                ),
                $removed
            )],
        ];
    }

    public static function policy(): string
    {
        $days = Settings::int(SettingKeys::LOG_RETENTION_DAYS, 90);

        $kept = $days > 0
            ? sprintf(
                /* translators: %d: number of days */
                _n(
                    'These logs are deleted after %d day, or when you ask for your data to be erased.',
                    'These logs are deleted after %d days, or when you ask for your data to be erased.',
                    $days,
                    'the-solo-software-group-works'
                ),
                $days
            )
            : __('These logs are kept until the business deletes them, or until you ask for your data to be erased.', 'the-solo-software-group-works');

        return '<h3>' . esc_html__('Messages and activity', 'the-solo-software-group-works') . '</h3><p>'
            . esc_html__('When this site emails or texts you, a copy of what was sent, to whom and when is kept, as are the text messages you send back and what you do on the pages its messages link to, such as viewing, signing or paying, with the IP address it came from.', 'the-solo-software-group-works')
            . ' ' . esc_html($kept) . '</p>';
    }
}

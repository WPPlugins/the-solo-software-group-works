<?php
// src/Mail/Correspondence.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\MailController;
use TSSG\Works\Controllers\Admin\Messaging\InboundSmsLogViewController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\InboundSmsLog;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Model\MailThread;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Repository\EmailMessageRepository;
use TSSG\Works\Repository\InboundSmsLogRepository;
use TSSG\Works\Repository\MailItemRepository;
use TSSG\Works\Repository\MailThreadRepository;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Repository\MmsMessageRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;

/**
 * A record's Conversation panel (MAIL.md, Part 11, and decisions 211
 * and 212), as x-tssg.correspondence draws it: the record's
 * conversations, one row each, then its automatic emails and its
 * texts, each a group of its own.
 *
 * A party, a client, a vendor or a person in the address book: a
 * record with an address or a phone of its own. Its conversations are
 * the ones filed on it, its automatic emails what Works sent to it,
 * and its texts what was sent to its number and what came from it
 * (InboundSmsLog). A record mail is only about (a proposal, an
 * invoice, a job) has what was filed on it: its conversations and the
 * sends that name it as what they were about. A client is both, since
 * the CRM files mail on it too.
 *
 * Who sees what is decision 211, which replaced decision 10's follow
 * the record. Nobody sees any of it who may not open the record. An
 * email a person wrote, or one that came in, is shown only to someone
 * who may also open the mailbox it went through: a shared mailbox's
 * members and the Works Admins, and a work email's own holder, an
 * admin only while they have taken it over (Mailbox::canActOn()). A
 * hidden email leaves no row and no count. What Works sent on its own,
 * the business's copies among it, and the texts are the record's, so
 * whoever may open the record sees them.
 *
 * The conversations are the Mail page's own list narrowed to the
 * record (MailThreadRepository::listed() with filed), so the panel's
 * count is the list See all opens. An email written here that is in
 * no conversation, every one in the free edition, which reads no
 * mailbox (Part 22), is a row of its own. A send the record's own
 * Activity lists already (AbstractApp::mailRecords()' logged, an
 * invoice's Sent) is left out, and an automatic send the sync met
 * again in a Sent folder is drawn as its conversation, not twice.
 * A row opens what the viewer may open: the conversation on the Mail
 * page, else the Messages log's view of a send, else nothing.
 *
 * An email's words go to no model and no log, and the panel shows a
 * text's words cut short and an email's subject, never a body.
 */
final class Correspondence
{
    /** The most rows a group of the panel reads. */
    public const MOST = 50;

    /** The conversations the panel shows before See all (decision 212). */
    public const SHOWN = 3;

    /** How much of a text's words a row shows. */
    public const SNIPPET_LENGTH = 160;

    // -- The panel

    /**
     * What a record's Conversation panel draws for a viewer (decisions
     * 211 and 212): the newest $most conversations they may see and
     * how many there are, the Mail page narrowed to the record where
     * the build has it, and the automatic emails and texts, newest
     * first. Empty for a viewer who may not open the record.
     *
     * The free edition has no Mail page, so every row it has is
     * answered, and the panel shows the rest in place.
     *
     * @return array{conversations: list<array{who: string, subject: string, at: string, unread: bool, emails: int, url: string}>, total: int, more: string, automatic: list<array{who: string, subject: string, at: string, url: string}>, texts: list<array{who: string, words: string, at: string, url: string, incoming: bool}>}
     */
    public static function panel(object $record, int $viewerId, int $most = self::SHOWN): array
    {
        $panel = ['conversations' => [], 'total' => 0, 'more' => '', 'automatic' => [], 'texts' => []];

        if (!self::mayOpen($record, $viewerId)) {
            return $panel;
        }

        $most      = max(1, min($most, self::MOST));
        $model     = get_class($record);
        $id        = (int) $record->id;
        $party     = self::isParty($record);
        $addresses = $party ? self::addressesOf($record) : [];
        $boxes     = array_map(static fn (object $mailbox): int => (int) $mailbox->id, Mailboxes::openTo($viewerId));
        $reads     = self::reads();
        $logs      = (new MessageLogRepository())->sentFor($model, $id, $party, $addresses, self::MOST);

        [$rows, $total] = $reads ? self::conversations($record, $boxes, $most) : [[], 0];

        $written = self::written($model, $id, $logs, $boxes, $reads, $viewerId);
        $rows    = array_merge($rows, $written);

        usort($rows, static fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

        $panel['conversations'] = array_slice($rows, 0, $reads ? $most : self::MOST);
        $panel['total']         = $total + count($written);
        $panel['more']          = $reads ? MailController::filedUrl($record) : '';

        [$panel['automatic'], $panel['texts']] = self::sends($record, $logs, $boxes, $reads, $viewerId);

        if ($party) {
            $panel['texts'] = array_merge($panel['texts'], self::texts($record, $model, $id, $addresses, $viewerId));

            usort($panel['texts'], static fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

            $panel['texts'] = array_slice($panel['texts'], 0, self::MOST);
        }

        return $panel;
    }

    /**
     * Whether a person may open a record, and so read its panel: the
     * grant of the app that owns its class, the tier its model asks,
     * and the row's own answer for a record that keeps people to their
     * own rows. What of it they then see is decision 211's.
     */
    public static function mayOpen(object $record, int $viewerId): bool
    {
        if (!$record instanceof AbstractModel || (int) ($record->id ?? 0) <= 0 || $viewerId <= 0) {
            return false;
        }

        $class = get_class($record);

        return Apps::holds($class, $viewerId)
            && user_can($viewerId, Access::capabilityForModel($class))
            && Access::canActOn($record, 'view', $viewerId);
    }

    /**
     * The conversation a row of the Messages log belongs to, on the
     * Mail page, where it has one the viewer may open, else '' (Part
     * 16: a row that is part of a conversation links to it). An email
     * a person wrote names its own row; an automatic send is found by
     * the Message-ID it left under, where the sync met it again.
     */
    public static function conversationOf(MessageLog $log, int $viewerId): string
    {
        if (!class_exists(MailController::class)) {
            return '';
        }

        $item = null;

        if ((string) $log->source_type === MessageLog::SOURCE_MAIL && (int) $log->source_id > 0) {
            $item = MailItem::find((int) $log->source_id);
        } elseif ((string) ($log->internet_id ?? '') !== '') {
            foreach ((new MailItemRepository())->ofInternetId((string) $log->internet_id) as $found) {
                if ((int) ($found->thread_id ?? 0) > 0) {
                    $item = $found;
                    break;
                }
            }
        }

        $thread = $item instanceof MailItem && (int) ($item->thread_id ?? 0) > 0 ? MailThread::find((int) $item->thread_id) : null;

        return $thread instanceof MailThread ? self::conversationUrl($thread, $viewerId) : '';
    }

    // -- What is read

    /**
     * Whether the build reads mail and the license allows it:
     * conversations, and the Mail page they open on. What a page says
     * of the Mail page or of mail that came in asks this first, so the
     * free edition, which reads no mailbox, names neither (MAIL.md,
     * decision 219).
     */
    public static function reads(): bool
    {
        return class_exists(MailController::class) && Access::available(Access::FEATURE_MAIL);
    }

    /**
     * The newest conversations filed on the record in the mailboxes the
     * viewer opens, wherever they stand but Spam and the Trash, and how
     * many there are: the Mail page's list narrowed to the record
     * (decision 213), so See all opens the list the count is of.
     *
     * @param list<int> $boxes
     * @return array{0: list<array{who: string, subject: string, at: string, unread: bool, emails: int, url: string}>, 1: int}
     */
    private static function conversations(AbstractModel $record, array $boxes, int $most): array
    {
        $listed = (new MailThreadRepository())->listed(
            ['mailboxes' => $boxes, 'filed' => ['model' => get_class($record), 'id' => (int) $record->id], 'search' => ''],
            1,
            $most
        );

        $counts = (new MailItemRepository())->countsIn(array_map(static fn (MailThread $thread): int => (int) $thread->id, $listed['items']));
        $rows   = [];

        foreach ($listed['items'] as $thread) {
            $rows[] = [
                'who'     => (string) ($thread->last_from ?? '') !== '' ? (string) $thread->last_from : '(unknown sender)',
                'subject' => $thread->displayTitle(),
                'at'      => (string) $thread->last_item_at,
                'unread'  => (int) $thread->unread > 0,
                'emails'  => max(1, $counts[(int) $thread->id] ?? 0),
                'url'     => add_query_arg(['thread' => (int) $thread->id], MailController::filedUrl($record)),
            ];
        }

        return [$rows, (int) $listed['total']];
    }

    /**
     * The emails written here to or about the record that no listed
     * conversation holds, each a row of its own: every one in the free
     * edition, and in the paid one an email that was never placed in a
     * conversation. Only from a mailbox the viewer opens (decision
     * 211). One whose own row is no longer to hand is drawn once from
     * the first of its log rows, which name the mailbox it left from.
     *
     * @param MessageLog[] $logs
     * @param list<int>    $boxes
     * @return list<array{who: string, subject: string, at: string, unread: bool, emails: int, url: string}>
     */
    private static function written(string $model, int $id, array $logs, array $boxes, bool $reads, int $viewerId): array
    {
        $logOf = [];

        foreach ($logs as $log) {
            if ((string) $log->source_type === MessageLog::SOURCE_MAIL && (int) $log->source_id > 0) {
                $logOf[(int) $log->source_id] ??= $log;
            }
        }

        $rows  = [];
        $found = [];

        foreach ((new MailItemRepository())->sentAbout($model, $id, array_keys($logOf), self::MOST) as $item) {
            $found[(int) $item->id] = true;

            if (!in_array((int) $item->mailbox_id, $boxes, true) || ($reads && (int) ($item->thread_id ?? 0) > 0)) {
                continue;
            }

            $log    = $logOf[(int) $item->id] ?? null;
            $rows[] = [
                'who'     => (string) ($item->from_name ?: $item->from_address),
                'subject' => (string) ($item->subject ?? '') !== '' ? (string) $item->subject : '(no subject)',
                'at'      => (string) ($item->sent_at ?: ($item->received_at ?: $item->created_at)),
                'unread'  => false,
                'emails'  => 1,
                'url'     => $log !== null ? self::logUrl($log, $viewerId) : '',
            ];
        }

        foreach ($logOf as $itemId => $log) {
            if (isset($found[$itemId]) || $reads || !in_array((int) ($log->mailbox_id ?? 0), $boxes, true)) {
                continue;
            }

            $sender = (int) ($log->sender_user_id ?? 0);
            $rows[] = [
                'who'     => $sender > 0 ? UserSettings::displayName($sender) : self::business(),
                'subject' => (string) ($log->subject_rendered ?? '') !== '' ? (string) $log->subject_rendered : '(no subject)',
                'at'      => (string) ($log->sent_at ?: $log->created_at),
                'unread'  => false,
                'emails'  => 1,
                'url'     => self::logUrl($log, $viewerId),
            ];
        }

        return $rows;
    }

    /**
     * What Works sent to or about the record on its own, by kind: its
     * automatic emails and the texts it sent, the newest first, which
     * whoever may open the record sees (decision 211). A send the
     * record's Activity lists already is left out (logged), and so is
     * an automatic email the sync met again in a Sent folder of a
     * mailbox the viewer opens, whose conversation stands for it.
     *
     * @param MessageLog[] $logs
     * @param list<int>    $boxes
     * @return array{0: list<array{who: string, subject: string, at: string, url: string}>, 1: list<array{who: string, words: string, at: string, url: string, incoming: bool}>}
     */
    private static function sends(object $record, array $logs, array $boxes, bool $reads, int $viewerId): array
    {
        $logged   = self::loggedIds($record);
        $own      = array_values(array_filter($logs, static fn (MessageLog $log): bool => (string) $log->source_type !== MessageLog::SOURCE_MAIL));
        $threaded = $reads
            ? (new MailItemRepository())->threadedAmong(array_map(static fn (MessageLog $log): string => (string) ($log->internet_id ?? ''), $own), $boxes)
            : [];
        $emails   = [];
        $texts    = [];

        foreach ($own as $log) {
            $text   = (string) $log->type === 'mms';
            $sender = (int) ($log->sender_user_id ?? 0);
            $who    = $sender > 0 ? UserSettings::displayName($sender) : self::business();
            $at     = (string) ($log->sent_at ?: $log->created_at);

            if (in_array((string) $log->source_type, ['', MessageLog::SOURCE_NOTIFIER], true)
                && in_array((int) $log->message_id, $logged[$text ? 'mms' : 'email'], true)
            ) {
                continue;
            }

            if ($text) {
                $texts[] = [
                    'who'      => $who,
                    'words'    => self::clip((string) ($log->body_rendered ?? '')),
                    'at'       => $at,
                    'url'      => self::logUrl($log, $viewerId),
                    'incoming' => false,
                ];
                continue;
            }

            if (isset($threaded[strtolower((string) ($log->internet_id ?? ''))])) {
                continue;
            }

            $emails[] = [
                'who'     => $who,
                'subject' => (string) ($log->subject_rendered ?? '') !== '' ? (string) $log->subject_rendered : '(no subject)',
                'at'      => $at,
                'url'     => self::logUrl($log, $viewerId),
            ];
        }

        return [$emails, $texts];
    }

    /**
     * The notifiers whose sends the record's own Activity lists, by the
     * id of each version, email and text, as the Messages log names a
     * send's notifier (Filing::loggedOf(), decision 212).
     *
     * @return array{email: list<int>, mms: list<int>}
     */
    private static function loggedIds(object $record): array
    {
        $ids = ['email' => [], 'mms' => []];

        foreach (Filing::loggedOf($record) as $slug) {
            $email = (new EmailMessageRepository())->findBySlug($slug, 'email');
            $text  = (new MmsMessageRepository())->findBySlug($slug, 'mms');

            if ($email !== null) {
                $ids['email'][] = (int) $email->id;
            }

            if ($text !== null) {
                $ids['mms'][] = (int) $text->id;
            }
        }

        return $ids;
    }

    /**
     * The texts a party sent: from one of its numbers, or, for a
     * client, matched to it by the inbound log. A text from the
     * party's own number is said by the party; one from another
     * number matched to it, a contact's, names that number.
     *
     * @param list<string> $addresses
     * @return list<array{who: string, words: string, at: string, url: string, incoming: bool}>
     */
    private static function texts(object $record, string $model, int $id, array $addresses, int $viewerId): array
    {
        if (!class_exists(InboundSmsLogRepository::class)) {
            return [];
        }

        $phones   = self::phonesOf($record);
        $clientId = self::isClient($model, $id, $addresses) ? $id : 0;
        $name     = method_exists($record, 'displayTitle') ? (string) $record->displayTitle() : '';
        $rows     = [];

        foreach ((new InboundSmsLogRepository())->forTimeline($phones, $clientId, self::MOST) as $text) {
            $own = in_array((string) $text->from_phone_clean, $phones, true);

            $rows[] = [
                'who'      => $own && $name !== '' ? $name : (string) $text->from_phone,
                'words'    => self::clip((string) $text->body),
                'at'       => (string) ($text->received_at ?: $text->created_at),
                'url'      => self::textUrl($text, $viewerId),
                'incoming' => true,
            ];
        }

        return $rows;
    }

    // -- Where a row leads

    /** The conversation on the Mail page, where the viewer may open it. */
    private static function conversationUrl(MailThread $thread, int $viewerId): string
    {
        if (!class_exists(MailController::class) || !Access::canActOn($thread, 'view', $viewerId)) {
            return '';
        }

        return add_query_arg([
            'page'    => MailController::SLUG,
            'mailbox' => (int) $thread->mailbox_id,
            'thread'  => (int) $thread->id,
        ], admin_url('admin.php'));
    }

    /** The Messages log's view of a send, where the viewer may open the log. */
    private static function logUrl(MessageLog $log, int $viewerId): string
    {
        if (!user_can($viewerId, Access::capabilityForModel(MessageLog::class))) {
            return '';
        }

        return add_query_arg(['page' => 'tssg-sent-log-view', 'id' => (int) $log->id], admin_url('admin.php'));
    }

    /** The inbound log's view of a text, where the build has it and the viewer may open the log. */
    private static function textUrl(InboundSmsLog $text, int $viewerId): string
    {
        if (!class_exists(InboundSmsLogViewController::class) || !user_can($viewerId, Access::capabilityForModel(InboundSmsLog::class))) {
            return '';
        }

        return add_query_arg(['page' => 'tssg-inbound-log-view', 'id' => (int) $text->id], admin_url('admin.php'));
    }

    // -- Who a record is

    /**
     * Whether a record is a party, one mail is written to, so its
     * timeline also holds what was sent to its address and the texts
     * from its number: it has an address or a phone of its own. A
     * quote, a job or an invoice has neither, even where an app files
     * mail on it (mailRecords()), and a client has both.
     */
    private static function isParty(object $record): bool
    {
        return self::addressesOf($record) !== [] || self::phonesOf($record) !== [];
    }

    /**
     * A party's addresses, lower case: the one its email goes to and
     * its own, where these differ (a business's primary contact).
     *
     * @return list<string>
     */
    private static function addressesOf(object $record): array
    {
        $found = [];

        foreach ([method_exists($record, 'recipientEmail') ? $record->recipientEmail() : null, $record->email ?? null] as $address) {
            $address = strtolower(trim((string) $address));

            if ($address !== '' && is_email($address)) {
                $found[$address] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * A party's numbers as the inbound log keeps a number, digits
     * only, each with and without the country code a North American
     * number is written with, as the CRM matches a number.
     *
     * @return list<string>
     */
    private static function phonesOf(object $record): array
    {
        $found = [];

        foreach ([method_exists($record, 'recipientPhone') ? $record->recipientPhone() : null, $record->phone ?? null] as $phone) {
            $digits = (string) preg_replace('/\D+/', '', (string) $phone);

            if (strlen($digits) < 7) {
                continue;
            }

            $found[$digits] = true;

            if (strlen($digits) === 10) {
                $found['1' . $digits] = true;
            } elseif (strlen($digits) === 11 && str_starts_with($digits, '1')) {
                $found[substr($digits, 1)] = true;
            }
        }

        return array_map('strval', array_keys($found));
    }

    /**
     * Whether the party is a client, as the apps' parties answer for
     * one of its addresses: the inbound log matches a text to the
     * clients its number belongs to by their ids, and an id alone
     * would name a vendor or a person of the same number too.
     *
     * @param list<string> $addresses
     */
    private static function isClient(string $model, int $id, array $addresses): bool
    {
        foreach ($addresses === [] ? [] : Parties::byAddress($addresses) as $parties) {
            foreach ($parties as $party) {
                if ($party['kind'] === Parties::KIND_CLIENT && (int) $party['id'] === $id && strcasecmp(ltrim((string) $party['model'], '\\'), $model) === 0) {
                    return true;
                }
            }
        }

        return false;
    }

    // -- Words

    /** An email's or a text's words as a row shows them: plain, on one line, cut short. */
    private static function clip(string $words): string
    {
        $words = html_entity_decode(wp_strip_all_tags($words), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $words = trim((string) preg_replace('/\s+/u', ' ', $words));

        if (mb_strlen($words, 'UTF-8') <= self::SNIPPET_LENGTH) {
            return $words;
        }

        return rtrim(mb_substr($words, 0, self::SNIPPET_LENGTH - 3, 'UTF-8')) . '...';
    }

    /** Who an automatic send is from: the From name automatic mail carries. */
    private static function business(): string
    {
        return Settings::string(SettingKeys::EMAIL_FROM_NAME, '') ?: (Settings::companyName() ?: Settings::siteTitle());
    }
}

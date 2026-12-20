<?php
// src/Handlers/SendHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// exception is caught by the AJAX dispatch envelope and returned as JSON;
// it is never written into HTML.

use DateTimeImmutable;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Components\MailCompose;
use TSSG\Works\Components\SendFlow;
use TSSG\Works\Components\TextCompose;
use TSSG\Works\Contracts\SendAudience;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Sending\Confirm;
use TSSG\Works\Sending\Picker;
use TSSG\Works\Sending\SendContent;
use TSSG\Works\Sending\SendKind;
use TSSG\Works\Sending\SendRequest;
use TSSG\Works\Sending\Sends;
use TSSG\Works\Sending\SendTokens;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Utils\EmailBody;
use TSSG\Works\Utils\Lock;

/**
 * One way to send (MAIL.md, Part 25): every send's steps, whatever
 * its kind. The box asks Email, Text or Both; the picker lists the
 * audience's people for a list; the email and text steps keep what
 * the person changes as they type (decision 110); the confirm sorts
 * who gets what and fixes it under a token (decision 109); Send names
 * the token, and the kind sends.
 *
 * Every action names its kind, subject and options, and is asked
 * again each time: the kind's tier, its feature, the owning app's
 * grant (Sends::allowed()) and the subject's own row
 * (Access::canActOn()). The handler's own floor is the core tier
 * (Access::HANDLER_CAPS); a kind may ask more. Go asks the token,
 * which holds the people as the confirm left them, and refuses a
 * request that posts a list beside it.
 *
 * Both editions keep it. The picker (Sending\Picker) and the text
 * step (TextCompose) are the paid build's, reached behind
 * class_exists(), and the free build has no kind that asks for them.
 */
final class SendHandler extends AbstractAjaxHandler
{
    /** People a page of the picker. */
    public const PER_PAGE = 25;

    /** The most people one send fixes. */
    public const MOST = 5000;

    /** The lock one Send holds on its token while the kind sends, and how long it may. */
    private const GO_LOCK     = 'tssg_works_send_go_';
    private const GO_LOCK_TTL = 300;

    protected static function nonceAction(): string
    {
        return 'tssg_send';
    }

    protected static function actions(): array
    {
        return [
            'tssg_send_start'   => 'start',
            'tssg_send_people'  => 'people',
            'tssg_send_keep'    => 'keep',
            'tssg_send_forget'  => 'forget',
            'tssg_send_confirm' => 'confirm',
            'tssg_send_switch'  => 'switch',
            'tssg_send_go'      => 'go',
            'tssg_send_preview' => 'preview',
            'tssg_send_blocks'  => 'blocks',
        ];
    }

    // -- The send opens

    /**
     * POST: kind, subject_model, subject_id, options; pick, for the
     * email modal's Client picker, whose picker takes its picks on to
     * To (Mail\Copies). What the send can go as and starts as, what
     * it says (the kept edits where the person left some), and each
     * step's body, the picker's filters sheet among them.
     */
    public static function start(): array
    {
        [$class, $subject, $options] = self::target();

        $userId   = get_current_user_id();
        $channels = Sends::channels($class, $subject, $options);

        if ($channels['can'] === []) {
            throw new AjaxException('There is nothing this can be sent as on this site.');
        }

        $kept    = $class::kept($subject, $options, $userId);
        $content = $kept ?? $class::fill($subject, $options, $userId);

        return [
            'kind'     => $class::key(),
            'label'    => $class::label(),
            'options'  => $options,
            'channels' => $channels,
            'kept'     => $kept !== null,
            'list'     => self::listOf($class),
            'box'      => count($channels['can']) > 1 ? SendFlow::box($class::label(), $channels) : '',
        ] + self::pickerOf($class, $subject, $options, $channels['can'], self::optionalBool('pick'))
          + self::steps($class, $subject, $options, $content, $channels['can']);
    }

    /**
     * POST: the target, filters, page, marketing (the picker's switch,
     * where the kind has one); count, for the filters sheet's Show
     * press, which wants the total alone. One page of the audience's
     * people for the picker, read as the kind lists them (narrowed(),
     * readAs()), and whether a page follows: the list fills as it
     * nears its end.
     */
    public static function people(): array
    {
        [$class, $subject, $options] = self::target();

        $audience = self::audienceOf($class);
        $filters  = self::narrowed($class, $subject, $options, $audience);
        $kind     = self::readAs($class, $subject, $options);

        if (self::optionalBool('count')) {
            return ['total' => (int) ($audience->page($filters, 1, 1, $kind)['total'] ?? 0)];
        }

        $page   = max(1, self::optionalInt('page', 1));
        $answer = $audience->page($filters, $page, self::PER_PAGE, $kind);
        $rows   = array_values((array) ($answer['rows'] ?? []));
        $total  = (int) ($answer['total'] ?? 0);
        $can    = Sends::channels($class, $subject, $options)['can'];

        return [
            'html'  => class_exists(Picker::class) ? Picker::rows($rows, $can, $page === 1) : '',
            'ids'   => array_map(static fn(array $row): int => (int) $row['id'], $rows),
            'total' => $total,
            'page'  => $page,
            'more'  => $page * self::PER_PAGE < $total,
        ];
    }

    // -- Unsent edits

    /**
     * POST: the target, field, value. One field of what the person is
     * writing, kept where the kind keeps unsent edits, as the
     * autosave keeps a record's field.
     */
    public static function keep(): array
    {
        [$class, $subject, $options] = self::target();

        $userId  = get_current_user_id();
        $content = ($class::kept($subject, $options, $userId) ?? $class::fill($subject, $options, $userId))->toArray();
        $field   = self::optionalKey('field');

        $content[$field] = match ($field) {
            'subject'        => self::optionalString('value'),
            'body_html'      => EmailBody::clean(self::optionalHtml('value'), (string) $content['body_html']),
            'body_text'      => self::optionalTextarea('value'),
            'media_file_ids' => self::pictures($class, $subject, $options, $userId, self::optionalIds('value')),
            'mailbox_id'     => $class::audience() === null ? self::sendsAs(self::optionalInt('value'), $userId) : 0,
            default          => throw new AjaxException('That is not part of a send.'),
        };

        $class::keep($subject, $options, SendContent::fromArray($content), $userId);

        return ['kept' => true];
    }

    /** POST: the target. Start over: the kept edits go, and the steps open on what the kind fills. */
    public static function forget(): array
    {
        [$class, $subject, $options] = self::target();

        $userId = get_current_user_id();

        $class::forget($subject, $options, $userId);

        $channels = Sends::channels($class, $subject, $options);
        $content  = $class::fill($subject, $options, $userId);

        return ['kept' => false] + self::steps($class, $subject, $options, $content, $channels['can']);
    }

    // -- The confirm

    /**
     * POST: the target, channels, and the ticked ids, or the filters
     * with all and the ids unticked since (except). Who gets the
     * email, who gets the text, who gets nothing and why, the offer,
     * the notes, and the token that fixes them.
     */
    public static function confirm(): array
    {
        [$class, $subject, $options] = self::target();

        $channels = array_values(array_intersect(
            Sends::channels($class, $subject, $options)['can'],
            self::optionalKeyList('channels')
        ));

        if ($channels === []) {
            throw new AjaxException('Pick Email, Text or Both first.');
        }

        $reach = self::reachOf($class, $subject, $options);

        if ($reach === []) {
            throw new AjaxException('Nobody is picked. Pick at least one person first.');
        }

        $sorted = Confirm::sort($reach, $channels, self::offerable($class, $subject, $options, $channels));
        $notes  = array_values(array_map('strval', $class::notes($subject, array_keys($reach), $sorted['people'])));
        $state  = [
            'kind'          => $class::key(),
            'subject_model' => $subject !== null ? get_class($subject) : '',
            'subject_id'    => $subject !== null ? (int) ($subject->id ?? 0) : 0,
            'options'       => $options,
            'channels'      => $channels,
            'sorted'        => $sorted,
            'notes'         => $notes,
        ];
        $token  = SendTokens::put(get_current_user_id(), $state);

        return self::confirmAnswer($class, $subject, $options, $token, $state);
    }

    /** POST: token. The offer pressed: the people it named get the other channel. */
    public static function switch(): array
    {
        $userId = get_current_user_id();
        $token  = self::optionalKey('token');
        $state  = self::state($userId, $token);

        [$class, $subject, $options] = self::fromState($state);

        if ($state['sorted']['offer'] === []) {
            throw new AjaxException('There is nobody to switch.');
        }

        $state['sorted'] = Confirm::switch($state['sorted']);

        SendTokens::update($userId, $token, $state);

        return self::confirmAnswer($class, $subject, $options, $token, $state);
    }

    /**
     * POST: token, the content (subject, body_html, body_text,
     * media_file_ids, mailbox_id), and a day and time or neither. The
     * kind sends to the people the token holds. A list posted beside
     * the token is refused: a send never trusts one.
     *
     * One Send a confirm. A second press, or the same request sent
     * twice, finds the token held while the first sends and spent once
     * it has, so nobody is sent the one email twice (security pass 6,
     * SEC-137). The token is read under the lock, never before it.
     */
    public static function go(): array
    {
        if (self::hasPosted('ids') || self::hasPosted('people') || self::hasPosted('filters')) {
            throw new AjaxException('A send goes to the people the confirm fixed, never to a list sent with it.');
        }

        $userId = get_current_user_id();
        $token  = self::optionalKey('token');
        $lock   = self::GO_LOCK . $userId . '_' . md5($token);

        if (!Lock::acquire($lock, self::GO_LOCK_TTL)) {
            throw new AjaxException('This send is already going. Wait a moment before sending it again.', 409);
        }

        try {
            return self::sendHeld($userId, $token);
        } finally {
            Lock::release($lock);
        }
    }

    /** Send, with the token's lock held: what go() does once no other Send has the token. */
    private static function sendHeld(int $userId, string $token): array
    {
        $state = self::state($userId, $token);

        [$class, $subject, $options] = self::fromState($state);

        $people = (array) $state['sorted']['people'];

        if ($people === []) {
            throw new AjaxException('Nobody is left to send this to.');
        }

        $when = self::when();

        if ($when !== null && !$class::canSchedule($subject, $options)) {
            throw new AjaxException('This send cannot be given a time.');
        }

        $mailbox = $class::audience() === null ? self::optionalInt('mailbox_id') : 0;
        $content = SendContent::fromArray([
            'subject'        => self::optionalString('subject'),
            'body_html'      => EmailBody::clean(self::optionalHtml('body_html'), ''),
            'body_text'      => self::optionalTextarea('body_text'),
            'media_file_ids' => self::pictures($class, $subject, $options, $userId, self::optionalIds('media_file_ids')),
            'mailbox_id'     => $mailbox,
        ]);

        foreach (Confirm::channelsUsed($people) as $channel) {
            if (!Confirm::hasWords($content, $channel)) {
                throw new AjaxException($channel === 'text'
                    ? 'The text has no words. Go back and write it.'
                    : 'The email needs a subject and words. Go back and write them.');
            }
        }

        $result = $class::send(new SendRequest($class::key(), $subject, $options, $content, $people, $when, $userId));

        if (empty($result['ok']) && (int) ($result['queued'] ?? 0) === 0) {
            throw new AjaxException((string) ($result['message'] ?? '') ?: 'The send failed.');
        }

        SendTokens::drop($userId, $token);
        $class::forget($subject, $options, $userId);

        return $result;
    }

    // -- What the email editor asks

    /**
     * POST: the email editor's record and the target beside it, and
     * first. The email as the first person on the list will get it,
     * from the edits kept so far.
     *
     * @return array{subject: string, html: string}
     */
    public static function preview(): array
    {
        [$class, $subject, $options] = self::target();

        $userId    = get_current_user_id();
        $content   = $class::kept($subject, $options, $userId) ?? $class::fill($subject, $options, $userId);
        $recipient = self::firstOf($class, $subject, $options);
        $context   = $class::context($subject, $options, $recipient);
        $values    = array_merge(MergeTags::buildContext($context['objects'], 'email'), $context['extra']);
        $line      = MergeTags::resolve($content->subject, $values);

        return [
            'subject' => $line,
            'html'    => EmailService::preview(
                $line,
                MergeTags::resolveHtml($content->bodyHtml, $values),
                true,
                $class::marketing($subject, $options)
            ),
        ];
    }

    /**
     * POST: the editor's record and the target. The kept body as the
     * editor's blocks, for Write after the markup was changed by hand.
     *
     * @return array{html: string, blocks: list<array<string, mixed>>}
     */
    public static function blocks(): array
    {
        [$class, $subject, $options] = self::target();

        $userId  = get_current_user_id();
        $content = $class::kept($subject, $options, $userId) ?? $class::fill($subject, $options, $userId);

        return ['html' => $content->bodyHtml, 'blocks' => EmailBody::blocks($content->bodyHtml)];
    }

    // -- What a request names

    /**
     * The kind, its subject and its options, each asked: the kind for
     * the person, the subject's row for the person, the options as the
     * kind keeps them.
     *
     * @return array{0: class-string<SendKind>, 1: ?object, 2: array}
     */
    private static function target(): array
    {
        $key   = self::optionalString('kind');
        $class = Sends::kind($key);

        if ($class === null || !Sends::allowed($key)) {
            throw new AjaxException('You do not have permission to send that.', 403);
        }

        $id      = self::optionalInt('subject_id');
        $subject = $id > 0 ? self::subjectOf(self::requireModelClass('subject_model'), $id) : null;
        $posted  = self::optionalJson('options');

        return [$class, $subject, $class::options($subject, is_array($posted) ? $posted : [])];
    }

    /** The record a send is about, for a person who may see it. */
    private static function subjectOf(string $modelClass, int $id): object
    {
        $model = $modelClass::find($id);

        if (!$model || !Access::canActOn($model, 'view')) {
            throw new AjaxException('You do not have permission to do that.', 403);
        }

        return $model;
    }

    /** A token's state, for its person, or the refusal that says to look again. */
    private static function state(int $userId, string $token): array
    {
        $state = SendTokens::get($userId, $token);

        if ($state === null) {
            throw new AjaxException('This confirm has run out. Look it over again before sending.', 410);
        }

        return $state;
    }

    /**
     * The kind, subject and options a token was made for, asked again:
     * a person whose role changed since the confirm sends nothing.
     *
     * @return array{0: class-string<SendKind>, 1: ?object, 2: array}
     */
    private static function fromState(array $state): array
    {
        $key   = (string) ($state['kind'] ?? '');
        $class = Sends::kind($key);

        if ($class === null || !Sends::allowed($key)) {
            throw new AjaxException('You do not have permission to send that.', 403);
        }

        $model   = (string) ($state['subject_model'] ?? '');
        $id      = (int) ($state['subject_id'] ?? 0);
        $subject = $model !== '' && $id > 0 && class_exists($model) ? self::subjectOf($model, $id) : null;

        return [$class, $subject, (array) ($state['options'] ?? [])];
    }

    /**
     * Of the picture ids posted, those the kind's own words carry
     * (fill()), in the order posted. A text sends what its notifier
     * offers, less any the person took off, and never a file named by
     * its id alone: a picture leaves as the link its token makes,
     * which opens without a sign-in (SECURITY.md, SEC-146).
     *
     * @param class-string<SendKind> $class
     * @param list<int> $ids
     * @return list<int>
     */
    private static function pictures(string $class, ?object $subject, array $options, int $userId, array $ids): array
    {
        return array_values(array_intersect($ids, $class::fill($subject, $options, $userId)->mediaFileIds));
    }

    /**
     * The mailbox posted where Change offers it to the person
     * (MailCompose::sendable(), on a build that reads mailboxes), and
     * 0, the business, where it does not. The email step draws a kept
     * mailbox as who the email is sent as, its name and address with
     * it, so one the person may not send as, a teammate's own work
     * email among them, is never kept (SECURITY.md, SEC-152).
     */
    private static function sendsAs(int $mailboxId, int $userId): int
    {
        if (!Access::available(Access::FEATURE_MAIL)) {
            return 0;
        }

        foreach (MailCompose::sendable($userId) as $mailbox) {
            if ((int) $mailbox->id === $mailboxId) {
                return $mailboxId;
            }
        }

        return 0;
    }

    // -- The people

    /** @param class-string<SendKind> $class */
    private static function audienceOf(string $class): SendAudience
    {
        $audience = $class::audience() !== null ? Sends::audience((string) $class::audience()) : null;

        if ($audience === null) {
            throw new AjaxException('This send has no list to pick from.');
        }

        return $audience;
    }

    /**
     * The audience's filters as posted, each kept to its own shape (a
     * word for a search or a select, a from and a to for a date range),
     * with the narrowings the kind's picker adds (SendKind::picker()):
     * only people it can email, and, while the picker's This is a
     * marketing email is on, only people who have not opted out.
     *
     * @param class-string<SendKind> $class
     */
    private static function narrowed(string $class, ?object $subject, array $options, SendAudience $audience): array
    {
        $picker = $class::picker($subject, $options);
        $posted = self::optionalJson('filters');

        return Sends::narrowed(
            $audience,
            is_array($posted) ? $posted : [],
            (bool) $picker['emailed'],
            $picker['marketing'] !== null && self::optionalBool('marketing')
        );
    }

    /**
     * The kind a picker's row is read by: the kind's own rules, or,
     * while its switch This is a marketing email is off, the plain
     * rules it names (SendKind::picker()).
     *
     * @param class-string<SendKind> $class
     */
    private static function readAs(string $class, ?object $subject, array $options): string
    {
        $picker = $class::picker($subject, $options);

        return $picker['marketing'] !== null && !self::optionalBool('marketing')
            ? (string) $picker['plain']
            : $class::key();
    }

    /**
     * What reaches each person picked: the ticked ids, or every id the
     * filters match less the ones unticked since (except), as the
     * audience answers them by the kind's rules (SendKind::rules());
     * or the kind's one recipient.
     *
     * @param class-string<SendKind> $class
     * @return array<int, array{name: string, email_why: ?string, text_why: ?string}>
     */
    private static function reachOf(string $class, ?object $subject, array $options): array
    {
        if ($class::audience() === null) {
            return $class::reach($subject, $options);
        }

        $audience = self::audienceOf($class);
        $ids      = self::optionalBool('all')
            ? array_values(array_diff(
                $audience->idsFor(self::narrowed($class, $subject, $options, $audience), self::MOST),
                self::optionalIds('except')
            ))
            : array_slice(self::optionalIds('ids'), 0, self::MOST);
        $ids      = $class::held($subject, $options, $ids);

        return $ids === [] ? [] : $audience->reach($ids, $class::rules($subject, $options));
    }

    /**
     * Who the preview is filled in for: the first person on the list,
     * where the audience holds them, or the kind's one recipient.
     *
     * @param class-string<SendKind> $class
     */
    private static function firstOf(string $class, ?object $subject, array $options): ?object
    {
        if ($class::audience() === null) {
            return $class::recipient($subject, $options);
        }

        $first = self::optionalInt('first');

        return $first > 0 ? self::audienceOf($class)->recipient($first) : null;
    }

    // -- What the steps draw

    /** @param class-string<SendKind> $class */
    private static function listOf(string $class): ?array
    {
        $key      = $class::audience();
        $audience = $key !== null ? Sends::audience($key) : null;

        return $audience === null ? null : ['key' => $audience->key(), 'label' => $audience->label()];
    }

    /**
     * The picker's body and its filters sheet's, as the kind lists its
     * people (SendKind::picker()) and the send can go. Its press takes
     * the picks on: Next in a send, and Add to To in the email modal's
     * Client picker (pick), each saying how many it takes.
     *
     * @param class-string<SendKind> $class
     * @param list<string> $can
     * @return array{picker: string, filters: string}
     */
    private static function pickerOf(string $class, ?object $subject, array $options, array $can, bool $pick): array
    {
        $key      = $class::audience();
        $audience = $key !== null ? Sends::audience($key) : null;

        if ($audience === null || !class_exists(Picker::class)) {
            return ['picker' => '', 'filters' => ''];
        }

        $picker = $class::picker($subject, $options);
        $press  = $pick ? ['Add to To', 'Add %s to To'] : ['Next', 'Next with %s'];

        return [
            'picker'  => Picker::form($audience, $picker, $can, $press),
            'filters' => Picker::filters($audience, $picker, $can),
        ];
    }

    /**
     * The email and text steps' bodies, and the content they hold.
     *
     * @param class-string<SendKind> $class
     * @param list<string> $can
     */
    private static function steps(string $class, ?object $subject, array $options, SendContent $content, array $can): array
    {
        $userId = get_current_user_id();
        $target = [
            'kind'          => $class::key(),
            'subject_model' => $subject !== null ? get_class($subject) : '',
            'subject_id'    => $subject !== null ? (int) ($subject->id ?? 0) : 0,
            'options'       => $options,
        ];
        $one    = $class::audience() === null ? $class::recipient($subject, $options) : null;

        return [
            'content' => $content->toArray(),
            'email'   => in_array('email', $can, true)
                ? MailCompose::sendForm($target, $content, $one, $class::audience() === null, $userId)
                : '',
            'text'    => in_array('text', $can, true) && class_exists(TextCompose::class)
                ? TextCompose::form($target, $content, $one)
                : '',
        ];
    }

    /**
     * Whether the confirm may offer the channel not picked: the kind can
     * send it, and its words, as kept or as the kind fills them, say
     * something. A campaign written for email alone offers no text.
     *
     * @param class-string<SendKind> $class
     * @param list<string> $channels
     */
    private static function offerable(string $class, ?object $subject, array $options, array $channels): bool
    {
        if (count($channels) !== 1) {
            return false;
        }

        $other = $channels[0] === 'email' ? 'text' : 'email';

        if (!in_array($other, Sends::channels($class, $subject, $options)['can'], true)) {
            return false;
        }

        $userId  = get_current_user_id();
        $content = $class::kept($subject, $options, $userId) ?? $class::fill($subject, $options, $userId);

        return Confirm::hasWords($content, $other);
    }

    /**
     * The confirm's answer: its body, drawn from the token's state, and
     * the token.
     *
     * @param class-string<SendKind> $class
     */
    private static function confirmAnswer(string $class, ?object $subject, array $options, string $token, array $state): array
    {
        return [
            'token'  => $token,
            'counts' => Confirm::counts($state['sorted']),
            'html'   => SendFlow::confirm(
                $state['channels'],
                $state['sorted'],
                $state['notes'],
                $class::canSchedule($subject, $options)
            ),
        ];
    }

    /**
     * A day and a time on the site's clock, in five-minute steps and
     * not yet past, or null for now. Half a time is refused.
     */
    private static function when(): ?string
    {
        $day  = self::optionalString('day');
        $time = self::optionalString('time');

        if ($day === '' && $time === '') {
            return null;
        }

        $at = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $day . ' ' . $time, wp_timezone());

        if (!$at instanceof DateTimeImmutable || $at->format('Y-m-d H:i') !== $day . ' ' . $time) {
            throw new AjaxException('Pick a day and a time.');
        }

        if ((int) $at->format('i') % 5 !== 0) {
            throw new AjaxException('Pick a time in five-minute steps.');
        }

        if ($at <= current_datetime()) {
            throw new AjaxException('Pick a time that has not passed.');
        }

        return $at->format('Y-m-d H:i:s');
    }
}

<?php
// src/Components/Correspondence.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Mail\Correspondence as Timeline;
use TSSG\Works\Mail\MailExport;
use TSSG\Works\Model\AbstractModel;

/**
 * The Conversation panel (MAIL.md, Part 11, and decisions 211 and
 * 212): a record's conversations as an x-tssg.sidebar-panel, one row
 * each with who, the subject, when, the unread dot and how many emails
 * it holds, the newest three and See all; then the automatic emails
 * and the texts, each folded to one line with its count until it is
 * opened.
 *
 * Usage:
 *   <x-tssg.correspondence :record="$model" />
 *   <x-tssg.correspondence :record="$client" :send="false" />
 *
 * Mail\Correspondence reads the rows and decides who sees each, so
 * the panel is not drawn at all for a person who may not open the
 * record, as a Servicer sees no client notes, and an email from a
 * mailbox the person may not open leaves no row and no count. See all
 * opens the Mail page narrowed to the record (decision 213); the free
 * edition, which has no Mail page, shows the rest in place. Send
 * Email is drawn where the email modal is (MailCompose::offered()) and
 * opens it with the record named, unless the page has its own (send
 * false: a client's Actions, decision 209). The panel redraws itself
 * after an email or a send leaves (CorrespondenceHandler). Export
 * mail, on a client the viewer may open, is the paid edition's (MAIL.md,
 * Part 15), reached behind class_exists() and drawn through @includeIf.
 */
class Correspondence extends Component
{
    /** The conversations the panel draws, each with its time and count, and whether it waits behind See all. */
    public array $conversations = [];

    /** The automatic emails and the texts, each group folded to its line. */
    public array $automatic = [];
    public array $texts     = [];

    /** How many conversations the viewer may see, and where See all leads ('' where it shows them in place). */
    public int $total   = 0;
    public string $more = '';

    public string $title;
    public string $modelClass = '';
    public int $modelId       = 0;
    public int $limit;
    public bool $send;
    public bool $canSend    = false;
    public bool $exportMail = false;

    private bool $shown = false;

    public function __construct(?object $record = null, int $limit = Timeline::SHOWN, string $title = 'Conversation', bool $send = true)
    {
        $viewerId    = get_current_user_id();
        $this->title = $title;
        $this->limit = max(1, min($limit, Timeline::MOST));
        $this->send  = $send;
        $this->shown = $record !== null && Timeline::mayOpen($record, $viewerId);

        if (!$this->shown || !$record instanceof AbstractModel) {
            return;
        }

        $this->modelClass = get_class($record);
        $this->modelId    = (int) $record->id;
        $this->canSend    = $send && class_exists(MailCompose::class) && MailCompose::offered($viewerId);
        $this->exportMail = class_exists(MailExport::class) && MailExport::mayClient($record, $viewerId);

        $panel       = Timeline::panel($record, $viewerId, $this->limit);
        $this->total = $panel['total'];
        $this->more  = $panel['more'];

        foreach ($panel['conversations'] as $n => $row) {
            $this->conversations[] = array_merge(self::row($row['who'], $row['subject'], $row['at'], $row['url']), [
                'unread' => $row['unread'],
                'count'  => $row['emails'] === 1 ? '1 email' : $row['emails'] . ' emails',
                'hidden' => $n >= $this->limit,
            ]);
        }

        foreach ($panel['automatic'] as $row) {
            $this->automatic[] = self::row($row['who'], $row['subject'], $row['at'], $row['url']);
        }

        foreach ($panel['texts'] as $row) {
            $this->texts[] = array_merge(self::row($row['who'], $row['words'], $row['at'], $row['url']), ['incoming' => $row['incoming']]);
        }
    }

    public function shouldRender(): bool
    {
        return $this->shown;
    }

    /** Whether the panel has anything to show. */
    public function isEmpty(): bool
    {
        return $this->conversations === [] && $this->automatic === [] && $this->texts === [];
    }

    /**
     * What an empty panel says. Something can only have been received
     * where the site reads a mailbox or takes texts, so the free
     * edition, which does neither, says nothing was sent (MAIL.md,
     * decision 219).
     */
    public function emptyLine(): string
    {
        return Timeline::reads() || Access::available(Access::FEATURE_SMS)
            ? 'Nothing sent or received yet.'
            : 'Nothing sent yet.';
    }

    /**
     * See all, where there are more conversations than are drawn: a
     * link to the Mail page narrowed to the record, or in the free
     * edition a press that shows the rest in place. '' where every
     * conversation is drawn.
     */
    public function seeAll(): string
    {
        $drawn = $this->more !== '' ? count($this->conversations) : min(count($this->conversations), $this->limit);

        return $this->total > $drawn ? 'See all ' . $this->total : '';
    }

    /** The data attributes the panel's script reads to redraw it. */
    public function dataAttrs(): array
    {
        return [
            'correspondence' => '1',
            'model-class'    => $this->modelClass,
            'model-id'       => (string) $this->modelId,
            'limit'          => (string) $this->limit,
            'send'           => $this->send ? '1' : '0',
        ];
    }

    /**
     * A row as the panel draws it: who on the first line with when, and
     * under it the subject or a text's words.
     *
     * @return array{who: string, line: string, url: string, when: string, stamp: string, iso: string, unread: bool, count: string, hidden: bool, incoming: bool}
     */
    private static function row(string $who, string $line, string $at, string $url): array
    {
        return [
            'who'      => $who,
            'line'     => $line,
            'url'      => $url,
            'when'     => self::when($at),
            'stamp'    => $at !== '' ? mysql2date('M j, Y g:i A', $at) : '',
            'iso'      => $at !== '' ? mysql2date('Y-m-d\\TH:i', $at) : '',
            'unread'   => false,
            'count'    => '',
            'hidden'   => false,
            'incoming' => false,
        ];
    }

    /**
     * When a row was said, as the Mail page's list says it: the time
     * today, the day this year, the day and year before that.
     */
    private static function when(string $at): string
    {
        if ($at === '') {
            return '';
        }

        if (mysql2date('Y-m-d', $at) === current_time('Y-m-d')) {
            return mysql2date('g:i a', $at);
        }

        return mysql2date('Y', $at) === current_time('Y') ? mysql2date('j M', $at) : mysql2date('j M Y', $at);
    }

    public function render(): string
    {
        return 'admin.components.correspondence';
    }
}

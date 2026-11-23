<?php
// src/Components/LedgerLogRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Model\ActivityLog;

/**
 * One row of the Logs hub's Ledger tab (modules/ledger.md 8): the
 * activity row with the source, revision and entry an engine row
 * keeps in its meta. The activity repository hydrates every row as
 * the base ActivityLog, so the ledger's reading of a row lives here
 * rather than on LedgerActivityLog. Entry references are looked up
 * once per entry per request, since a walk's rows share theirs. A
 * Books document's row links its source to the document's page, or
 * to the vendor's page for a payment or a credit, which are listed
 * there (Posting::sourceAdminUrl(), modules/expenses.md 8); a CRM
 * source stays a label.
 */
class LedgerLogRow extends Component
{
    /** @var array<int, string> entry id => reference */
    private static array $references = [];

    public ActivityLog $entry;
    public string $editUrl;
    public string $date;
    public string $actionLabel;
    public string $actionClass;
    public HtmlString $description;
    public HtmlString $actor;
    public string $source = '';
    public string $sourceUrl = '';
    public string $revision = '';
    public string $entryReference = '';
    public string $entryUrl = '';

    public function __construct(ActivityLog $entry, string $backSlug = 'tssg-logs')
    {
        $meta = $entry->meta();

        $this->entry       = $entry;
        $this->editUrl     = admin_url('admin.php?page=tssg-activity-log-view&id=' . (int) $entry->id . '&back=' . sanitize_key($backSlug));
        $this->date        = $entry->formattedCreatedAt();
        $this->actionLabel = $entry->actionLabel();
        $this->actionClass = 'tssg-badge-action-' . sanitize_key((string) $entry->action);
        $this->description = $entry->linkedDescription();
        $this->actor       = $entry->linkedActorName();
        $this->revision    = (string) ($meta['revision'] ?? '');

        $type = (string) ($meta['source_type'] ?? '');
        if ($type !== '') {
            $this->source    = Posting::sourceLabelFor($type);
            $this->sourceUrl = Posting::sourceAdminUrl($type, (int) ($meta['source_id'] ?? 0));
        }

        if ((string) $entry->loggable_type === JournalEntry::class) {
            $id = (int) $entry->loggable_id;

            $this->entryReference = self::referenceOf($id);
            $this->entryUrl       = $this->entryReference === '' ? '' : admin_url('admin.php?page=tssg-journal-view&id=' . $id);
        }
    }

    private static function referenceOf(int $id): string
    {
        if (!array_key_exists($id, self::$references)) {
            $entry = JournalEntry::find($id);

            self::$references[$id] = $entry instanceof JournalEntry ? (string) $entry->reference : '';
        }

        return self::$references[$id];
    }

    public function render(): string
    {
        return 'admin.components.ledger-log-row';
    }
}

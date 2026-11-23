<?php
// src/Model/TaxAgency.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Model\Traits\ReadsJson;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Tax\PeriodBuilder;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\ValidationError;

/**
 * Who a tax is paid to (modules/taxes.md 3): a name, how often it
 * files, the day of the following month a return is due, and the
 * business's own registration and filing site for reference. Each
 * agency owns one sub-account of Sales Tax Payable, created with it
 * and kept on the row by TaxService alone; a changed name is handed
 * to TaxService::renameAgencyAccount(), and a changed cadence or due
 * day to PeriodBuilder::rebuildOpen(), which rebuilds the periods not
 * yet filed. Created whole from a modal, so never a draft; never
 * trashed, archived_at is the end. A Works Admin's to change and a
 * Works Manager's to read (AfApp::modelCaps(), readCaps()).
 */
class TaxAgency extends AbstractModel implements RowScoped
{
    use NotesChanges;
    use ReadsJson;

    public const CADENCE_MONTHLY   = 'monthly';
    public const CADENCE_QUARTERLY = 'quarterly';
    public const CADENCE_ANNUALLY  = 'annually';

    /** How often you file, as the screens say it (NAVIGATION.md 5). */
    public const CADENCE_LABELS = [
        self::CADENCE_MONTHLY   => 'Monthly',
        self::CADENCE_QUARTERLY => 'Quarterly',
        self::CADENCE_ANNUALLY  => 'Yearly',
    ];

    /** The fields whose change does something beyond the row: the account's name and the periods. */
    private const LOGGED_FIELDS = ['name', 'cadence', 'due_day'];

    /** The logged fields as the agency page names them. */
    public const CHANGE_LABELS = [
        'name'    => 'Name',
        'cadence' => 'How often you file',
        'due_day' => 'Due day',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'name'                 => 'text',
            'cadence'              => 'plaintext',
            'due_day'              => 'positive_int',
            'registration'         => 'text',
            'portal_url'           => 'url',
            'notes'                => 'plaintext',
            'liability_account_id' => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'cadence'      => [
                'required'   => true,
                'in'         => fn() => array_keys(self::CADENCE_LABELS),
                'in_message' => 'An agency files monthly, quarterly or yearly.',
            ],
            'due_day'      => [
                'required'      => true,
                'min_value'     => 1,
                'max_value'     => 31,
                'range_message' => 'The due day is a day of the month, 1 to 31.',
            ],
            'registration' => ['max_length' => 100],
            'portal_url'   => ['max_length' => 500],
        ];
    }

    protected function editableFields(): array
    {
        return ['name', 'cadence', 'due_day', 'registration', 'portal_url', 'notes'];
    }

    protected function displayTitleField(): string
    {
        return 'name';
    }

    /**
     * A name, at most 150 characters, that no other agency holds:
     * the sub-account is found by the name under Sales Tax Payable,
     * so two agencies of one name would share one account.
     */
    public function validateName(mixed $value): true|ValidationError
    {
        $name = trim((string) ($value ?? ''));
        if ($name === '') {
            return ValidationError::validation('name', 'Give the agency a name.');
        }
        if (mb_strlen($name) > 150) {
            return ValidationError::validation('name', 'A name is at most 150 characters.');
        }

        $holder = (new TaxAgencyRepository())->findByName($name);
        if ($holder instanceof self && (int) $holder->id !== (int) ($this->id ?? 0)) {
            return ValidationError::validation('name', 'Another agency is already named ' . $name . ($holder->isArchived() ? ' (archived)' : '') . '.');
        }

        return true;
    }

    // -- Reading

    /** An archived tax agency is read-only until it is restored, as its page draws it. */
    public function fieldSaveRefusal(): ?string
    {
        return $this->isArchived() ? 'This tax agency is archived. Restore it to change it.' : null;
    }

    public function isArchived(): bool
    {
        return !empty($this->archived_at);
    }

    public function cadenceLabel(): string
    {
        return self::CADENCE_LABELS[(string) ($this->cadence ?? '')] ?? '';
    }

    public function dueDay(): int
    {
        return max(1, min(31, (int) ($this->due_day ?? 20)));
    }

    public function liabilityAccount(): ?Account
    {
        $id = (int) ($this->liability_account_id ?? 0);

        return $id > 0 ? Account::find($id) : null;
    }

    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-tax-agency-edit&id=' . (int) $this->id) : '';
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /**
     * No agency is managed as a record is trashed and restored: it is
     * archived and restored through TaxService, so the header's trash
     * and the list's deletes answer false for everyone (the chart
     * account's rule). Viewing, editing and logging stay the tier's.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        return $ability !== 'manage';
    }

    public function deleteRefusal(): ?string
    {
        return $this->displayTitle() . ' is archived, never trashed.';
    }

    // -- Hooks

    protected function setAutoFields(): void
    {
        parent::setAutoFields();
        $this->noteChanges(self::LOGGED_FIELDS);
    }

    /**
     * The name reaches the sub-account and the cadence and due day
     * the periods once the row is on disk; the creation is the
     * service's to log, with the account it made.
     */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($notes['insert'] || $notes['changes'] === []) {
            return;
        }

        $changes = $notes['changes'];

        if (isset($changes['name'])) {
            (new TaxService())->renameAgencyAccount($this, (string) $changes['name'][0]);
        }

        if (isset($changes['cadence']) || isset($changes['due_day'])) {
            (new PeriodBuilder())->rebuildOpen($this);
        }

        $meta = [];
        foreach ($changes as $field => [$old, $new]) {
            $meta[$field] = ['old' => $old, 'new' => $new];
        }

        TaxActivityLog::recordFor(
            $this,
            TaxActivityLog::ACTION_AGENCY_EDITED,
            'Edited ' . $this->displayTitle() . ': ' . $this->changedFieldLabels($changes),
            $meta,
            get_current_user_id()
        );
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return TaxAgencyRepository::class;
    }
}

<?php
// src/Model/TaxRate.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Repository\TaxRateComponentRepository;
use TSSG\Works\Af\Repository\TaxRateRepository;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\ValidationError;

/**
 * A named rate, the sum of its parts (modules/taxes.md 3): what an
 * invoice is offered as one name and one percentage. ref is the
 * stable key the CRM stores on lines and clients, made once from the
 * name and never changed by a rename; percent is a cache of today's
 * sum, a four-decimal string TaxService::refreshPercents() keeps;
 * is_default moves through TaxService::makeDefault() alone. The name
 * is the one field the page autosaves, refused while another live
 * rate holds it. Created whole from a modal, so never a draft; never
 * trashed, archived_at is the end. The name is a Books record's and
 * never renders on a public page or in a client message (SCOPE.md 9).
 */
class TaxRate extends AbstractModel implements RowScoped
{
    use NotesChanges;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'ref'        => 'plaintext',
            'name'       => 'text',
            'percent'    => 'plaintext',
            'is_default' => 'bool',
        ];
    }

    protected function editableFields(): array
    {
        return ['name'];
    }

    protected function displayTitleField(): string
    {
        return 'name';
    }

    public function validateName(mixed $value): true|ValidationError
    {
        $name = trim((string) ($value ?? ''));
        if ($name === '') {
            return ValidationError::validation('name', 'Give the rate a name.');
        }
        if (mb_strlen($name) > 100) {
            return ValidationError::validation('name', 'A name is at most 100 characters.');
        }

        $holder = (new TaxRateRepository())->findLiveByName($name);
        if ($holder instanceof self && (int) $holder->id !== (int) ($this->id ?? 0)) {
            return ValidationError::validation('name', 'Another rate is already named ' . $name . '.');
        }

        return true;
    }

    // -- Reading

    /** An archived tax rate is read-only until it is restored, as its page draws it. */
    public function fieldSaveRefusal(): ?string
    {
        return $this->isArchived() ? 'This tax rate is archived. Restore it to change it.' : null;
    }

    public function isArchived(): bool
    {
        return !empty($this->archived_at);
    }

    public function isDefault(): bool
    {
        return !empty($this->is_default);
    }

    /** Today's sum as cached on the row, '9.0000'. */
    public function percent(): string
    {
        return Percent::normalise($this->percent ?? '0') ?? '0.0000';
    }

    public function percentLabel(): string
    {
        return Percent::label($this->percent());
    }

    /**
     * "Charleston 9%" as named, or "Charleston (9%)" where the name
     * does not say the percentage: how a sentence names the rate. The
     * name says it only as a figure of its own, so "County 19%" at 9%
     * reads "County 19% (9%)" and a name left behind by a percentage
     * that has since moved shows both.
     */
    public function labelWithPercent(): string
    {
        $name    = $this->displayTitle();
        $percent = $this->percentLabel();
        $says    = preg_match('/(?<![\d.])' . preg_quote($percent, '/') . '/', $name) === 1;

        return $says ? $name : $name . ' (' . $percent . ')';
    }

    /**
     * Every part the rate has had, the ones in force first by their
     * order, then by the day each began.
     *
     * @return TaxRateComponent[]
     */
    public function parts(): array
    {
        return $this->id ? (new TaxRateComponentRepository())->findByRate((int) $this->id) : [];
    }

    /**
     * The parts in force on a date (modules/taxes.md 3): begun on or
     * before it and not ended before it.
     *
     * @return TaxRateComponent[]
     */
    public function partsOn(string $date): array
    {
        return array_values(array_filter(
            $this->parts(),
            static fn(TaxRateComponent $part): bool => $part->appliesOn($date)
        ));
    }

    /** The sum of the parts in force on a date, '0.0000' while none is. */
    public function percentOn(string $date): string
    {
        return Percent::sum(array_map(
            static fn(TaxRateComponent $part): string => $part->percent(),
            $this->partsOn($date)
        ));
    }

    /** "SC State 6% + Charleston County 3%": what the rate is made of today. */
    public function madeOf(?string $date = null): string
    {
        return implode(' + ', array_map(
            static fn(TaxRateComponent $part): string => $part->label(),
            $this->partsOn($date ?? current_time('Y-m-d'))
        ));
    }

    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-tax-rate-edit&id=' . (int) $this->id) : '';
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /**
     * No rate is managed as a record is trashed and restored: it is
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
        $this->noteChanges(['name']);
    }

    /** A rename is logged with both names; the ref stays, since the CRM stores it. */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($notes['insert'] || !isset($notes['changes']['name'])) {
            return;
        }

        [$old, $new] = $notes['changes']['name'];

        TaxActivityLog::recordFor(
            $this,
            TaxActivityLog::ACTION_RATE_RENAMED,
            'Renamed ' . $old . ' to ' . $new,
            ['old' => $old, 'new' => $new],
            get_current_user_id()
        );
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return TaxRateRepository::class;
    }
}

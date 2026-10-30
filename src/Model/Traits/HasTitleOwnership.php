<?php
// src/Model/Traits/HasTitleOwnership.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Service\PresetTokenResolver;

/**
 * Title ownership tracking for models with auto-generated
 * titles that can be overridden by the user.
 *
 * Tracks whether the current title was set by the system
 * (preset apply, default generation, template re-resolve)
 * or manually by the user. Once the user edits the title,
 * title_user_set flips to 1 and auto-generation stops.
 *
 * Used by: Invoice, AbstractProposal, AbstractJob.
 *
 * Requires the using class to:
 *   - Have title, title_user_set, title_template columns
 *   - Have a client_id column
 *   - Implement modelLabel() (inherited from AbstractModel)
 *   - Call $this->applyTitleOwnership() from setAutoFields()
 */
trait HasTitleOwnership
{
    /**
     * When true, the next title write is software-initiated
     * and must not flip title_user_set. Reset after save
     * via afterSave().
     */
    protected bool $titleFromTemplate = false;

    public function setTitleFromTemplate(): void
    {
        $this->titleFromTemplate = true;
    }

    /**
     * Sanitize title with ownership tracking.
     *
     * If the write is not software-initiated and the value
     * differs from what's stored, the user is taking title
     * ownership permanently.
     */
    protected function sanitizeTitle(mixed $value): ?string
    {
        $v = trim(sanitize_text_field((string) ($value ?? '')));
        $sanitized = $v === '' ? null : $v;

        $current = $this->attributes['title'] ?? null;
        if (!$this->titleFromTemplate && $sanitized !== $current) {
            $this->attributes['title_user_set'] = 1;
        }

        return $sanitized;
    }

    /**
     * Apply auto-generation and template re-resolution in
     * setAutoFields(). Call this from the model's own
     * setAutoFields() after parent::setAutoFields().
     */
    protected function applyTitleOwnership(): void
    {
        // Auto-generate when client is set but title is empty
        if (
            empty(trim($this->title ?? ''))
            && $this->client_id
            && empty($this->title_user_set)
        ) {
            $this->titleFromTemplate = true;
            $this->title = $this->generateDefaultTitle();
        }

        // Re-resolve template on client change
        if (
            empty($this->title_user_set)
            && !empty(trim($this->title_template ?? ''))
            && $this->id
            && $this->isDirtyField('client_id')
            && class_exists(PresetTokenResolver::class)
        ) {
            $resolved = PresetTokenResolver::resolve(
                (string) $this->title_template,
                $this
            );
            if ($resolved !== null && $resolved !== '') {
                $this->titleFromTemplate = true;
                $this->title = $resolved;
            }
        }
    }

    /**
     * Generate a default title from model label and client
     * name. Override in models needing custom formats.
     */
    protected function generateDefaultTitle(): string
    {
        if ($this->client_id) {
            $client = AbstractClient::resolveById($this->client_id);
            if ($client && !empty($client->title)) {
                return $this->modelLabel() . ' for ' . $client->title;
            }
        }

        return 'Untitled ' . $this->modelLabel();
    }

    /**
     * Reset the title-from-template flag after save so
     * subsequent writes behave normally.
     */
    protected function resetTitleOwnershipFlag(): void
    {
        $this->titleFromTemplate = false;
    }
}

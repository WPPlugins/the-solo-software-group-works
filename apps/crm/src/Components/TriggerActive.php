<?php
// src/Components/TriggerActive.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

/**
 * Trigger activation checkbox for notifier templates.
 *
 * Binary toggle: checked = this notifier fires when
 * its slug event triggers, unchecked = it doesn't.
 *
 * Visibility rules:
 *   - Hidden for custom notifiers (no slug)
 *   - Disabled for drafts (always inactive)
 *   - Disabled when channel credentials missing
 *     (Twilio for MMS, email setup for email)
 *
 * Uses checkbox-field wrapper class so it inherits
 * the project standard custom checkbox appearance
 * from components.css.
 */
class TriggerActive extends Component
{
    use HasValidationError;

    public mixed   $model;
    public string  $name;
    public ?string $slugEvent;
    public bool    $disabled;
    public ?string $disabledReason;
    public bool    $hidden;

    public function __construct(
        mixed   $model,
        ?string $slugEvent       = null,
        bool    $disabled        = false,
        ?string $disabledReason  = null,
        bool    $channelEnabled  = true,
        string  $name            = 'trigger_active'
    ) {
        $this->model   = $model;
        $this->name    = $name;
        $this->slugEvent = $slugEvent;

        // Hide entirely for custom notifiers
        $this->hidden = empty($model->slug);

        // Disabled when: draft, or channel creds
        // missing, or explicitly passed
        $isDraft = (bool) ($model->draft ?? false);

        if ($isDraft) {
            $this->disabled = true;
            $this->disabledReason =
                'Activate after completing setup';
        } elseif (!$channelEnabled) {
            $this->disabled = true;
            $this->disabledReason =
                $disabledReason
                ?? 'Requires channel credentials '
                    . 'in Settings';
        } else {
            $this->disabled = $disabled;
            $this->disabledReason = $disabledReason;
        }

        // checkbox-field gives us the project
        // standard custom checkbox appearance
        $this->baseWrapperClass =
            'field checkbox-field'
            . ' tssg-trigger-active-field';
        $this->baseInputClass =
            'autosave-field';
    }

    /**
     * Current value as boolean.
     */
    public function checked(): bool
    {
        return (bool) (
            $this->model->{$this->name} ?? 0
        );
    }

    public function render(): string
    {
        return 'admin.components.trigger-active';
    }
}

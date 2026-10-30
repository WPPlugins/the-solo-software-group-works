<?php
// src/Components/SaveAsPresetButton.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Repository\PresetRepository;

/**
 * Save as Preset sidebar button with modal.
 *
 * Renders a "Save as Preset" button in the sidebar of
 * proposal, job, and invoice edit pages. Click opens a
 * modal with two modes: "New Preset" (name input) or
 * "Add to Existing" (preset picker). Both redirect to
 * the preset edit page on success.
 *
 * Visible on any saved, non-draft record. Terminal status
 * is fine -- the user may want to capture a proven template
 * from a completed record.
 *
 * Usage:
 *   <x-tssg.save-as-preset-button :model="$model" />
 */
class SaveAsPresetButton extends Component
{
    public AbstractModel $model;
    public array $presets;

    public function __construct(AbstractModel $model)
    {
        $this->model   = $model;
        $this->presets = [];

        if ($this->shouldShow()) {
            $repo = new PresetRepository();
            $this->presets = $repo->findForApply(50);
        }
    }

    /**
     * Only show on saved, non-draft records, and only when the
     * license covers presets: the save would succeed and then
     * redirect to a preset edit page that locks.
     */
    public function shouldShow(): bool
    {
        return (bool) $this->model->id
            && Access::allows(Access::FEATURE_PRESETS);
    }

    public function render(): string
    {
        return 'admin.components.save-as-preset-button';
    }
}

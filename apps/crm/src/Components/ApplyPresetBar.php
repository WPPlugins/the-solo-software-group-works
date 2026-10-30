<?php
// src/Components/ApplyPresetBar.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\Preset;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Repository\PresetRepository;

/**
 * Apply-preset bar for proposal, job, and invoice edit pages.
 *
 * Renders a single searchable-select pill above the first
 * section. The bar is a one-shot prefill control: once a
 * preset is applied, the bar hides entirely. Undo within
 * the 5-second window is the only rollback path.
 *
 * Hidden entirely when:
 *   - The license does not cover presets, OR
 *   - No presets exist, OR
 *   - A preset is already applied, OR
 *   - Record is locked, OR
 *   - The record is a service whose schedule the viewer may not
 *     change (not a manager, not its lead), OR
 *   - The record already holds the content a preset would
 *     create (line items, tasks, etc.) -- prefilling past that
 *     point would clobber real work, so the bar retires.
 *
 * The whole library loads, up to LIMIT, so the dropdown's search
 * reaches every preset. Order follows the target: on a service
 * plan, presets built for plans come first, then any that carry a
 * cadence; on any other record (a service job aside, which reads
 * the same frequency), plan presets sink to the end and are
 * labelled, since their billing rhythm would make an invoice
 * recurring. Within each group the repository order holds
 * (priority, use, recency, name).
 *
 * Usage:
 *   <x-tssg.apply-preset-bar :model="$model" :is-locked="$isLocked ?? false" />
 */
class ApplyPresetBar extends Component
{
    /** Ceiling on the dropdown, far above a working library. */
    public const LIMIT = 500;

    public AbstractModel $model;
    public bool $isLocked;
    /** @var array<int, array{id: int, label: string}> */
    public array $options;
    public int $totalCount;
    public bool $alreadyApplied;

    public function __construct(AbstractModel $model, bool $isLocked = false)
    {
        $this->model          = $model;
        $this->isLocked       = $isLocked;
        $this->alreadyApplied = !empty($this->model->preset_id);
        $this->totalCount     = 0;
        $this->options        = [];

        // Most views of an existing record never show the bar, so
        // the library is only read when it will.
        if ($this->couldShow()) {
            $repo             = new PresetRepository();
            $this->totalCount = $repo->countUsable();
            $this->options    = $this->totalCount > 0
                ? self::optionsFor($model, $repo->findForApply(self::LIMIT))
                : [];
        }
    }

    /**
     * Presets ranked for the target, as id and label pairs. The
     * field quote request ranks its presets through it too
     * (CALENDAR.md Part 11), so a plan preset reads the same there.
     *
     * @param  Preset[] $presets In repository order
     * @return array<int, array{id: int, label: string}>
     */
    public static function optionsFor(AbstractModel $model, array $presets): array
    {
        // A build without service plans has no plan presets to rank
        // or label; the repository order stands.
        $plans      = Access::carries(Access::FEATURE_SERVICE_PLANS);
        $planTarget = $model instanceof ServicePlan;
        $readsPlans = !$plans
            || $planTarget
            || ($model instanceof AbstractJob && ($model->type ?? '') === 'service');

        $rank = static function (Preset $preset) use ($planTarget, $readsPlans): int {
            if ($planTarget) {
                return match (true) {
                    $preset->isServicePlanPreset() => 0,
                    $preset->carriesCadence()      => 1,
                    default                        => 2,
                };
            }

            return (!$readsPlans && $preset->isServicePlanPreset()) ? 1 : 0;
        };

        // usort is stable, so ties keep the repository order.
        usort($presets, static fn(Preset $a, Preset $b) => $rank($a) <=> $rank($b));

        return array_map(static function (Preset $preset) use ($readsPlans): array {
            $label = $preset->displayTitle();

            if ($preset->isPriority()) {
                $label .= ' (Priority)';
            }
            if (!$readsPlans && $preset->isServicePlanPreset()) {
                $label .= ' (Service plan)';
            }

            return ['id' => (int) $preset->id, 'label' => $label];
        }, $presets);
    }

    /**
     * Whether the bar should render any DOM at all.
     *
     * Named shouldShow() instead of shouldRender() because
     * TSSG\Works\Vendor\Illuminate\View\Component has its own shouldRender()
     * hook in the render lifecycle -- using that name here
     * would collide and prevent the method from being
     * callable from the blade.
     */
    public function shouldShow(): bool
    {
        return $this->couldShow() && $this->totalCount > 0;
    }

    /**
     * Every condition for showing the bar except having presets. A
     * preset sets a service's schedule, so on a service it takes
     * what the schedule fields take: a manager or the service's lead
     * (PresetActionHandler::guardSchedule() refuses anyone else).
     */
    private function couldShow(): bool
    {
        if (!Access::allows(Access::FEATURE_PRESETS)) return false;
        if ($this->isLocked)                       return false;
        if ($this->alreadyApplied)                 return false;

        if ($this->model instanceof Service && !Access::canActOn($this->model, 'manage')) {
            return false;
        }

        return !$this->model->hasPresetableContent();
    }

    public function render(): string
    {
        return 'admin.components.apply-preset-bar';
    }
}

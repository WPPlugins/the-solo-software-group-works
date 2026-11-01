<?php
// src/Model/ServicePlan.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\ServicePlanRepository;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Crm\Service\ServicePlanService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Service Plan -- a recurring service agreement.
 *
 * Prices a rate and a cadence over a term rather than a total,
 * is signed once, and on client acceptance provisions the
 * service, the visit grid, and the recurring billing stream.
 * Binding like a quote, so it extends Quote and inherits the
 * signature, line item, and money behaviour. It carries no
 * deposit; the initial charge is a flat one-time setup fee.
 *
 * Two independent rhythms: service_frequency is how often the
 * work happens, billing_frequency how often the client is
 * billed. billing_timing says whether a bill covers the period
 * ahead or behind, and billing_method picks between level
 * (flat copies) and metered (billed per visit performed).
 */
class ServicePlan extends Quote
{
    public const TYPE = 'service_plan';

    // -- Vocabulary

    public const TIMING_ADVANCE = 'advance';
    public const TIMING_ARREARS = 'arrears';

    public const METHOD_LEVEL   = 'level';
    public const METHOD_METERED = 'metered';

    public const BILLING_ONE_TIME = 'one_time';

    /**
     * Work rhythm options. The plan copies this onto
     * Service::frequency at provisioning, so the lists match.
     */
    public static function serviceFrequencies(): array
    {
        return Service::frequencies();
    }

    /**
     * Billing rhythm options. The recurring engine validates
     * against Invoice::frequencies(), so the stream values come
     * from there. one_time means the whole term bills as a
     * single invoice and no stream is created.
     */
    public static function billingFrequencies(): array
    {
        return Invoice::frequencies() + [
            self::BILLING_ONE_TIME => 'One time (prepay the term)',
        ];
    }

    public static function billingTimings(): array
    {
        return [
            self::TIMING_ADVANCE => 'In advance',
            self::TIMING_ARREARS => 'In arrears',
        ];
    }

    public static function billingMethods(): array
    {
        return [
            self::METHOD_LEVEL   => 'Level',
            self::METHOD_METERED => 'Metered',
        ];
    }

    // -- Field declarations

    protected function editableFields(): array
    {
        $fields = array_diff(parent::editableFields(), [
            'deposit_amount', 'deposit_is_percent', 'deposit_due',
        ]);

        return array_merge(array_values($fields), [
            'service_frequency', 'service_interval_days',
            'billing_frequency', 'billing_interval_days',
            'billing_timing', 'billing_method',
            'visit_count_estimate', 'visit_count_user_set',
            'setup_fee',
        ]);
    }

    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'setup_fee'            => 'money',
            'visit_count_user_set' => 'bool',
            'provision_service_id' => 'fk',
        ]);
    }

    protected function fieldConstraints(): array
    {
        return array_merge(parent::fieldConstraints(), [
            'service_frequency' => [
                'in' => fn() => array_keys(self::serviceFrequencies()),
                'in_message' => 'Please select a valid service frequency.',
            ],
            'billing_frequency' => [
                'in' => fn() => array_keys(self::billingFrequencies()),
                'in_message' => 'Please select a valid billing frequency.',
            ],
            'billing_timing' => [
                'in' => fn() => array_keys(self::billingTimings()),
                'in_message' => 'Please select a valid billing timing.',
            ],
            'billing_method' => [
                'in' => fn() => array_keys(self::billingMethods()),
                'in_message' => 'Please select a valid billing method.',
            ],
            'service_interval_days' => [
                'min_value' => 1,
                'max_value' => 365,
                'range_message' => 'Service interval must be between 1 and 365 days.',
            ],
            'billing_interval_days' => [
                'min_value' => 1,
                'max_value' => 365,
                'range_message' => 'Billing interval must be between 1 and 365 days.',
            ],
            'visit_count_estimate' => [
                'min_value' => 1,
                'max_value' => 1000,
                'range_message' => 'Visit count must be between 1 and 1000.',
            ],
        ]);
    }

    /**
     * Plans carry no deposit. A percentage of an estimated term
     * total is a share of a guess; the initial charge is a flat
     * setup fee on its own column instead.
     */
    public function depositModes(): array
    {
        return [];
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        // A plan always describes service work, which makes the
        // create-job flow default correctly downstream.
        $this->job_type = 'service';

        // Metered billing counts visits already performed, so a
        // metered plan can only bill behind.
        if ($this->billing_method === self::METHOD_METERED) {
            $this->billing_timing = self::TIMING_ARREARS;
        }

        // The visit count follows the term and cadence until the
        // operator types one, mirroring title ownership.
        if (!$this->visit_count_user_set) {
            $computed = $this->computedVisitCount();
            if ($computed !== null) {
                $this->visit_count_estimate = $computed;
            }
        }
    }

    // -- Plan math

    public function isMetered(): bool
    {
        return $this->billing_method === self::METHOD_METERED;
    }

    /**
     * Whether this plan's bills carry tax: the same test the
     * totals apply, so a figure the document marks "plus tax" is
     * one the invoice will actually tax.
     */
    public function chargesTax(): bool
    {
        return Settings::bool(SettingKeys::TAX_ENABLED, true)
            && (float) ($this->tax_rate ?? 0) > 0;
    }

    /**
     * Days between visits, or null when the work rhythm carries
     * no fixed cadence. Mirrors Service::intervalDays() so the
     * provisioned service steps the same grid.
     */
    public function workIntervalDays(): ?int
    {
        return match ($this->service_frequency) {
            'daily'     => 1,
            'weekly'    => 7,
            'biweekly'  => 14,
            'monthly'   => 30,
            'quarterly' => 90,
            'annually'  => 365,
            'custom'    => $this->service_interval_days
                ? (int) $this->service_interval_days
                : null,
            default     => null,
        };
    }

    public function billingIntervalDays(): ?int
    {
        return match ($this->billing_frequency) {
            'weekly'    => 7,
            'biweekly'  => 14,
            'monthly'   => 30,
            'quarterly' => 90,
            'annually'  => 365,
            'custom'    => $this->billing_interval_days
                ? (int) $this->billing_interval_days
                : null,
            default     => null,
        };
    }

    /**
     * Visit count over the term, stepped on the work cadence from
     * start to end date. Null when either date or the cadence is
     * missing.
     */
    public function computedVisitCount(): ?int
    {
        if (!$this->start_date || !$this->end_date || $this->workIntervalDays() === null) {
            return null;
        }

        $end = strtotime((string) $this->end_date);
        if ($end === false || $end < strtotime((string) $this->start_date)) {
            return null;
        }

        $count   = 0;
        $current = new \DateTime((string) $this->start_date);

        while ($count < 1000 && $current->getTimestamp() <= $end) {
            $count++;
            $current = $this->stepWorkDate($current);
        }

        return $count;
    }

    /**
     * One step forward on the work cadence. Month-based rhythms
     * step whole calendar units, matching Service::computeNextDate().
     */
    private function stepWorkDate(\DateTime $from): \DateTime
    {
        return match ($this->service_frequency) {
            'monthly'   => (clone $from)->modify('+1 month'),
            'quarterly' => (clone $from)->modify('+3 months'),
            'annually'  => (clone $from)->modify('+1 year'),
            default     => (clone $from)->modify('+' . (int) $this->workIntervalDays() . ' days'),
        };
    }

    /**
     * The count the document states: the operator's typed value
     * once one is set, otherwise the computed count.
     */
    public function effectiveVisitCount(): ?int
    {
        if ($this->visit_count_user_set && $this->visit_count_estimate) {
            return (int) $this->visit_count_estimate;
        }

        return $this->computedVisitCount();
    }

    /**
     * Billing timing with the display default applied: advance
     * unless arrears was chosen, matching the toggle's first
     * option so a stored null never disagrees with the screen.
     */
    public function effectiveBillingTiming(): string
    {
        return $this->billing_timing === self::TIMING_ARREARS
            ? self::TIMING_ARREARS
            : self::TIMING_ADVANCE;
    }

    /**
     * The date the first bill should go out, derived from timing.
     * Advance bills the first period at the start; arrears bills
     * one billing cycle in. One-time prepay has no stream date.
     */
    public function firstBillDate(): ?string
    {
        if (!$this->start_date || !$this->billing_frequency) {
            return null;
        }

        if ($this->billing_frequency === self::BILLING_ONE_TIME) {
            return null;
        }

        if ($this->effectiveBillingTiming() === self::TIMING_ADVANCE) {
            return (string) $this->start_date;
        }

        $start = new \DateTime((string) $this->start_date);

        $next = match ($this->billing_frequency) {
            'monthly'   => $start->modify('+1 month'),
            'quarterly' => $start->modify('+3 months'),
            'annually'  => $start->modify('+1 year'),
            default     => $this->billingIntervalDays()
                ? $start->modify('+' . $this->billingIntervalDays() . ' days')
                : null,
        };

        return $next ? $next->format('Y-m-d') : null;
    }

    // -- Provisioning state

    public function isProvisioned(): bool
    {
        return !empty($this->provisioned_at);
    }

    /**
     * Held: accepted but not provisioned because the stored
     * intent is missing or points at a service that no longer
     * exists. A provisioning state, not a document state; the
     * plan itself stays accepted and locked.
     */
    public function isHeld(): bool
    {
        if ($this->status !== self::STATUS_ACCEPTED || $this->isProvisioned()) {
            return false;
        }

        if (empty($this->provision_intent)) {
            return true;
        }

        if (in_array($this->provision_intent, ['attach', 'supersede'], true)) {
            $service = $this->provision_service_id
                ? Service::find((int) $this->provision_service_id)
                : null;

            return !$service || $service->isDeleted();
        }

        return false;
    }

    // -- HasScheduledMessages

    /** Days an accepted plan sits unprovisioned before the nag. */
    private const PENDING_NAG_DAYS = 3;

    /**
     * The parent carries the followup and expiring entries behind
     * its sent/viewed gates. A held plan is accepted, so its nag
     * branches on status here: every held week is unbilled work.
     * The reconciler drops the row when provisioned_at fills and
     * the gate blocks a dispatch that races the resolution.
     */
    public function desiredSchedules(): array
    {
        $entries = parent::desiredSchedules();

        if (
            !$this->draft
            && $this->status === self::STATUS_ACCEPTED
            && empty($this->provisioned_at)
            && !empty($this->accepted_at)
        ) {
            $admin = ProposalService::resolveAdminRecipient($this);

            if ($admin) {
                $entries[] = [
                    'slug'          => 'service-plan-pending',
                    'scheduled_for' => gmdate(
                        'Y-m-d 09:00:00',
                        strtotime(
                            '+' . self::PENDING_NAG_DAYS . ' days',
                            strtotime((string) $this->accepted_at)
                        )
                    ),
                    'context'       => [
                        'proposal_id' => (int) $this->id,
                        'client_id'   => (int) $this->client_id,
                    ],
                    'recipient'     => $admin,
                    'gate'          => [ServicePlanService::class, 'stillHeld'],
                ];
            }
        }

        return $entries;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ServicePlanRepository::class;
    }
}

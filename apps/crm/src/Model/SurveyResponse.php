<?php
// src/Model/SurveyResponse.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\SurveyAnswerRepository;
use TSSG\Works\Crm\Repository\SurveyResponseRepository;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Crm\Service\SurveyService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Model\AbstractModel;

/**
 * SurveyResponse model.
 *
 * Dispatch row + answer container in one. Each row represents
 * one client's invitation to fill out a given Survey, plus
 * the resulting submission once they do.
 *
 * Lifecycle:
 *   draft=1, never dispatched                 -> abandoned, and
 *                                                the only state
 *                                                CleanupDraftRecords
 *                                                may reach
 *   draft=0, sent_at set, completed_at null   -> SENT
 *   draft=0, completed_at set, avg_score set  -> COMPLETED
 *   draft=0, sent_at past expiry, no answer   -> EXPIRED
 *
 * Dispatch clears the draft flag, so a request that nobody
 * answers survives to be counted. Response rate is completions
 * over dispatches; a denominator that deletes itself reports
 * every rate as near perfect.
 *
 * Scheduled messages:
 *   survey-followup  Client recipient, at sent_at +
 *                    SURVEY_FOLLOWUP_DAYS. Cancelled by the
 *                    reconciler when completed_at lands.
 */
class SurveyResponse extends AbstractModel implements HasScheduledMessages
{
    use HasDateFilter;
    use SchedulesMessages;

    public const STATUS_SENT      = 'sent';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_EXPIRED   = 'expired';

    private ?Survey $preloadedSurvey = null;
    private bool $preloadedSurveySet = false;

    private ?AbstractClient $preloadedClient = null;
    private bool $preloadedClientSet = false;

    public static function statuses(): array
    {
        return [
            self::STATUS_SENT      => 'Sent',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_EXPIRED   => 'Expired',
        ];
    }

    public function effectiveStatus(): string
    {
        if (!empty($this->completed_at)) {
            return self::STATUS_COMPLETED;
        }
        if (!empty($this->sent_at) && $this->isExpired()) {
            return self::STATUS_EXPIRED;
        }
        return self::STATUS_SENT;
    }

    public function statusLabel(): string
    {
        return self::statuses()[$this->effectiveStatus()] ?? '';
    }

    public function isCompleted(): bool
    {
        return !empty($this->completed_at);
    }

    public function isExpired(): bool
    {
        if (!empty($this->completed_at)) {
            return false;
        }
        $sent = trim((string) ($this->sent_at ?? ''));
        if ($sent === '') {
            return false;
        }
        $cutoff = strtotime(
            '-' . Survey::REQUEST_EXPIRY_DAYS . ' days'
        );
        $sentTs = strtotime($sent);
        return $sentTs !== false && $sentTs < $cutoff;
    }

    public function generatePublicToken(): string
    {
        $this->public_token = parent::generatePublicToken();
        return $this->public_token;
    }

    public function publicUrl(): string
    {
        $token = trim((string) ($this->public_token ?? ''));
        if ($token === '') {
            return '';
        }
        return home_url(user_trailingslashit('tssg/survey/' . $token));
    }

    public function adminViewUrl(): string
    {
        if (!$this->id) {
            return '';
        }
        return admin_url(
            'admin.php?page=tssg-survey-response-view&id=' . (int) $this->id
        );
    }

    // -- HasScheduledMessages

    public function desiredSchedules(): array
    {
        if (!Settings::bool(SettingKeys::ENABLE_CUSTOMER_SURVEYS, true)) {
            return [];
        }

        if (!empty($this->completed_at)) {
            return [];
        }

        if (empty($this->sent_at) || empty($this->client_id)) {
            return [];
        }

        $followupDays = (int) Settings::get(
            SettingKeys::SURVEY_FOLLOWUP_DAYS,
            7
        );

        // Disabled or post-expiry: no followup.
        if ($followupDays <= 0 || $followupDays >= Survey::REQUEST_EXPIRY_DAYS) {
            return [];
        }

        $client = AbstractClient::resolveById((int) $this->client_id);
        if (!$client) {
            return [];
        }

        $when = gmdate(
            'Y-m-d 09:00:00',
            strtotime("+{$followupDays} days", strtotime((string) $this->sent_at))
        );

        return [[
            'slug'          => 'survey-followup',
            'scheduled_for' => $when,
            'context'       => [
                'survey_response_id' => (int) $this->id,
                'survey_id'          => (int) $this->survey_id,
                'client_id'          => (int) $this->client_id,
            ],
            'recipient'     => $client,
            'gate'          => [SurveyService::class, 'stillIncomplete'],
        ]];
    }

    public function defaultRecipient(): ?object
    {
        return $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;
    }

    // -- Related lookups

    public function survey(): ?Survey
    {
        if ($this->preloadedSurveySet) {
            return $this->preloadedSurvey;
        }
        if (!$this->survey_id) {
            return null;
        }
        return Survey::find((int) $this->survey_id);
    }

    public function client(): ?AbstractClient
    {
        if ($this->preloadedClientSet) {
            return $this->preloadedClient;
        }
        if (!$this->client_id) {
            return null;
        }
        return AbstractClient::resolveById((int) $this->client_id);
    }

    public function setPreloadedSurvey(?Survey $survey): void
    {
        $this->preloadedSurvey    = $survey;
        $this->preloadedSurveySet = true;
    }

    public function setPreloadedClient(?AbstractClient $client): void
    {
        $this->preloadedClient    = $client;
        $this->preloadedClientSet = true;
    }

    public function source(): ?AbstractModel
    {
        $type = trim((string) ($this->source_type ?? ''));
        $id   = (int) ($this->source_id ?? 0);

        if ($type === '' || $id <= 0 || !class_exists($type)) {
            return null;
        }

        try {
            return $type::find($id);
        } catch (\Throwable $e) {
            Log::debug(
                '[SurveyResponse::source] Failed to resolve '
                . $type . '#' . $id . ': ' . $e->getMessage()
            );
            return null;
        }
    }

    public function sourceLabel(): string
    {
        $src = $this->source();
        if (!$src) {
            return '';
        }
        $ref = $src->reference_number ?? null;
        if ($ref) {
            return (string) $ref;
        }
        if (method_exists($src, 'displayTitle')) {
            return (string) $src->displayTitle();
        }
        return $this->sourceShortType() . ' #' . (int) $src->id;
    }

    public function sourceShortType(): string
    {
        $type = (string) ($this->source_type ?? '');
        if ($type === '') {
            return '';
        }
        $parts = explode('\\', $type);
        return end($parts) ?: $type;
    }

    public function promoCode(): ?PromoCode
    {
        if (!$this->promo_code_id) {
            return null;
        }
        return PromoCode::find((int) $this->promo_code_id);
    }

    public function testimonial(): ?Testimonial
    {
        if (!$this->testimonial_id) {
            return null;
        }
        return Testimonial::find((int) $this->testimonial_id);
    }

    /**
     * @return array<int, SurveyAnswer>
     */
    public function answersByQuestion(): array
    {
        if (!$this->id) {
            return [];
        }
        $rows = (new SurveyAnswerRepository())
            ->findByResponse((int) $this->id);
        $out = [];
        foreach ($rows as $a) {
            $out[(int) $a->question_id] = $a;
        }
        return $out;
    }

    // -- Display

    public function avgScoreDisplay(): string
    {
        if ($this->avg_score === null || $this->avg_score === '') {
            return "\xE2\x80\x94";
        }
        return number_format((float) $this->avg_score, 0) . ' / 100';
    }

    public function avgScoreTone(): string
    {
        if ($this->avg_score === null || $this->avg_score === '') {
            return 'grey';
        }
        $n = (float) $this->avg_score;
        if ($n < 40)  return 'red';
        if ($n < 70)  return 'yellow';
        return 'green';
    }

    public function formattedSentAt(): string
    {
        return $this->sent_at
            ? FormatUtils::date($this->sent_at)
            : '';
    }

    public function formattedCompletedAt(): string
    {
        return $this->completed_at
            ? FormatUtils::date($this->completed_at)
            : '';
    }

    public function surveyTitle(): string
    {
        $s = $this->survey();
        return $s ? $s->displayTitle()
                  : ('Survey #' . (int) $this->survey_id);
    }

    public function clientName(): string
    {
        $c = $this->client();
        if (!$c) {
            return 'client #' . (int) $this->client_id;
        }
        if (method_exists($c, 'fullName')) {
            $name = trim((string) $c->fullName());
            if ($name !== '' && $name !== 'Untitled Client') {
                return $name;
            }
        }
        $title = trim((string) ($c->title ?? ''));
        if ($title !== '') {
            return $title;
        }
        return 'client #' . (int) $c->id;
    }
    
    public static function countAllCompleted(): int
    {
        return static::repo()?->countAllCompleted() ?? 0;
    }

    public static function globalAverageScore(): ?float
    {
        return static::repo()?->globalAverageScore();
    }

    // -- Token + draft hooks

    protected function afterCreate(): void
    {
        if (empty($this->public_token)) {
            $this->generatePublicToken();
            $this->save();
        }
    }

    /**
     * A dispatched request is a real record, not an abandoned
     * draft. Keying this on completed_at left every unanswered
     * request at draft = 1, where CleanupDraftRecords hard-deleted
     * it once past the retention window. That destroyed the
     * denominator behind every response rate and made the Sent and
     * Expired statuses unreachable on the Responses tab.
     */
    protected function meetsMinimumCriteria(): bool
    {
        return !empty($this->sent_at);
    }

    public static function getAvailableFilters(): array
    {
        return [
            'search',
            'survey_id',
            'status',
            'source_type',
            'score_range',
            'created_at_range',
            'question_id',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => self::statuses(),
            'survey_id'        => self::surveyFilterOptions(),
            'source_type'      => self::sourceTypeFilterOptions(),
            'score_range'      => self::scoreRangeOptions(),
            'created_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    private static function surveyFilterOptions(): array
    {
        try {
            $repo = new \TSSG\Works\Crm\Repository\SurveyRepository();
            return $repo->idTitleMap();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function sourceTypeFilterOptions(): array
    {
        return [
            'invoice'      => 'Invoice',
            'project'      => 'Project',
            'service'      => 'Service',
            'quote'        => 'Quote',
            'estimate'     => 'Estimate',
            'custom'       => 'Custom Proposal',
            'service_plan' => 'Service Plan',
        ];
    }

    private static function scoreRangeOptions(): array
    {
        return [
            'high'   => '70 - 100 (green)',
            'medium' => '40 - 69 (yellow)',
            'low'    => '0 - 39 (red)',
        ];
    }

    public static function resolveSourceTypeFqn(string $key): ?string
    {
        return match ($key) {
            'invoice'  => Invoice::class,
            'project'  => Project::class,
            'service'  => Service::class,
            'quote'        => Quote::class,
            'estimate'     => Estimate::class,
            'custom'       => CustomProposal::class,
            'service_plan' => ServicePlan::class,
            default        => null,
        };
    }

    protected static function repositoryClass(): string
    {
        return SurveyResponseRepository::class;
    }
}

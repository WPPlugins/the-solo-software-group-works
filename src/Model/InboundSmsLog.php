<?php
// src/Model/InboundSmsLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\InboundSmsLogRepository;

/**
 * Audit log entry for an inbound SMS / MMS webhook hit.
 *
 * Created by TwilioInboundController on every webhook delivery
 * from Twilio. Records the raw inbound (from phone, body),
 * the parsed keyword (STOP / START / HELP / other), and the
 * action that was taken in response (opt-out applied, opt-in
 * confirmed, help logged, signature failed, etc.).
 *
 * DB columns:
 *   twilio_message_sid, from_phone, from_phone_clean, to_phone,
 *   body, keyword, action_taken, matched_client_ids,
 *   received_at, created_at
 *
 * Read-only from the UI. The webhook is the only writer.
 * Cleanup is delegated to the retention task alongside the
 * outbound message log.
 */
class InboundSmsLog extends AbstractModel
{
    // -- Keyword constants
    public const KEYWORD_STOP  = 'stop';
    public const KEYWORD_START = 'start';
    public const KEYWORD_HELP  = 'help';
    public const KEYWORD_OTHER = 'other';

    // -- Action constants
    public const ACTION_OPTED_OUT        = 'opted_out';
    public const ACTION_OPTED_IN         = 'opted_in';
    public const ACTION_HELP_LOGGED      = 'help_logged';
    public const ACTION_INBOUND_LOGGED   = 'inbound_logged';
    public const ACTION_UNMATCHED        = 'unmatched';
    public const ACTION_SIGNATURE_FAILED = 'signature_failed';

    public function formattedReceivedAt(): string
    {
        return $this->received_at
            ? gmdate('M j, g:i A', strtotime($this->received_at))
            : '--';
    }
    
    public function bodyPreview(int $length = 80): string
    {
        $body = (string) ($this->body ?? '');
        return mb_strlen($body) > $length
            ? mb_substr($body, 0, $length) . '...'
            : $body;
    }

    public function matchedClientCount(): int
    {
        return count($this->matchedClientIdArray());
    }

    public static function keywordLabels(): array
    {
        return [
            self::KEYWORD_STOP  => 'STOP',
            self::KEYWORD_START => 'START',
            self::KEYWORD_HELP  => 'HELP',
            self::KEYWORD_OTHER => 'Other',
        ];
    }

    public static function actionLabels(): array
    {
        return [
            self::ACTION_OPTED_OUT        => 'Opted Out',
            self::ACTION_OPTED_IN         => 'Opted In',
            self::ACTION_HELP_LOGGED      => 'Help Logged',
            self::ACTION_INBOUND_LOGGED   => 'Inbound Logged',
            self::ACTION_UNMATCHED        => 'Unmatched',
            self::ACTION_SIGNATURE_FAILED => 'Signature Failed',
        ];
    }

    /**
     * Filters surfaced on the Logs hub Inbound tab.
     */
    public static function getAvailableFilters(): array
    {
        return ['keyword', 'action_taken'];
    }

    /**
     * Filter dropdown options keyed by filter name.
     * 'log_action' is the POST param the dropdown uses; the
     * underlying column is action_taken so we accept both.
     */
    public static function getFilterOptions(
        string $filterName
    ): array {
        return match ($filterName) {
            'keyword'      => self::keywordLabels(),
            'action_taken' => self::actionLabels(),
            'log_action'   => self::actionLabels(),
            default        => [],
        };
    }

    public function keywordLabel(): string
    {
        return self::keywordLabels()[$this->keyword] ?? 'Other';
    }

    public function actionLabel(): string
    {
        return self::actionLabels()[$this->action_taken]
            ?? 'Inbound Logged';
    }

    /**
     * Comma-separated client IDs as an array of ints.
     */
    public function matchedClientIdArray(): array
    {
        if (empty($this->matched_client_ids)) {
            return [];
        }

        return array_filter(
            array_map('intval', explode(',', $this->matched_client_ids))
        );
    }

    public function getTitle(): string
    {
        $kw   = strtoupper($this->keyword ?? 'OTHER');
        $from = $this->from_phone ?? 'unknown';
        return "{$kw} from {$from}";
    }

    /**
     * Log rows have no draft state -- skip the draft promotion
     * check that AbstractModel::save() runs for normal models.
     * 
     * TODO: change abstract to true and renove this
     */
    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return InboundSmsLogRepository::class;
    }
}

<?php
// src/Model/AIUsageLogEntry.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\AIUsageLogRepository;
use TSSG\Works\Utils\FormatUtils;

/**
 * One logged AI turn. Written after every turn, success or
 * failure, and read back for rate limiting, the Logs hub AI tab,
 * and admin usage reporting.
 *
 * error_message and error_data are intentionally absent from
 * fieldTypes: both hold raw provider output (the data column is
 * JSON) and plaintext sanitization would mangle it. The pipeline
 * truncates them at the write site; views escape on output.
 *
 * The token columns are absent for a different reason. They are
 * provider-reported integers the pipeline writes itself, never
 * user input, and the positive_int sanitizer stores zero as null.
 * A cached count of zero is the one reading that matters when
 * asking whether prompt caching is landing, so it has to survive.
 */
class AIUsageLogEntry extends AbstractModel
{
    public const CHANNEL_WEB = 'web';
    public const CHANNEL_SMS = 'sms';
    public const CHANNEL_MCP = 'mcp';

    public const STATUS_OK    = 'ok';
    public const STATUS_ERROR = 'error';

    protected function fieldTypes(): array
    {
        return [
            'user_id'        => 'positive_int',
            'channel'        => 'plaintext',
            'prompt_chars'   => 'positive_int',
            'tool_calls'     => 'positive_int',
            'provider_calls' => 'positive_int',
            'status'         => 'plaintext',
            'error_code'     => 'plaintext',
            'model'          => 'plaintext',
            'duration_ms'    => 'positive_int',
        ];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return (int) ($this->user_id ?? 0) > 0;
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status' => [
                self::STATUS_OK    => 'OK',
                self::STATUS_ERROR => 'Error',
            ],
            default => [],
        };
    }

    public function isError(): bool
    {
        return ($this->status ?? self::STATUS_OK) === self::STATUS_ERROR;
    }

    public function statusLabel(): string
    {
        return $this->isError() ? 'Error' : 'OK';
    }

    /** Reuses the messaging status palette until AI gets its own. */
    public function statusCssClass(): string
    {
        return $this->isError() ? 'is-failed' : 'is-sent';
    }

    public function channelLabel(): string
    {
        return match ($this->channel ?? self::CHANNEL_WEB) {
            self::CHANNEL_SMS => 'SMS',
            self::CHANNEL_MCP => 'AI app',
            default           => 'Web',
        };
    }

    /**
     * Input and output tokens as one compact cell value, with the
     * cached share of the input where the provider reported one.
     * The share is the whole point of the cell: input alone is
     * context read across the turn's round trips, which on a deep
     * tool loop is several times what the turn actually billed.
     */
    public function tokensLabel(): string
    {
        if ($this->input_tokens === null && $this->output_tokens === null) {
            return '--';
        }

        $label = number_format((int) ($this->input_tokens ?? 0))
            . ' / '
            . number_format((int) ($this->output_tokens ?? 0));

        $share = $this->cachedShare();

        return $share === null ? $label : $label . ' (' . $share . '% cached)';
    }

    /** Cached input as a count and a share, for the detail view. */
    public function cachedTokensLabel(): string
    {
        if ($this->cached_tokens === null) {
            return '--';
        }

        $share = $this->cachedShare();

        return number_format((int) $this->cached_tokens)
            . ' of ' . number_format((int) ($this->input_tokens ?? 0))
            . ($share === null ? '' : ' (' . $share . '%)');
    }

    /**
     * Share of this turn's input the provider served from cache,
     * or null when the row carries no reading: connectors mode,
     * or a row written before the column existed.
     */
    private function cachedShare(): ?int
    {
        $input = (int) ($this->input_tokens ?? 0);

        if ($this->cached_tokens === null || $input <= 0) {
            return null;
        }

        return (int) round(((int) $this->cached_tokens / $input) * 100);
    }

    /**
     * Provider round trips for the turn. Every real turn makes at
     * least one, so zero marks a row written before the column
     * existed and renders as no data.
     */
    public function providerCallsLabel(): string
    {
        $calls = (int) ($this->provider_calls ?? 0);

        return $calls > 0 ? (string) $calls : '--';
    }

    public function formattedCreatedAt(): string
    {
        return $this->created_at
            ? FormatUtils::date($this->created_at, 'M j, Y g:i A')
            : '';
    }

    protected static function repositoryClass(): string
    {
        return AIUsageLogRepository::class;
    }
}

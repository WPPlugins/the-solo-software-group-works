<?php
// src/Setup/StartPreview.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Setup;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\FormatUtils;

/**
 * What a ledger starting on a day would read from the CRM
 * (modules/setup.md 5): the answer of BillingSource::countsFrom()
 * with the sentences the Business step shows under its dates and the
 * last step shows above Finish. Counts only, never an amount: what
 * the CRM's documents come to is the CRM's to show, and the ledger's
 * own figures do not exist until the first read has posted them.
 */
final class StartPreview
{
    public function __construct(
        public readonly string $start,
        public readonly int $invoices = 0,
        public readonly int $payments = 0,
        public readonly int $credits = 0,
        public readonly int $openBefore = 0,
        public readonly int $creditsBefore = 0,
        public readonly int $before = 0,
        public readonly ?string $earliest = null,
    ) {
    }

    /**
     * @param array{invoices?: int, payments?: int, credits?: int, open_before?: int, credits_before?: int, before?: int, earliest?: ?string} $counts countsFrom()'s answer
     */
    public static function fromCounts(string $start, array $counts): self
    {
        $earliest = (string) ($counts['earliest'] ?? '');

        return new self(
            $start,
            (int) ($counts['invoices'] ?? 0),
            (int) ($counts['payments'] ?? 0),
            (int) ($counts['credits'] ?? 0),
            (int) ($counts['open_before'] ?? 0),
            (int) ($counts['credits_before'] ?? 0),
            (int) ($counts['before'] ?? 0),
            $earliest === '' ? null : substr($earliest, 0, 10)
        );
    }

    /**
     * Every source the first read posts: the documents dated from
     * the day on and the opening balances from before it. The
     * dashboard's progress line reads it as "about", since a document
     * may change while the walk runs.
     */
    public function toPost(): int
    {
        return $this->invoices + $this->payments + $this->credits + $this->openBefore + $this->creditsBefore;
    }

    /**
     * Up to three sentences: what posts from the day on, what comes
     * in as opening balances, and what is older than both and stays
     * out.
     *
     * @return list<string>
     */
    public function sentences(): array
    {
        $day  = FormatUtils::date($this->start);
        $from = self::listOf([
            [$this->invoices, 'invoice', 'invoices'],
            [$this->payments, 'payment', 'payments'],
            [$this->credits, 'credit note', 'credit notes'],
        ]);

        $sentences = [
            $from === ''
                ? 'Nothing in the CRM is dated ' . $day . ' or later yet.'
                : 'Books reads ' . $from . ' dated ' . $day . ' or later.',
        ];

        $opening = self::listOf([
            [$this->openBefore, 'unpaid invoice', 'unpaid invoices'],
            [$this->creditsBefore, 'credit', 'credits'],
        ]);
        if ($opening !== '') {
            $sentences[] = $opening . ' from before that day '
                . ($this->openBefore + $this->creditsBefore === 1 ? 'comes in as an opening balance.' : 'come in as opening balances.');
        }

        if ($this->before > 0) {
            $sentences[] = self::count($this->before, 'older document', 'older documents')
                . ', settled before that day, ' . ($this->before === 1 ? 'stays' : 'stay') . ' out of the books.';
        }

        return $sentences;
    }

    /**
     * "412 invoices, 380 payments and 5 credit notes", the kinds with
     * none left out; '' when every kind has none.
     *
     * @param list<array{0: int, 1: string, 2: string}> $kinds count, singular, plural
     */
    private static function listOf(array $kinds): string
    {
        $parts = [];
        foreach ($kinds as [$count, $one, $many]) {
            if ($count > 0) {
                $parts[] = self::count($count, $one, $many);
            }
        }

        if (count($parts) < 2) {
            return $parts[0] ?? '';
        }

        $last = array_pop($parts);

        return implode(', ', $parts) . ' and ' . $last;
    }

    private static function count(int $count, string $one, string $many): string
    {
        return FormatUtils::number($count, 0) . ' ' . ($count === 1 ? $one : $many);
    }
}

<?php
// src/Reports/ProposalWinRateReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Repository\CustomProposalRepository;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;

/**
 * Proposal Win Rate (the Books repo's modules/reports.md 10): of the
 * proposals sent in a period, a month a row by when each was sent,
 * how many were accepted, rejected or left to expire, and how many
 * still wait for an answer. It reads
 * AbstractProposalRepository::outcomesByMonth(), across every type.
 *
 * The rate is accepted over the proposals that have an answer:
 * accepted, rejected and expired. One still open has not been won or
 * lost, so it is in neither half, and while nothing has an answer
 * the headline says so in words. A proposal signed in person without
 * being sent counts in the month it was signed. A revised proposal
 * is left out, and the revision that replaced it counts in the month
 * it was sent. A status's figure opens the proposal list for that
 * status.
 */
final class ProposalWinRateReport extends CrmReport
{
    /** How many months the chart draws; a longer window keeps its table. */
    private const CHART_MONTHS = 24;

    /** A column of outcomes => the status the proposal list is filtered to for it. */
    private const STATUSES = [
        'accepted' => AbstractProposal::STATUS_ACCEPTED,
        'rejected' => AbstractProposal::STATUS_REJECTED,
        'expired'  => AbstractProposal::STATUS_EXPIRED,
        'open'     => AbstractProposal::STATUS_SENT,
    ];

    public static function key(): string
    {
        return 'crm_proposal_win_rate';
    }

    public static function title(): string
    {
        return 'Proposal Win Rate';
    }

    public static function icon(): string
    {
        return 'report-target';
    }

    public static function description(): string
    {
        return 'Of the proposals you sent, how many were accepted, rejected or left to expire.';
    }

    public static function group(): string
    {
        return self::GROUP_PIPELINE;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function chart(): ?string
    {
        return 'stacked';
    }

    public static function aiRows(): int
    {
        return 36;
    }

    protected static function reads(): array
    {
        return [CustomProposalRepository::class];
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $byMonth = [];
        foreach ((new CustomProposalRepository())->outcomesByMonth($request->from, $request->to) as $line) {
            $byMonth[$line['month']] = $line;
        }

        $list   = admin_url('admin.php?page=tssg-proposals-list');
        $totals = ['sent' => 0, 'accepted' => 0, 'rejected' => 0, 'expired' => 0, 'open' => 0];
        $rows   = [];
        $series = ['Accepted' => [], 'Rejected' => [], 'Expired' => [], 'Still open' => []];

        foreach (self::monthsOf($request->from, $request->to) as $month) {
            $line  = $byMonth[$month] ?? ['sent' => 0, 'accepted' => 0, 'rejected' => 0, 'expired' => 0, 'open' => 0];
            $label = self::monthLabel($month);
            $row   = new ReportRow('detail', [
                'month'    => $label,
                'sent'     => $line['sent'],
                'accepted' => $line['accepted'],
                'rejected' => $line['rejected'],
                'expired'  => $line['expired'],
                'open'     => $line['open'],
                'rate'     => self::rate($line['accepted'], $line['rejected'], $line['expired']),
            ]);

            foreach (array_keys($totals) as $key) {
                $totals[$key] += $line[$key];
            }

            $series['Accepted'][$label]   = (string) $line['accepted'];
            $series['Rejected'][$label]   = (string) $line['rejected'];
            $series['Expired'][$label]    = (string) $line['expired'];
            $series['Still open'][$label] = (string) $line['open'];

            $rows[] = $row;
        }

        // The list filters by status and not by month, so only the totals lead there.
        $total = new ReportRow('total', ['month' => 'Total'] + $totals + ['rate' => self::rate($totals['accepted'], $totals['rejected'], $totals['expired'])]);
        foreach (self::STATUSES as $column => $status) {
            if ($totals[$column] > 0) {
                $total->links[$column] = $list . '&status=' . $status;
            }
        }
        $rows[] = $total;

        $months  = count($rows) - 1;
        $decided = $totals['accepted'] + $totals['rejected'] + $totals['expired'];

        return new ReportResult(
            columns: [
                new ReportColumn('month', 'Sent in'),
                new ReportColumn('sent', 'Sent', 'count', 'right'),
                new ReportColumn('accepted', 'Accepted', 'count', 'right'),
                new ReportColumn('rejected', 'Rejected', 'count', 'right'),
                new ReportColumn('expired', 'Expired', 'count', 'right'),
                new ReportColumn('open', 'Still open', 'count', 'right'),
                new ReportColumn('rate', 'Win rate', 'percent', 'right'),
            ],
            rows: $rows,
            totals: ['sent' => $totals['sent'], 'accepted' => $totals['accepted']],
            chart: $months >= 2 && $months <= self::CHART_MONTHS && $totals['sent'] > 0 ? $series : [],
            notes: [
                'Proposals by the month each was sent, of every type. One signed in person without being sent counts in the month it was signed. A revised proposal is left out; the revision that replaced it counts in the month it was sent.',
                'Win rate is accepted over the proposals that have an answer: accepted, rejected and expired. One still open is in neither half.',
                'A total opens the proposal list for that status, which lists every month.',
            ],
            figures: [
                ['label' => 'Sent', 'value' => (string) $totals['sent'], 'type' => 'count', 'tone' => 'gold'],
                ['label' => 'Accepted', 'value' => (string) $totals['accepted'], 'type' => 'count', 'tone' => 'teal'],
                $decided > 0
                    ? ['label' => 'Win rate', 'value' => (string) self::rate($totals['accepted'], $totals['rejected'], $totals['expired']), 'type' => 'percent', 'tone' => 'grey']
                    : ['label' => 'Win rate', 'value' => 'No answers yet', 'type' => 'text', 'tone' => 'grey'],
            ],
            chartOptions: ['type' => 'count', 'palette' => 'categorical'],
        );
    }

    /** Accepted over the answered, as a percentage to one decimal; null while nothing is answered. */
    private static function rate(int $accepted, int $rejected, int $expired): ?string
    {
        $decided = $accepted + $rejected + $expired;

        return $decided > 0 ? number_format($accepted * 100 / $decided, 1, '.', '') : null;
    }
}

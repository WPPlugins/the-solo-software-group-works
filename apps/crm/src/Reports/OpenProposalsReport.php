<?php
// src/Reports/OpenProposalsReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Repository\CustomProposalRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;

/**
 * Open Proposals (CRM_V2.md, section 22): the proposals put to a
 * client and still waiting for an answer, a proposal a row, the
 * oldest sent first, so the one that has waited longest is the one
 * to chase. It reads AbstractProposalRepository::openRows(), sent or
 * viewed across every type, which is what Proposal Win Rate counts
 * as still open.
 *
 * It is read as of today and takes no date: a proposal is open or it
 * is not. Days open are counted from the day it was sent, on the
 * site's clock. An expiry date already past shows in the error tone:
 * the daily check has not marked it expired yet. A row opens the
 * proposal.
 *
 * The screen draws the first SCREEN_LINES proposals and says how
 * many there are; the figures over the table and the total under it
 * are the whole list's, and the download carries every proposal.
 * The rows are records, so a model reads the count and the totals
 * and never a line (aiRows() stays zero).
 */
final class OpenProposalsReport extends CrmReport
{
    /** How many proposals the screen draws, the oldest sent first. */
    private const SCREEN_LINES = 500;

    public static function key(): string
    {
        return 'crm_open_proposals';
    }

    public static function title(): string
    {
        return 'Open Proposals';
    }

    public static function icon(): string
    {
        return 'proposal';
    }

    public static function description(): string
    {
        return 'Every proposal sent and not yet answered, the longest wait first.';
    }

    public static function group(): string
    {
        return self::GROUP_PIPELINE;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function period(): string
    {
        return AbstractReport::PERIOD_NONE;
    }

    protected static function reads(): array
    {
        return [CustomProposalRepository::class, ResidentialClientRepository::class];
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $today  = $request->to;
        $open   = (new CustomProposalRepository())->openRows();
        $types  = AbstractProposal::types();
        $total  = self::zero($request);
        $viewed = 0;

        // The figures are the whole list's, whatever the screen shows of it.
        foreach ($open as $proposal) {
            $total = $total->plus(self::money($proposal['total'], $request));
            if ($proposal['status'] === AbstractProposal::STATUS_VIEWED) {
                $viewed++;
            }
        }

        $shown = $request->full ? $open : array_slice($open, 0, self::SCREEN_LINES);
        $rows  = [];

        foreach ($shown as $proposal) {
            $row = new ReportRow('detail', [
                'reference' => $proposal['reference'] !== '' ? $proposal['reference'] : 'Proposal ' . $proposal['id'],
                'client'    => $proposal['client'],
                'type'      => $types[$proposal['type']] ?? ucfirst($proposal['type']),
                'sent'      => $proposal['sent_at'],
                'viewed'    => $proposal['viewed_at'],
                'days'      => self::daysOpen($proposal['sent_at'], $today),
                'expires'   => $proposal['expiry_date'],
                'total'     => self::money($proposal['total'], $request)->toDecimal(),
            ], admin_url('admin.php?page=' . AbstractProposal::slugForType($proposal['type']) . '&id=' . $proposal['id']));

            if ($proposal['expiry_date'] !== null && $proposal['expiry_date'] < $today) {
                $row->tones['expires'] = ReportRow::TONE_BAD;
            }

            $rows[] = $row;
        }

        if ($rows !== []) {
            $rows[] = new ReportRow('total', ['reference' => 'Total', 'total' => $total->toDecimal()]);
        }

        $notes = ['Proposals sent and not yet accepted, declined or expired, as of today, of every type. Days open are counted from the day each was sent. The value is each proposal\'s total, tax included.'];
        if (count($open) > count($shown)) {
            $notes[] = 'Showing the first ' . number_format_i18n(count($shown)) . ' of ' . number_format_i18n(count($open)) . ' open proposals. The figures are for all of them, and the download carries every one.';
        }

        return new ReportResult(
            columns: [
                new ReportColumn('reference', 'Reference'),
                new ReportColumn('client', 'Client'),
                new ReportColumn('type', 'Type'),
                new ReportColumn('sent', 'Sent', 'date'),
                new ReportColumn('viewed', 'Viewed', 'date'),
                new ReportColumn('days', 'Days open', 'count', 'right'),
                new ReportColumn('expires', 'Expires', 'date'),
                new ReportColumn('total', 'Total', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['total' => $total->toDecimal()],
            notes: $notes,
            figures: [
                ['label' => 'Open proposals', 'value' => (string) count($open), 'type' => 'count', 'tone' => 'gold'],
                ['label' => 'Their value', 'value' => $total->toDecimal(), 'tone' => 'teal'],
                ['label' => 'Viewed by the client', 'value' => (string) $viewed, 'type' => 'count', 'tone' => 'grey'],
            ],
        );
    }

    /** Whole days from the day a proposal was sent to today; null where no sent date was kept. */
    private static function daysOpen(?string $sent, string $today): ?int
    {
        if ($sent === null) {
            return null;
        }

        return $sent >= $today ? 0 : (int) (new \DateTimeImmutable($sent))->diff(new \DateTimeImmutable($today))->days;
    }
}

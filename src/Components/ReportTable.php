<?php
// src/Components/ReportTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportFormat;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Reports\Reports;

/**
 * A report's table (REPORTS.md, Rendering the table).
 *
 * A component of its own rather than x-tssg.list-display, which
 * takes a PaginatedResult and draws the infinite scroll: a report
 * has no pages, and it is a table at every width, because a
 * statement read as cards loses the columns that make it a
 * statement. It wears tssg-list-table for its look, held at its
 * first column (LISTS.md), and never the card list.
 *
 * The rows are drawn by kind: a header names a section, a detail
 * sits at its depth, a subtotal is bold under a hairline, a total
 * bold under a double rule. Money goes through ReportFormat, a zero
 * as a dash. The first cell is a link where the row has a url and
 * any other cell where the row's links name its column; a cell the
 * row's tones name takes the polarity colour, or is set back where
 * the tone is muted. With links off the same rows are drawn as
 * text, which is the printed sheet.
 *
 * A link to a report the reader may not open is drawn as text too
 * (Reports::followed()). The table decides that, not the report: a
 * dataset is cached once for everyone, so it names the same links
 * whoever asks.
 *
 * Usage:
 *   <x-tssg.report-table :result="$run->result" :currency="$run->request->currency" />
 */
class ReportTable extends Component
{
    /** How deep a detail row is indented before the depths run together. */
    private const MAX_DEPTH = 4;

    /** The longest section a printed sheet keeps on one page. */
    private const KEEP_ROWS = 12;

    /** @var list<array{label: string, class: string}> */
    public array $columns = [];

    /** @var list<array{kind: string, class: string, cells: list<array{text: string, class: string, href: string}>}> */
    public array $rows = [];

    public string $emptyMessage;

    /** @var array<string, bool> report key => whether the reader may open it */
    private array $open = [];

    public function __construct(
        ReportResult $result,
        string $currency = '',
        bool $links = true,
        string $emptyMessage = 'Nothing to show for these choices.'
    ) {
        $this->emptyMessage = $emptyMessage;

        foreach ($result->columns as $index => $column) {
            $this->columns[] = [
                'label' => $column->label,
                'class' => $this->columnClass($column, $index === 0),
            ];
        }

        foreach ($result->rows as $row) {
            $this->rows[] = [
                'kind'  => $row->kind,
                'class' => 'tssg-report-row tssg-report-row--' . $row->kind
                    . ' tssg-report-depth-' . max(0, min(self::MAX_DEPTH, $row->depth)),
                'cells' => $row->kind === 'header'
                    ? $this->headerCells($result, $row)
                    : $this->cells($result, $row, $currency, $links),
            ];
        }
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    /**
     * The rows a section at a time: a header row opens a group that
     * runs to the row before the next one, and a report with no
     * headers is one group. Each is drawn as a tbody of its own, so a
     * printed sheet can keep a section of a statement on one page
     * (report.css, On paper). Only a section of KEEP_ROWS rows or
     * fewer is kept whole: a client's thirty invoices kept together
     * would start every client on a sheet of its own.
     *
     * @return list<array{class: string, rows: list<array<string, mixed>>}>
     */
    public function groups(): array
    {
        $groups = [];
        $open   = [];

        foreach ($this->rows as $row) {
            if ($row['kind'] === 'header' && $open !== []) {
                $groups[] = $open;
                $open     = [];
            }
            $open[] = $row;
        }

        if ($open !== []) {
            $groups[] = $open;
        }

        return array_map(static fn(array $rows): array => [
            'class' => 'tssg-report-group' . (count($rows) <= self::KEEP_ROWS ? ' tssg-report-group--keep' : ''),
            'rows'  => $rows,
        ], $groups);
    }

    public function span(): int
    {
        return max(1, count($this->columns));
    }

    public function render(): string
    {
        return 'admin.components.report-table';
    }

    // -- Cells

    /**
     * A section's name in the held cell and one cell under the rest,
     * so the name stays in view when the figures scroll.
     *
     * @return list<array{text: string, class: string, href: string, span: int}>
     */
    private function headerCells(ReportResult $result, ReportRow $row): array
    {
        $first = $result->columns[0]->key ?? '';
        $cells = [['text' => (string) ($row->cells[$first] ?? ''), 'class' => 'column-primary', 'href' => '', 'span' => 1]];

        if (count($result->columns) > 1) {
            $cells[] = ['text' => '', 'class' => '', 'href' => '', 'span' => count($result->columns) - 1];
        }

        return $cells;
    }

    /** @return list<array{text: string, class: string, href: string, span: int}> */
    private function cells(ReportResult $result, ReportRow $row, string $currency, bool $links): array
    {
        $cells = [];

        foreach ($result->columns as $index => $column) {
            $class = $this->columnClass($column, $index === 0);
            $tone  = $row->tones[$column->key] ?? '';
            if (in_array($tone, ReportRow::TONES, true)) {
                $class .= ' is-' . $tone;
            }

            $href = '';
            if ($links) {
                $href = $this->followed($index === 0 ? $row->url : (string) ($row->links[$column->key] ?? ''));
            }

            $cells[] = [
                'text'  => ReportFormat::value($column->type, $row->cells[$column->key] ?? null, $currency, dash: true),
                'class' => $class,
                'href'  => $href,
                'span'  => 1,
            ];
        }

        return $cells;
    }

    /**
     * The link as the reader may follow it, asked once for each
     * report: a statement by month links every figure to the same
     * one.
     */
    private function followed(string $url): string
    {
        $key = $url === '' ? '' : Reports::keyOf($url);
        if ($key === '') {
            return $url;
        }

        $this->open[$key] ??= Reports::followed($url) !== '';

        return $this->open[$key] ? $url : '';
    }

    private function columnClass(ReportColumn $column, bool $first): string
    {
        $class = $first ? 'column-primary' : 'tssg-report-cell--' . $column->type;

        if ($column->align === 'right') {
            $class .= ' text-right';
        } elseif ($column->align === 'center') {
            $class .= ' text-center';
        } elseif (!$first) {
            $class .= ' tssg-report-cell--left';
        }

        return $class;
    }
}

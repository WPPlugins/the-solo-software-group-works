<?php
// src/Components/ChartStacked.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Reports\Charts\AbstractChart;

/**
 * Stacked bars, as inline SVG (REPORTS.md, Charts): parts of a
 * whole, a bar a category. Columns for a whole by month (expenses
 * by vendor, payments by month); with horizontal set, one bar a
 * name, for parts at one time. Four series and Other: a fifth
 * folds into Other.
 *
 * The segments of a bar are parted by a 2px gap in the surface
 * colour, never by a border, and are square: the gap would cut
 * through a rounded end. A figure below zero stacks the other way from
 * the same baseline (a month's refunds under its payments). The
 * band behind a bar is the hover target and its tooltip lists every
 * part; the largest few bars carry their total. The legend names
 * the series in stack order.
 *
 * Usage:
 *   <x-tssg.chart-stacked :series="$result->chart" :options="$result->chartOptions" title="Expenses by vendor" :currency="$currency" />
 */
class ChartStacked extends AbstractChart
{
    private const LABEL_COLUMN = 34.0;
    private const VALUE_ROOM   = 22.0;

    public bool $horizontal;
    public int $height = 0;
    public int $thickness = 0;
    public string $desc = '';
    public string $axisY = '';
    public string $zero = '';
    public string $plotX;
    public string $plotWidth;
    public string $labelX;

    /** @var list<array<string, mixed>> */
    public array $stacks = [];

    /** @var list<array{y: string, labelY: string, label: string}> */
    public array $ticks = [];

    public function __construct(
        array $series = [],
        array $options = [],
        string $title = '',
        string $currency = '',
        string $size = self::SIZE_FULL
    ) {
        parent::__construct($series, $options, $title, $currency, $size);

        if ($this->palette === '') {
            $this->palette = self::PALETTE_CATEGORICAL;
        }

        $this->horizontal = !empty($options['horizontal']);
        $this->plotX      = $this->pct(self::LABEL_COLUMN);
        $this->plotWidth  = $this->pct(100 - self::LABEL_COLUMN);
        $this->labelX     = $this->pct(self::LABEL_COLUMN - 2);

        $series = $this->folded();
        $labels = $this->labels($series);
        if ($labels === []) {
            return;
        }

        $classes = [];
        $index   = 0;
        foreach (array_keys($series) as $name) {
            $classes[$name] = $this->colourClass($index, (string) $name);
            $this->legend[] = ['label' => (string) $name, 'class' => $classes[$name]];
            $index++;
        }

        // Each bar's parts, and how far it reaches either side of zero.
        $parts = [];
        $above = [];
        $below = [];
        foreach ($labels as $at => $label) {
            $parts[$at] = [];
            $above[$at] = 0.0;
            $below[$at] = 0.0;
            foreach ($series as $name => $points) {
                if (!isset($points[$label]) || (float) $points[$label] === 0.0) {
                    continue;
                }
                $value        = (float) $points[$label];
                $from         = $value > 0 ? $above[$at] : $below[$at];
                $parts[$at][] = ['name' => (string) $name, 'raw' => $points[$label], 'from' => $from, 'to' => $from + $value];
                if ($value > 0) {
                    $above[$at] += $value;
                } else {
                    $below[$at] += $value;
                }
            }
        }

        $this->horizontal
            ? $this->layOutRows($labels, $parts, $above, $below, $classes)
            : $this->layOutColumns($labels, $parts, $above, $below, $classes);

        $this->desc = sprintf(
            '%1$d stacked %2$s of %3$s.',
            count($labels),
            count($labels) === 1 ? 'bar' : 'bars',
            implode(', ', array_keys($series))
        );
    }

    public function isEmpty(): bool
    {
        return $this->stacks === [];
    }

    public function render(): string
    {
        return 'admin.components.chart-stacked';
    }

    // -- Layout

    private function layOutColumns(array $labels, array $parts, array $above, array $below, array $classes): void
    {
        $count = count($labels);
        $top   = $this->isWidget() ? 4 : 20;
        $plot  = $this->isWidget() ? 56 : 180;
        $ticks = $this->ticks(min($below), max($above));
        $low   = $ticks[0];
        $high  = end($ticks);
        $y     = static fn(float $value): float => $top + $plot * ($high - $value) / ($high - $low);
        $shown = $count <= 12 ? $this->labelled(array_map(static fn(float $a, float $b): float => $a + $b, $above, $below), 6) : [];
        [$desk, $phone] = $this->labelSteps($labels);

        $this->thickness = match (true) {
            $count <= 6  => $this->isWidget() ? 14 : 24,
            $count <= 12 => $this->isWidget() ? 8 : 16,
            $count <= 18 => $this->isWidget() ? 6 : 10,
            default      => $this->isWidget() ? 4 : 6,
        };
        $this->height = $top + $plot + ($this->isWidget() ? 0 : 24);
        $this->axisY  = $this->px($y(0.0));

        if (!$this->isWidget()) {
            $this->ticks = $this->scale($ticks, $y);
        }

        foreach ($labels as $at => $label) {
            $segments = [];
            $rows     = [];
            foreach ($parts[$at] as $part) {
                $segments[] = [
                    'class'  => $classes[$part['name']],
                    'y'      => $this->px(min($y($part['from']), $y($part['to']))),
                    'height' => $this->px(abs($y($part['from']) - $y($part['to']))),
                ];
                $rows[] = ['value' => $this->full($part['raw']), 'series' => $part['name'], 'class' => $classes[$part['name']]];
            }

            $total = $above[$at] + $below[$at];

            $this->stacks[] = [
                'label'    => $label,
                'tipLabel' => $label,
                'tip'      => $this->tip($rows),
                'aria'     => $label . ': ' . $this->full(number_format($total, 2, '.', '')) . ' in ' . count($rows) . ' parts',
                'segments' => $segments,
                'centre'   => $this->pct(($at + 0.5) / $count * 100),
                'bandX'    => $this->pct($at / $count * 100),
                'bandW'    => $this->pct(100 / $count),
                'shift'    => $this->px(-$this->thickness / 2),
                'short'    => isset($shown[$at]) && !$this->isWidget() && $above[$at] > 0 ? $this->short($total) : '',
                'shortY'   => $this->px($y($above[$at]) - 5),
                'tickY'    => $this->px($top + $plot + 16),
                'skip'     => $at % $desk !== 0,
                'thin'     => $at % $phone !== 0,
                'dense'    => $count > 6,
            ];
        }
    }

    public function isScaled(): bool
    {
        return !$this->horizontal && !$this->isWidget();
    }

    private function layOutRows(array $labels, array $parts, array $above, array $below, array $classes): void
    {
        $row    = $this->isWidget() ? 22 : 30;
        $thick  = $this->isWidget() ? 12 : 16;
        $up     = max(0.0, max($above));
        $down   = max(0.0, -min($below));
        $span   = max($up + $down, 0.01);
        $left   = $down > 0 ? self::VALUE_ROOM : 0.0;
        $usable = 100 - $left - self::VALUE_ROOM;
        $zero   = $left + $usable * $down / $span;
        $x      = static fn(float $value): float => $zero + $usable * $value / $span;
        $shown  = $this->labelled(array_map(static fn(float $a, float $b): float => $a + $b, $above, $below));

        $this->thickness = $thick;
        $this->height    = count($labels) * $row + 4;
        $this->zero      = $this->pct($zero);

        foreach ($labels as $at => $label) {
            $segments = [];
            $rows     = [];
            foreach ($parts[$at] as $part) {
                $segments[] = [
                    'class' => $classes[$part['name']],
                    'x'     => $this->pct(min($x($part['from']), $x($part['to']))),
                    'width' => $this->pct(abs($x($part['from']) - $x($part['to']))),
                ];
                $rows[] = ['value' => $this->full($part['raw']), 'series' => $part['name'], 'class' => $classes[$part['name']]];
            }

            $total = $above[$at] + $below[$at];

            $this->stacks[] = [
                'label'    => $label,
                'clipped'  => $this->clip($label),
                'tipLabel' => $label,
                'tip'      => $this->tip($rows),
                'aria'     => $label . ': ' . $this->full(number_format($total, 2, '.', '')) . ' in ' . count($rows) . ' parts',
                'segments' => $segments,
                'top'      => $this->px($at * $row),
                'row'      => $row,
                'y'        => $this->px($at * $row + ($row - $thick) / 2),
                'middle'   => $this->px($at * $row + $row / 2),
                'short'    => isset($shown[$at]) && !$this->isWidget() && $above[$at] > 0 ? $this->short($total) : '',
                'shortX'   => $this->pct($x($above[$at])),
            ];
        }
    }
}

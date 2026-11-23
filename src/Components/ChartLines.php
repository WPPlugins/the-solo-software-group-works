<?php
// src/Components/ChartLines.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Reports\Charts\AbstractChart;

/**
 * One to four lines over time, as inline SVG (REPORTS.md, Charts):
 * a measure by month, or this period against the one before it. A
 * fifth series folds into Other.
 *
 * A line is 2px with round joins and ends on an 8px marker ringed
 * in the surface colour. The lines are drawn in a plot that
 * stretches to the chart's width while their stroke keeps its
 * weight; the markers sit outside that stretch, so they stay round.
 * Each position along the axis has a band the pointer only has to
 * be nearest to: report-chart.js moves the crosshair there and
 * lists every series at that position in one tooltip. The first
 * series carries its closing value; the legend, drawn for two or
 * more, names the rest.
 *
 * Usage:
 *   <x-tssg.chart-lines :series="$result->chart" :options="$result->chartOptions" title="Net by month" :currency="$currency" />
 */
class ChartLines extends AbstractChart
{
    /** The width the stretched plot is drawn in before it is fitted to the chart. */
    private const PLOT_UNITS = 1000;

    public int $height = 0;
    public int $plotTop;
    public int $plotHeight;
    public string $axisY = '';
    public string $desc = '';
    public int $plotUnits = self::PLOT_UNITS;

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    /** @var list<array<string, mixed>> */
    public array $bands = [];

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

        $this->plotTop    = $this->isWidget() ? 8 : 22;
        $this->plotHeight = $this->isWidget() ? 48 : 180;

        $series = $this->folded();
        $labels = $this->labels($series);
        if ($labels === []) {
            return;
        }

        $values = [];
        foreach ($series as $points) {
            foreach ($points as $value) {
                $values[] = (float) $value;
            }
        }

        $count = count($labels);
        $ticks = $this->ticks(min($values), max($values));
        $low   = $ticks[0];
        $high  = end($ticks);
        $y     = fn(float $value): float => $this->plotHeight * ($high - $value) / ($high - $low);
        $place = array_flip($labels);

        $this->height = $this->plotTop + $this->plotHeight + ($this->isWidget() ? 6 : 24);
        $this->axisY  = $this->px($this->plotTop + $y(0.0));

        if (!$this->isWidget()) {
            $this->ticks = $this->scale($ticks, fn(float $value): float => $this->plotTop + $y($value));
        }

        $rows  = array_fill(0, $count, []);
        $index = 0;
        foreach ($series as $name => $points) {
            $class  = $this->colourClass($index, $name);
            $path   = [];
            $last   = null;

            foreach ($points as $label => $raw) {
                $at     = $place[(string) $label];
                $path[] = $this->px(($at + 0.5) / $count * self::PLOT_UNITS) . ',' . $this->px($y((float) $raw));
                $last   = [$at, $raw];

                $rows[$at][] = ['value' => $this->full($raw), 'series' => $name, 'class' => $class];
            }

            $this->lines[] = [
                'class'  => $class,
                'points' => implode(' ', $path),
                'endX'   => $this->pct(($last[0] + 0.5) / $count * 100),
                'endY'   => $this->px($this->plotTop + $y((float) $last[1])),
                'aria'   => $name . ', ending at ' . $this->full($last[1]),
                'short'  => $index === 0 && !$this->isWidget() ? $this->short((float) $last[1]) : '',
                'shortY' => $this->px($this->plotTop + $y((float) $last[1]) - 10),
            ];
            $this->legend[] = ['label' => $name, 'class' => $class];
            $index++;
        }

        [$desk, $phone] = $this->labelSteps($labels);

        foreach ($labels as $at => $label) {
            $this->bands[] = [
                'label'    => $label,
                'tipLabel' => $label,
                'tip'      => $this->tip($rows[$at]),
                'x'        => $this->pct($at / $count * 100),
                'width'    => $this->pct(100 / $count),
                'centre'   => $this->pct(($at + 0.5) / $count * 100),
                'tickY'    => $this->px($this->plotTop + $this->plotHeight + 16),
                'skip'     => $at % $desk !== 0,
                'thin'     => $at % $phone !== 0,
            ];
        }

        $first      = (string) array_key_first($series);
        $this->desc = sprintf(
            '%1$d %2$s over %3$d %4$s. %5$s ends at %6$s.',
            count($series),
            count($series) === 1 ? 'line' : 'lines',
            $count,
            $count === 1 ? 'point' : 'points',
            $first,
            $this->full((string) end($series[$first]))
        );
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    public function isScaled(): bool
    {
        return !$this->isWidget();
    }

    public function render(): string
    {
        return 'admin.components.chart-lines';
    }
}

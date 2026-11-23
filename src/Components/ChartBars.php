<?php
// src/Components/ChartBars.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Reports\Charts\AbstractChart;

/**
 * Bars from a zero baseline, as inline SVG (REPORTS.md, Charts): one
 * series, a bar a category. Horizontal for magnitude across names
 * (sales by client, the aging buckets), where the names read whole
 * beside their bars; vertical for a measure over a few periods (net
 * due by period, cash by month).
 *
 * A bar is 24px thick at most with a 4px rounded data end and a
 * square baseline, drawn as a rounded bar with its baseline half
 * squared over. A figure below zero grows the other way from the
 * same baseline, in the diverging colour when the report asks for
 * it. The largest few bars carry their value; every bar carries it
 * in its label for a reader and in the tooltip.
 *
 * Usage:
 *   <x-tssg.chart-bars :series="$result->chart" :options="$result->chartOptions" title="Sales by client" :currency="$currency" />
 */
class ChartBars extends AbstractChart
{
    /** The share of a horizontal chart's width its names take. */
    private const LABEL_COLUMN = 34.0;

    /** The share of the plot kept clear past a bar's end, for its value. */
    private const VALUE_ROOM = 22.0;

    public bool $horizontal;
    public int $height = 0;
    public int $thickness = 0;
    public string $desc = '';
    public string $zero = '';
    public string $plotX;
    public string $plotWidth;
    public string $labelX;
    public string $axisY = '';

    /** @var list<array<string, mixed>> */
    public array $bars = [];

    /** @var list<array{y: string, labelY: string, label: string}> vertical only */
    public array $ticks = [];

    public function __construct(
        array $series = [],
        array $options = [],
        string $title = '',
        string $currency = '',
        string $size = self::SIZE_FULL
    ) {
        parent::__construct($series, $options, $title, $currency, $size);

        $this->horizontal = !empty($options['horizontal']);
        $this->plotX      = $this->pct(self::LABEL_COLUMN);
        $this->plotWidth  = $this->pct(100 - self::LABEL_COLUMN);
        $this->labelX     = $this->pct(self::LABEL_COLUMN - 2);

        $name   = (string) array_key_first($this->series);
        $points = $this->series[$name] ?? [];
        if ($points === []) {
            return;
        }

        $this->horizontal ? $this->layOutRows($name, $points) : $this->layOutColumns($name, $points);

        $largest    = $this->largestLabel($points);
        $this->desc = sprintf(
            '%1$s, %2$d %3$s. The largest is %4$s at %5$s.',
            $name !== '' ? $name : 'Bars',
            count($points),
            count($points) === 1 ? 'bar' : 'bars',
            $largest,
            $this->full($points[$largest])
        );
    }

    public function isEmpty(): bool
    {
        return $this->bars === [];
    }

    public function render(): string
    {
        return 'admin.components.chart-bars';
    }

    // -- Layout

    /** @param array<string, string> $points */
    private function layOutRows(string $name, array $points): void
    {
        $row   = $this->isWidget() ? 22 : 30;
        $thick = $this->isWidget() ? 12 : 16;

        $values = array_map('floatval', array_values($points));
        $above  = max(0.0, max($values));
        $below  = max(0.0, -min($values));
        $span   = max($above + $below, 0.01);

        $left   = $below > 0 ? self::VALUE_ROOM : 0.0;
        $usable = 100 - $left - self::VALUE_ROOM;
        $zero   = $left + $usable * $below / $span;
        $shown  = $this->labelled($values);

        $this->thickness = $thick;
        $this->height    = count($points) * $row + 4;
        $this->zero      = $this->pct($zero);

        $index = 0;
        foreach ($points as $label => $raw) {
            $value = (float) $raw;
            $width = $usable * abs($value) / $span;
            $start = $value < 0 ? $zero - $width : $zero;
            $class = $this->colourClass($index, $name, $value, count($points));

            $href = $this->linkFor((string) $label);

            $this->bars[] = [
                'label'    => (string) $label,
                'clipped'  => $this->clip((string) $label),
                'href'     => $href,
                'aria'     => $label . ': ' . $this->full($raw),
                'tipLabel' => (string) $label,
                'tip'      => $this->tip([['value' => $this->full($raw), 'series' => $name, 'class' => $class]]),
                'class'    => $class,
                'top'      => $this->px($index * $row),
                'row'      => $row,
                'y'        => $this->px($index * $row + ($row - $thick) / 2),
                'middle'   => $this->px($index * $row + $row / 2),
                'x'        => $this->pct($start),
                'width'    => $this->pct($width),
                // The baseline half, squared over the rounded bar.
                'squareX'  => $this->pct($value < 0 ? $zero - $width / 2 : $zero),
                'squareW'  => $this->pct($width / 2),
                // A panel's bar keeps its figure for the tooltip, but
                // a tap on a bar that opens something opens it, so
                // that bar says its figure where it stands.
                'short'    => isset($shown[$index]) && (!$this->isWidget() || $href !== '') ? $this->short($value) : '',
                'shortX'   => $this->pct($value < 0 ? $zero - $width : $zero + $width),
                'shortDx'  => $value < 0 ? -6 : 6,
                'anchor'   => $value < 0 ? 'end' : 'start',
            ];
            $index++;
        }
    }

    /** @param array<string, string> $points */
    private function layOutColumns(string $name, array $points): void
    {
        $count  = count($points);
        $top    = $this->isWidget() ? 4 : 20;
        $plot   = $this->isWidget() ? 56 : 180;
        $band   = $this->isWidget() ? 0 : 24;
        $values = array_map('floatval', array_values($points));
        $ticks  = $this->ticks(min($values), max($values));
        $low    = $ticks[0];
        $high   = end($ticks);
        $y      = static fn(float $value): float => $top + $plot * ($high - $value) / ($high - $low);
        $shown  = $count <= 12 ? $this->labelled($values, 6) : [];

        $this->thickness = match (true) {
            $count <= 6  => $this->isWidget() ? 14 : 24,
            $count <= 12 => $this->isWidget() ? 8 : 16,
            $count <= 18 => $this->isWidget() ? 6 : 10,
            default      => $this->isWidget() ? 4 : 6,
        };
        $this->height = $top + $plot + $band;
        $this->axisY  = $this->px($y(0.0));

        if (!$this->isWidget()) {
            $this->ticks = $this->scale($ticks, $y);
        }

        [$desk, $phone] = $this->labelSteps(array_map('strval', array_keys($points)));

        $index = 0;
        foreach ($points as $label => $raw) {
            $value  = (float) $raw;
            $edge   = $y($value);
            $base   = $y(0.0);
            $height = abs($edge - $base);
            $class  = $this->colourClass($index, $name, $value, $count);

            $this->bars[] = [
                'label'    => (string) $label,
                'href'     => $this->linkFor((string) $label),
                'aria'     => $label . ': ' . $this->full($raw),
                'tipLabel' => (string) $label,
                'tip'      => $this->tip([['value' => $this->full($raw), 'series' => $name, 'class' => $class]]),
                'class'    => $class,
                'centre'   => $this->pct(($index + 0.5) / $count * 100),
                'bandX'    => $this->pct($index / $count * 100),
                'bandW'    => $this->pct(100 / $count),
                'y'        => $this->px(min($edge, $base)),
                'height'   => $this->px($height),
                'squareY'  => $this->px($value < 0 ? $base : $edge + $height / 2),
                'squareH'  => $this->px($height / 2),
                'shift'    => $this->px(-$this->thickness / 2),
                'short'    => isset($shown[$index]) && !$this->isWidget() ? $this->short($value) : '',
                'shortY'   => $this->px($value < 0 ? $edge + 13 : $edge - 5),
                'tickY'    => $this->px($top + $plot + 16),
                'skip'     => $index % $desk !== 0,
                'thin'     => $index % $phone !== 0,
                // Past six columns a value over a column would run
                // into its neighbour's on a phone.
                'dense'    => $count > 6,
            ];
            $index++;
        }
    }

    public function isScaled(): bool
    {
        return !$this->horizontal && !$this->isWidget();
    }

    /** @param array<string, string> $points */
    private function largestLabel(array $points): string
    {
        $best = (string) array_key_first($points);
        foreach ($points as $label => $value) {
            if ((float) $value > (float) $points[$best]) {
                $best = (string) $label;
            }
        }

        return $best;
    }
}

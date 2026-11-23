<?php
// src/Components/ChartDonut.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Reports\Charts\AbstractChart;

/**
 * A donut, as inline SVG (REPORTS.md, Charts): four parts of a
 * whole at most, the total in the hole. For a glance at a split and
 * nothing closer: values that sit near one another belong in bars.
 *
 * With more than four parts the first three keep their slices and
 * the rest fold into Other. A part at zero or below draws nothing,
 * and fewer than two parts draw no chart at all, since one slice is
 * a number and the stat card already shows it. The slices are
 * parted by a 2px gap in the surface colour. The legend beside the
 * ring names every slice, so identity never rests on colour alone.
 *
 * Usage:
 *   <x-tssg.chart-donut :series="$result->chart" :options="$result->chartOptions" title="Payments by method" :currency="$currency" />
 */
class ChartDonut extends AbstractChart
{
    private const MAX_SLICES = 4;

    public int $box;
    public string $centre;
    public string $radius;
    public int $stroke;
    public string $total = '';
    public string $totalLabel = '';
    public string $desc = '';

    /** @var list<array<string, mixed>> */
    public array $slices = [];

    public function __construct(
        array $series = [],
        array $options = [],
        string $title = '',
        string $currency = '',
        string $size = self::SIZE_FULL
    ) {
        parent::__construct($series, $options, $title, $currency, $size);

        $this->palette = self::PALETTE_CATEGORICAL;
        $this->box     = $this->isWidget() ? 96 : 168;
        $this->stroke  = $this->isWidget() ? 14 : 22;
        $this->centre  = $this->px($this->box / 2);

        $radius       = ($this->box - $this->stroke) / 2 - 1;
        $this->radius = $this->px($radius);

        $name  = (string) array_key_first($this->series);
        $parts = array_filter($this->series[$name] ?? [], static fn(string $value): bool => (float) $value > 0);
        if (count($parts) < 2) {
            return;
        }

        if (count($parts) > self::MAX_SLICES) {
            $tail  = array_slice($parts, self::MAX_SLICES - 1, null, true);
            $parts = array_slice($parts, 0, self::MAX_SLICES - 1, true)
                + [self::OTHER => number_format(array_sum(array_map('floatval', $tail)), 2, '.', '')];
        }

        $whole = array_sum(array_map('floatval', $parts));
        $round = 2 * M_PI * $radius;
        $gap   = 2.0;
        $from  = 0.0;
        $index = 0;

        foreach ($parts as $label => $raw) {
            $arc   = $round * (float) $raw / $whole;
            $drawn = max($arc - $gap, 0.5);
            $class = $this->colourClass($index, (string) $label);
            $share = number_format((float) $raw * 100 / $whole, 1) . '%';

            $this->slices[] = [
                'class'    => $class,
                'dash'     => $this->px($drawn) . ' ' . $this->px($round - $drawn),
                'offset'   => $this->px(-$from),
                'aria'     => $label . ': ' . $this->full($raw) . ', ' . $share,
                'tipLabel' => (string) $label,
                'tip'      => $this->tip([['value' => $this->full($raw), 'series' => $share . ' of ' . $name, 'class' => $class]]),
            ];
            $this->legend[] = ['label' => (string) $label, 'class' => $class];

            $from += $arc;
            $index++;
        }

        $this->total      = $this->short($whole);
        $this->totalLabel = $name;
        $this->desc       = sprintf('%1$s in %2$d parts, %3$s in all.', $name, count($parts), $this->full(number_format($whole, 2, '.', '')));
    }

    public function isEmpty(): bool
    {
        return $this->slices === [];
    }

    public function render(): string
    {
        return 'admin.components.chart-donut';
    }
}

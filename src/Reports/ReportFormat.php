<?php
// src/Reports/ReportFormat.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\FormatUtils;

/**
 * A report's values as a person reads them. Money crosses the
 * framework as decimal strings and is formatted here, at the edge,
 * by FormatUtils::currency(); the table, the stat cards, the widget
 * and the printed sheet all ask this class, so a figure reads the
 * same wherever it is drawn. A download asks plain(), which leaves
 * a figure a number a spreadsheet can add.
 */
final class ReportFormat
{
    /** The table's zero. */
    public const DASH = '-';

    /**
     * One value by its column's type. A money zero is a dash in the
     * table and a figure on a stat card, which $dash says.
     */
    public static function value(string $type, mixed $value, string $currency, bool $dash = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'money'   => $dash && self::isZero($value) ? self::DASH : FormatUtils::currency((string) $value, $currency),
            'count'   => number_format_i18n((float) $value),
            'percent' => FormatUtils::number((string) $value, 1) . '%',
            'date'    => FormatUtils::date((string) $value),
            default   => (string) $value,
        };
    }

    /**
     * A value short enough for a label on a chart's mark or axis:
     * in full under ten thousand (640, 1,284), then 12.9K, 4.2M. For
     * drawing only: the table and the tooltip carry the figure whole,
     * so this takes the float the chart already scaled. An axis that
     * reaches ten thousand asks for $short on every tick, so one axis
     * is written in one style (2.5K under 10K).
     */
    public static function compact(string $type, float $value, string $currency, bool $short = false): string
    {
        [$thousands, $decimal] = FormatUtils::separators();

        $size = abs($value);
        if ($size >= 10000 || ($short && $size >= 1000)) {
            [$scaled, $suffix] = match (true) {
                $size >= 1e9 => [$size / 1e9, 'B'],
                $size >= 1e6 => [$size / 1e6, 'M'],
                default      => [$size / 1e3, 'K'],
            };
            $number = rtrim(rtrim(number_format($scaled, 1, $decimal, ''), '0'), $decimal) . $suffix;
        } elseif ($type === 'money' && $size < 100 && floor($size) !== $size) {
            $number = number_format($size, 2, $decimal, $thousands);
        } else {
            $number = number_format(round($size), 0, $decimal, $thousands);
        }

        $sign = $value < 0 && $number !== '0' ? '-' : '';

        if ($type === 'percent') {
            return $sign . $number . '%';
        }
        if ($type !== 'money') {
            return $sign . $number;
        }

        $symbol = FormatUtils::currencySymbol($currency !== '' ? $currency : null);

        return match (FormatUtils::currencyPosition()) {
            'after'        => $sign . $number . rtrim($symbol),
            'after_space'  => $sign . $number . ' ' . rtrim($symbol),
            'before_space' => $sign . rtrim($symbol) . ' ' . $number,
            default        => $sign . $symbol . $number,
        };
    }

    /** A value for a file: a number stays a plain number, a date its Y-m-d, text as it is. */
    public static function plain(string $type, mixed $value): string
    {
        return $value === null ? '' : (string) $value;
    }

    /**
     * A result's headline figures as StatStrip's stats. On a widget
     * every card opens the report, with the same arguments; on the
     * report's own page a card opens what explains its figure, where
     * the figure names it and the reader may open it.
     *
     * @return list<array<string, string>>
     */
    public static function stats(ReportRun $run, bool $linkToReport = false): array
    {
        $request = $run->request;
        $stats   = [];

        foreach ($run->result->figures as $figure) {
            $type = (string) ($figure['type'] ?? 'money');
            $stat = [
                'label' => (string) ($figure['label'] ?? ''),
                'value' => self::value($type, $figure['value'] ?? '', $request->currency),
                'tone'  => (string) ($figure['tone'] ?? 'grey'),
                'href'  => $linkToReport ? $run->url() : Reports::followed((string) ($figure['url'] ?? '')),
            ];

            if (isset($figure['compare']) && $request->compareTo !== null) {
                $stat['sub'] = $request->compareLabel() . ': ' . self::value($type, $figure['compare'], $request->currency);
            }

            $stats[] = $stat;
        }

        return $stats;
    }

    private static function isZero(mixed $value): bool
    {
        return preg_match('/^-?0*(?:\.0*)?$/', (string) $value) === 1;
    }
}

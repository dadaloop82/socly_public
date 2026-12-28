<?php
/*
 * SOCLY Project Header
 *
 *   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
 *   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
 *   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
 *   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
 *   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
 *   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
 *
 *   SOCLY — https://socly.it/
 *   Open-source project for association management.
 *   Independent project by Stimpfl Daniel. Free software.
 *   Repository: https://github.com/dadaloop82/socly_public
 *   License: Socly Source-Available License (Community / Base Edition)
 *   Copyright (c) 2026 Socly. All rights reserved.
 *
 *   This header is part of the project identity. Keep it in derived files.
 *
 */

declare(strict_types=1);

namespace Socly\Support;

/**
 * Server-side SVG charts for the printable sheets (annual report PDF export).
 *
 * The export sheet is a static HTML page printed by the browser: the CSP allows scripts from
 * 'self' only and printed output must not depend on a canvas render happening before printing.
 * Charts are therefore inline SVG generated here; every method returns a self-contained `<svg>`
 * in a 520-unit-wide viewBox that the sheet CSS scales to the card width. Labels come from the
 * service and are escaped here.
 */
final class SvgChart
{
    private const WIDTH = 520.0;
    private const PAD_LEFT = 62.0;
    private const PAD_RIGHT = 14.0;
    private const GRID = '#e8e3df';
    private const AXIS = '#cbc5c0';
    private const TRACK = '#efeae7';
    private const DEFAULT_COLOR = '#0D6E66';

    /**
     * Ring chart: each value as a share of the total, with a legend (label, amount, share) below.
     *
     * @param list<string> $labels
     * @param list<float|int> $values
     * @param list<string> $colors
     * @param callable(float|int):string $format amount formatter for the legend
     */
    public static function donut(array $labels, array $values, array $colors, string $ariaLabel, callable $format): string
    {
        $labels = array_values($labels);
        $values = array_map(static fn (mixed $value): float => max(0.0, (float) $value), array_values($values));
        $count = count($values);
        if ($count === 0) {
            return '';
        }
        $labels = array_pad($labels, $count, '');
        $colors = $colors !== [] ? array_values($colors) : [self::DEFAULT_COLOR];
        $total = array_sum($values);
        $clock = 2 * M_PI * 56.0;

        $centerX = 260.0;
        $centerY = 84.0;
        $legendTop = 164.0;
        $height = (int) ceil(max(206.0, $legendTop + $count * 16.0 + 6.0));

        $svg = self::open($height, $ariaLabel);
        $svg .= sprintf(
            '<circle cx="%.1f" cy="%.1f" r="56" fill="none" stroke="%s" stroke-width="24"/>',
            $centerX,
            $centerY,
            self::TRACK
        );
        $offset = 0.0;
        foreach ($values as $index => $value) {
            $share = $total > 0 ? $value / $total : 0.0;
            $length = $clock * $share;
            if ($length > 0.01) {
                $svg .= sprintf(
                    '<circle cx="%.1f" cy="%.1f" r="56" fill="none" stroke="%s" stroke-width="24"'
                    . ' stroke-dasharray="%.2f %.2f" stroke-dashoffset="%.2f" transform="rotate(-90 %.1f %.1f)"/>',
                    $centerX,
                    $centerY,
                    self::color((string) ($colors[$index % count($colors)] ?? self::DEFAULT_COLOR)),
                    $length,
                    max(0.0, $clock - $length),
                    -$offset,
                    $centerX,
                    $centerY
                );
            }
            $offset += $length;
        }
        foreach ($values as $index => $value) {
            $y = $legendTop + $index * 16.0;
            $share = $total > 0 ? round($value * 100 / $total, 1) : 0.0;
            $caption = self::truncate((string) ($labels[$index] ?? ''), 40)
                . ' — ' . (string) $format($value)
                . ' (' . number_format($share, 1, ',', '.') . '%)';
            $svg .= sprintf(
                '<rect x="%.1f" y="%.1f" width="9" height="9" rx="2" fill="%s"/>',
                self::PAD_RIGHT,
                $y,
                self::color((string) ($colors[$index % count($colors)] ?? self::DEFAULT_COLOR))
            );
            $svg .= self::text(self::PAD_RIGHT + 14.0, $y + 8.5, $caption, 11.5);
        }
        return $svg . '</svg>';
    }

    /**
     * Grouped vertical bars on a zero baseline. A series can colour each bar differently by
     * passing a list of colours instead of a single one.
     *
     * @param list<string> $labels
     * @param list<array{label?:string,values:list<float|int>,color:string|list<string>}> $series
     * @param callable(float):string $format value formatter for the y axis ticks
     */
    public static function bars(array $labels, array $series, string $ariaLabel, callable $format, int $height = 220): string
    {
        $labels = array_values($labels);
        $series = array_values(array_filter(
            $series,
            static fn (mixed $item): bool => is_array($item) && is_array($item['values'] ?? null)
        ));
        $flat = self::flatten($series);
        if ($labels === [] || $flat === []) {
            return '';
        }
        [$min, $max] = self::bounds($flat);
        $legend = count($series) > 1 || trim((string) ($series[0]['label'] ?? '')) !== '';
        $top = $legend ? 28.0 : 12.0;
        $bottom = 26.0;
        $plotW = self::WIDTH - self::PAD_LEFT - self::PAD_RIGHT;
        $plotH = $height - $top - $bottom;
        $y = static fn (float $value): float => $top + $plotH * ($max - $value) / ($max - $min);

        $svg = self::open($height, $ariaLabel);
        $svg .= self::yGrid(self::PAD_LEFT, $plotW, $min, $max, $y, $format);
        if ($legend) {
            $svg .= self::legend($series, self::PAD_LEFT, 9.0);
        }

        $band = $plotW / max(1, count($labels));
        $maxChars = (int) floor(($band - 2.0) / 5.6);
        $groupWidth = min(96.0, $band * 0.72);
        $barWidth = $groupWidth / max(1, count($series));
        $gap = min(2.0, $barWidth * 0.12);
        $zero = $y(0.0);
        foreach ($labels as $index => $label) {
            $bandX = self::PAD_LEFT + $band * $index;
            $groupX = $bandX + ($band - $groupWidth) / 2;
            foreach ($series as $seriesIndex => $item) {
                $value = (float) ($item['values'][$index] ?? 0.0);
                $valueY = $y($value);
                $barHeight = abs($zero - $valueY);
                if ($barHeight < 0.4) {
                    continue;
                }
                $svg .= sprintf(
                    '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="3" fill="%s"/>',
                    $groupX + $seriesIndex * $barWidth + $gap,
                    min($zero, $valueY),
                    max(1.0, $barWidth - 2 * $gap),
                    $barHeight,
                    self::seriesColor($item['color'] ?? self::DEFAULT_COLOR, $index)
                );
            }
            $svg .= self::text(
                $bandX + $band / 2,
                $height - 9.0,
                self::fitLabel((string) $label, $maxChars),
                10.5,
                'text-anchor="middle"'
            );
        }
        return $svg . '</svg>';
    }


    /**
     * Horizontal bars, one row per label: the RUNTS sections breakdown.
     *
     * @param list<string> $labels
     * @param list<array{label?:string,values:list<float|int>,color:string}> $series
     * @param callable(float):string $format value formatter for the x axis ticks
     */
    public static function horizontalBars(array $labels, array $series, string $ariaLabel, callable $format): string
    {
        $labels = array_values($labels);
        $series = array_values(array_filter(
            $series,
            static fn (mixed $item): bool => is_array($item) && is_array($item['values'] ?? null)
        ));
        $flat = self::flatten($series);
        if ($labels === [] || $flat === []) {
            return '';
        }
        [$min, $max] = self::bounds($flat);
        $legend = count($series) > 1;
        $left = 150.0;
        $top = $legend ? 28.0 : 12.0;
        $bottom = 24.0;
        $rowHeight = 24.0;
        $height = (int) ceil($top + $bottom + $rowHeight * count($labels));
        $plotW = self::WIDTH - $left - self::PAD_RIGHT;
        $x = static fn (float $value): float => $left + $plotW * ($value - $min) / ($max - $min);

        $svg = self::open($height, $ariaLabel);
        if ($legend) {
            $svg .= self::legend($series, $left, 9.0);
        }
        $bottomY = $top + $rowHeight * count($labels);
        for ($step = 0; $step <= 4; $step++) {
            $value = $min + ($max - $min) * $step / 4;
            $xPos = $x($value);
            $isZero = abs($value) < 0.000001;
            $svg .= sprintf(
                '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1"/>',
                $xPos,
                $top - 2.0,
                $xPos,
                $bottomY,
                $isZero ? self::AXIS : self::GRID
            );
            $svg .= self::text($xPos, $height - 8.0, (string) $format($value), 10.5, 'text-anchor="middle"');
        }
        $barHeight = min(14.0, ($rowHeight - 6.0) / max(1, count($series)));
        $zero = $x(0.0);
        foreach ($labels as $index => $label) {
            $rowY = $top + $rowHeight * $index;
            $svg .= self::text(
                $left - 8.0,
                $rowY + $rowHeight / 2 + 3.5,
                self::truncate((string) $label, 22),
                10.5,
                'text-anchor="end"'
            );
            foreach ($series as $seriesIndex => $item) {
                $value = (float) ($item['values'][$index] ?? 0.0);
                $valueX = $x($value);
                $barWidth = abs($valueX - $zero);
                if ($barWidth < 0.4) {
                    continue;
                }
                $svg .= sprintf(
                    '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="3" fill="%s"/>',
                    min($zero, $valueX),
                    $rowY + 3.0 + $seriesIndex * ($barHeight + 2.0),
                    $barWidth,
                    $barHeight,
                    self::seriesColor($item['color'] ?? self::DEFAULT_COLOR, $index)
                );
            }
        }
        return $svg . '</svg>';
    }


    /**
     * Line chart with a filled area: the cash position month by month.
     *
     * @param list<string> $labels
     * @param list<float|int> $values
     * @param callable(float):string $format value formatter for the y axis ticks
     */
    public static function line(array $labels, array $values, string $color, string $ariaLabel, callable $format, int $height = 220): string
    {
        $labels = array_values($labels);
        $values = array_map(static fn (mixed $value): float => (float) $value, array_values($values));
        $count = min(count($labels), count($values));
        $labels = array_slice($labels, 0, $count);
        $values = array_slice($values, 0, $count);
        if ($count === 0) {
            return '';
        }
        $min = min($values);
        $max = max($values);
        if (abs($max - $min) < 0.0001) {
            $max += 1.0;
            $min -= 1.0;
        }
        $pad = ($max - $min) * 0.08;
        $min -= $pad;
        $max += $pad;
        $top = 12.0;
        $bottom = 26.0;
        $plotW = self::WIDTH - self::PAD_LEFT - self::PAD_RIGHT;
        $plotH = $height - $top - $bottom;
        $y = static fn (float $value): float => $top + $plotH * ($max - $value) / ($max - $min);
        $stroke = self::color($color);

        $svg = self::open($height, $ariaLabel);
        $svg .= self::yGrid(self::PAD_LEFT, $plotW, $min, $max, $y, $format);
        $xs = [];
        $points = [];
        $stepW = $count > 1 ? $plotW / ($count - 1) : $plotW;
        $maxChars = (int) floor(($stepW - 2.0) / 5.6);
        foreach ($values as $index => $value) {
            $xPos = self::PAD_LEFT + ($count > 1 ? $plotW * $index / ($count - 1) : $plotW / 2);
            $xs[] = $xPos;
            $points[] = sprintf('%.1f,%.1f', $xPos, $y($value));
        }
        $bottomY = $height - $bottom;
        $svg .= sprintf(
            '<path d="M %.1f,%.1f L %s L %.1f,%.1f Z" fill="%s" fill-opacity="0.14"/>',
            $xs[0],
            $bottomY,
            implode(' L ', $points),
            $xs[$count - 1],
            $bottomY,
            $stroke
        );
        $svg .= sprintf(
            '<polyline points="%s" fill="none" stroke="%s" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"/>',
            implode(' ', $points),
            $stroke
        );
        foreach ($values as $index => $value) {
            $dot = explode(',', $points[$index]);
            $svg .= sprintf(
                '<circle cx="%s" cy="%s" r="2.6" fill="%s" stroke="#fff" stroke-width="1"/>',
                $dot[0],
                $dot[1],
                $stroke
            );
            $svg .= self::text(
                $xs[$index],
                $height - 9.0,
                self::fitLabel((string) $labels[$index], $maxChars),
                10.5,
                'text-anchor="middle"'
            );
        }
        return $svg . '</svg>';
    }


    /**
     * @param list<array{label?:string,values:list<float|int>,color?:string|list<string>}> $series
     * @return list<float>
     */
    private static function flatten(array $series): array
    {
        $out = [];
        foreach ($series as $item) {
            foreach (($item['values'] ?? []) as $value) {
                $out[] = (float) $value;
            }
        }
        return $out;
    }

    /**
     * Zero-anchored axis bounds with a minimum span, so a flat series still draws a baseline.
     *
     * @param list<float> $values
     * @return array{0:float,1:float}
     */
    private static function bounds(array $values): array
    {
        $max = max(0.0, max($values));
        $min = min(0.0, min($values));
        if ($max - $min < 0.0001) {
            $max += 1.0;
        }
        return [$min, $max];
    }

    /** Horizontal grid lines and y axis tick labels. */
    private static function yGrid(float $left, float $plotW, float $min, float $max, callable $y, callable $format): string
    {
        $svg = '';
        for ($step = 0; $step <= 4; $step++) {
            $value = $min + ($max - $min) * $step / 4;
            $yPos = (float) $y($value);
            $isZero = abs($value) < 0.000001;
            $svg .= sprintf(
                '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1"/>',
                $left,
                $yPos,
                $left + $plotW,
                $yPos,
                $isZero ? self::AXIS : self::GRID
            );
            $svg .= self::text($left - 8.0, $yPos + 3.5, (string) $format($value), 10.5, 'text-anchor="end"');
        }
        return $svg;
    }

    /**
     * @param list<array{label?:string,color?:string|list<string>}> $series
     */
    private static function legend(array $series, float $x, float $y): string
    {
        $svg = '';
        $cursor = $x;
        foreach ($series as $item) {
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $text = self::truncate($label, 24);
            $svg .= sprintf(
                '<rect x="%.1f" y="%.1f" width="9" height="9" rx="2" fill="%s"/>',
                $cursor,
                $y,
                self::seriesColor($item['color'] ?? self::DEFAULT_COLOR, 0)
            );
            $svg .= self::text($cursor + 14.0, $y + 8.5, $text, 11);
            $cursor += 14.0 + mb_strlen($text) * 6.2 + 18.0;
        }
        return $svg;
    }

    private static function seriesColor(mixed $color, int $index): string
    {
        if (is_array($color)) {
            return self::color((string) ($color[$index % max(1, count($color))] ?? self::DEFAULT_COLOR));
        }
        return self::color((string) $color);
    }

    private static function open(int $height, string $ariaLabel): string
    {
        $width = (int) self::WIDTH;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' ' . $height . '"'
            . ' width="' . $width . '" height="' . $height . '" role="img"'
            . ' aria-label="' . self::escape($ariaLabel) . '"'
            . ' font-family="Segoe UI, Helvetica, Arial, sans-serif" font-size="11" fill="#4a4f55">';
    }

    private static function text(float $x, float $y, string $text, float $size = 11.0, string $attrs = ''): string
    {
        return sprintf(
            '<text x="%.1f" y="%.1f" font-size="%.1f"%s>%s</text>',
            $x,
            $y,
            $size,
            $attrs !== '' ? ' ' . $attrs : '',
            self::escape($text)
        );
    }

    /**
     * Fit a bar label into the band it belongs to: ellipsis when there is room, otherwise the
     * three-letter abbreviation (Gennaio → Gen, September → Sep, Dezember → Dez) keeps it legible.
     */
    private static function fitLabel(string $label, int $maxChars): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $label));
        $length = mb_strlen($clean);
        if ($length <= $maxChars) {
            return $clean;
        }
        if ($maxChars < 8) {
            return mb_substr($clean, 0, 3);
        }
        return self::truncate($clean, $maxChars);
    }

    private static function truncate(string $text, int $max): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($clean) > $max ? mb_substr($clean, 0, $max - 1) . '…' : $clean;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function color(string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $color) === 1 ? $color : self::DEFAULT_COLOR;
    }
}


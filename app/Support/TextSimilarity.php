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
 * Deterministic text matching shared by the cash book suggestions (similar movements) and by the
 * forecast/movement pairing: same tokens, same score, same counterparty key everywhere, so two
 * screens never disagree on what “looks alike”.
 */
final class TextSimilarity
{
    /** Minimum score for a suggestion to be proposed (never applied automatically). */
    public const THRESHOLD = 0.45;

    /** Words that carry no meaning for the comparison (articles, prepositions, payment words). */
    private const STOPWORDS = [
        'il', 'lo', 'la', 'i', 'gli', 'le', 'un', 'uno', 'una', 'di', 'del', 'dello', 'della', 'dei', 'degli',
        'delle', 'da', 'dal', 'dalla', 'in', 'nel', 'nella', 'per', 'con', 'su', 'al', 'alla', 'ai', 'e', 'ed',
        'the', 'and', 'for', 'with', 'of', 'to', 'der', 'die', 'das', 'und', 'fur', 'von', 'mit', 'im', 'den',
        'dem', 'des', 'ein', 'eine', 'eur', 'euro', 'pagamento', 'payment', 'zahlung',
    ];

    /** Lowercase, whitespace collapsed: the name as a person would compare it. */
    public static function partyName(string $name): string
    {
        $name = preg_replace('/\s+/u', ' ', trim($name)) ?? '';

        return mb_strtolower($name);
    }

    /** Accent-free, punctuation-free key of a counterparty (two spellings of the same body match). */
    public static function counterpartyKey(string $name): string
    {
        $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
        if ($name === '') {
            return '';
        }
        if (function_exists('iconv')) {
            $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
            if (is_string($trans) && $trans !== '') {
                $name = $trans;
            }
        }
        $name = (string) (preg_replace('/[^a-z0-9]+/', ' ', $name) ?? $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    /**
     * Description keywords: lowercase, no accents, no stop words, no duplicates.
     *
     * @return list<string>
     */
    public static function tokens(string $text): array
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return [];
        }
        if (function_exists('iconv')) {
            $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($trans) && $trans !== '') {
                $text = $trans;
            }
        }
        $text = (string) (preg_replace('/[^a-z0-9]+/', ' ', $text) ?? $text);
        $tokens = [];
        foreach (explode(' ', $text) as $token) {
            $token = trim($token);
            if (mb_strlen($token) < 3 || in_array($token, self::STOPWORDS, true)) {
                continue;
            }
            $tokens[$token] = true;
        }

        return array_keys($tokens);
    }

    /**
     * Sørensen–Dice similarity between two sets of words, with containment bonus.
     *
     * @param list<string> $a
     * @param list<string> $b
     */
    public static function score(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $shared = count(array_intersect($a, $b));
        if ($shared === 0) {
            return 0.0;
        }
        $dice = (2 * $shared) / (count($a) + count($b));
        $joinedA = implode(' ', $a);
        $joinedB = implode(' ', $b);
        if (str_contains($joinedA, $joinedB) || str_contains($joinedB, $joinedA)) {
            $dice = min(1.0, $dice + 0.15);
        }

        return min(1.0, $dice);
    }
}

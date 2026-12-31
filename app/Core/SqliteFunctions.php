<?php

declare(strict_types=1);

namespace Socly\Core;

use PDO;

/**
 * MySQL function shim for the SQLite (stand-alone/desktop) driver.
 *
 * Socly's SQL is written against MariaDB/MySQL: the hosted edition is the source of truth.
 * Instead of rewriting ~110 function occurrences into a second dialect (two versions of the
 * same query to keep in sync), the SQLite connection registers the handful of MySQL functions
 * the code actually calls. Semantics follow the MySQL manual for the cases used in the app;
 * syntax-level differences (INTERVAL arithmetic, ON DUPLICATE KEY, GROUP_CONCAT … ORDER BY)
 * cannot be shimmed and are handled at the call site with `Socly\Support\Sql`.
 *
 * Nothing here affects the MySQL/MariaDB driver: registering is explicit in
 * Database::connectSqlite().
 */
final class SqliteFunctions
{
    public static function register(PDO $pdo): void
    {
        $det = PDO::SQLITE_DETERMINISTIC;

        // Clock: MySQL NOW()/CURDATE() use the server timezone, PHP date() the app timezone.
        $pdo->sqliteCreateFunction('NOW', static fn (): string => date('Y-m-d H:i:s'), 0);
        $pdo->sqliteCreateFunction('CURDATE', static fn (): string => date('Y-m-d'), 0);
        $pdo->sqliteCreateFunction('CURTIME', static fn (): string => date('H:i:s'), 0);

        $pdo->sqliteCreateFunction('YEAR', static fn ($v) => self::datePart($v, 0, 4), 1, $det);
        $pdo->sqliteCreateFunction('MONTH', static fn ($v) => self::datePart($v, 5, 2), 1, $det);
        $pdo->sqliteCreateFunction('DAY', static fn ($v) => self::datePart($v, 8, 2), 1, $det);
        $pdo->sqliteCreateFunction('DAYOFMONTH', static fn ($v) => self::datePart($v, 8, 2), 1, $det);
        $pdo->sqliteCreateFunction('DAYOFWEEK', static fn ($v) => self::dayOfWeek($v), 1, $det);
        $pdo->sqliteCreateFunction('WEEKDAY', static fn ($v) => self::weekDay($v), 1, $det);
        $pdo->sqliteCreateFunction('DATE_FORMAT', static fn ($v, $fmt) => self::dateFormat($v, $fmt), 2, $det);

        $pdo->sqliteCreateFunction('CONCAT', static fn (...$args) => self::concat($args), -1, $det);
        $pdo->sqliteCreateFunction('CONCAT_WS', static fn ($sep, ...$args) => self::concatWs($sep, $args), -1, $det);
        $pdo->sqliteCreateFunction('IF', static fn ($cond, $then, $else) => self::truthy($cond) ? $then : $else, 3, $det);
        $pdo->sqliteCreateFunction('FIELD', static fn ($needle, ...$haystack) => self::field($needle, $haystack), -1, $det);
        $pdo->sqliteCreateFunction('GREATEST', static fn (...$args) => self::minMax($args, true), -1, $det);
        $pdo->sqliteCreateFunction('LEAST', static fn (...$args) => self::minMax($args, false), -1, $det);

        $pdo->sqliteCreateFunction('LPAD', static fn ($s, $len, $pad) => self::pad($s, $len, $pad, true), 3, $det);
        $pdo->sqliteCreateFunction('RPAD', static fn ($s, $len, $pad) => self::pad($s, $len, $pad, false), 3, $det);
        $pdo->sqliteCreateFunction('SUBSTRING_INDEX', static fn ($s, $delim, $count) => self::substringIndex($s, $delim, $count), 3, $det);

        // Both are variadic in MySQL (UNIX_TIMESTAMP() / FROM_UNIXTIME(ts) or (ts, fmt)).
        $pdo->sqliteCreateFunction('UNIX_TIMESTAMP', static fn (...$args) => self::unixTimestamp($args[0] ?? null), -1, $det);
        $pdo->sqliteCreateFunction('FROM_UNIXTIME', static fn (...$args) => self::fromUnixtime($args[0] ?? null, $args[1] ?? null), -1, $det);
    }

    private static function asDate($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : $text;
    }

    /** Y/M/D by prefix, like MySQL on ISO dates (useful on DATETIME text columns). */
    private static function datePart($value, int $offset, int $length): ?int
    {
        $text = self::asDate($value);
        if ($text === null) {
            return null;
        }
        $part = substr($text, $offset, $length);
        return ctype_digit($part) ? (int) $part : 0;
    }

    private static function dayOfWeek($value): ?int
    {
        $text = self::asDate($value);
        if ($text === null) {
            return null;
        }
        $ts = strtotime($text);
        // MySQL: 1 = Sunday … 7 = Saturday; PHP 'w': 0 = Sunday.
        return $ts === false ? null : ((int) date('w', $ts)) + 1;
    }

    private static function weekDay($value): ?int
    {
        $text = self::asDate($value);
        if ($text === null) {
            return null;
        }
        $ts = strtotime($text);
        // MySQL WEEKDAY(): 0 = Monday … 6 = Sunday; PHP 'w': 0 = Sunday.
        return $ts === false ? null : (((int) date('w', $ts)) + 6) % 7;
    }

    private static function dateFormat($value, $format): ?string
    {
        $text = self::asDate($value);
        if ($text === null) {
            return null;
        }
        $ts = strtotime($text);
        if ($ts === false) {
            return null;
        }
        return date(self::phpDateFormat((string) $format), $ts);
    }

    /** MySQL %-specifiers → PHP date() letters, for the subset the app uses. */
    private static function phpDateFormat(string $format): string
    {
        $map = [
            'a' => 'D', 'b' => 'M', 'c' => 'n', 'D' => 'jS', 'd' => 'd', 'e' => 'j',
            'H' => 'H', 'h' => 'h', 'I' => 'h', 'i' => 'i', 'k' => 'G', 'l' => 'g',
            'M' => 'F', 'm' => 'm', 'p' => 'A', 'S' => 's', 's' => 's', 'T' => 'H:i:s',
            'U' => 'W', 'u' => 'W', 'V' => 'W', 'v' => 'W', 'W' => 'l', 'w' => 'w',
            'X' => 'Y', 'x' => 'Y', 'Y' => 'Y', 'y' => 'y', 'j' => 'z',
        ];
        $out = '';
        $len = strlen($format);
        for ($i = 0; $i < $len; $i++) {
            $ch = $format[$i];
            if ($ch !== '%' || $i === $len - 1) {
                $out .= $ch;
                continue;
            }
            $spec = $format[++$i];
            if ($spec === '%') {
                $out .= '%';
                continue;
            }
            $out .= $map[$spec] ?? $spec;
        }
        return $out;
    }

    /** MySQL truthiness: NULL, 0, 0.0 and '' are false, everything else true. */
    private static function truthy($value): bool
    {
        if ($value === null) {
            return false;
        }
        if (is_string($value)) {
            return $value !== '' && $value !== '0';
        }
        return (bool) $value;
    }

    /**
     * @param list<mixed> $args
     */
    private static function concat(array $args): ?string
    {
        $out = '';
        foreach ($args as $arg) {
            if ($arg === null) {
                return null; // MySQL CONCAT() is NULL when any argument is NULL
            }
            $out .= (string) $arg;
        }
        return $out;
    }

    /**
     * @param list<mixed> $args
     */
    private static function concatWs($separator, array $args): ?string
    {
        if ($separator === null) {
            return null;
        }
        $parts = [];
        foreach ($args as $arg) {
            if ($arg !== null) {
                $parts[] = (string) $arg;
            }
        }
        return implode((string) $separator, $parts);
    }

    /**
     * @param list<mixed> $haystack
     */
    private static function field($needle, array $haystack): int
    {
        if ($needle === null) {
            return 0;
        }
        foreach ($haystack as $index => $candidate) {
            if ($candidate === null) {
                continue;
            }
            $numeric = is_numeric($needle) && is_numeric($candidate);
            if ($numeric ? ((float) $needle === (float) $candidate) : ((string) $needle === (string) $candidate)) {
                return $index + 1;
            }
        }
        return 0;
    }

    /**
     * @param list<mixed> $args
     */
    private static function minMax(array $args, bool $greatest)
    {
        if ($args === []) {
            return null;
        }
        foreach ($args as $arg) {
            if ($arg === null) {
                return null; // MySQL GREATEST()/LEAST() return NULL when any argument is NULL
            }
        }
        $best = array_shift($args);
        foreach ($args as $arg) {
            $numeric = is_numeric($best) && is_numeric($arg);
            $cmp = $numeric ? ((float) $best <=> (float) $arg) : ((string) $best <=> (string) $arg);
            if ($greatest ? $cmp < 0 : $cmp > 0) {
                $best = $arg;
            }
        }
        return $best;
    }

    private static function pad($value, $length, $pad, bool $left): ?string
    {
        if ($value === null || $length === null) {
            return null;
        }
        $text = (string) $value;
        $target = (int) $length;
        if ($target <= 0) {
            return '';
        }
        $filler = (string) ($pad ?? ' ');
        if ($filler === '') {
            $filler = ' ';
        }
        $missing = $target - mb_strlen($text);
        if ($missing <= 0) {
            return mb_substr($text, 0, $target);
        }
        $repeat = str_repeat($filler, (int) ceil($missing / max(1, mb_strlen($filler))));
        $filler = mb_substr($repeat, 0, $missing);
        return $left ? $filler . $text : $text . $filler;
    }

    private static function substringIndex($value, $delimiter, $count): ?string
    {
        if ($value === null || $delimiter === null || $count === null) {
            return null;
        }
        $text = (string) $value;
        $delim = (string) $delimiter;
        $count = (int) $count;
        if ($delim === '' || $count === 0) {
            return '';
        }
        $parts = explode($delim, $text);
        $parts = $count > 0 ? array_slice($parts, 0, $count) : array_slice($parts, $count);
        return implode($delim, $parts);
    }

    private static function unixTimestamp($value = null): ?int
    {
        if ($value === null) {
            return time();
        }
        if (is_numeric($value)) {
            return (int) $value;
        }
        $ts = strtotime((string) $value);
        return $ts === false ? null : $ts;
    }

    private static function fromUnixtime($timestamp, $format = null): ?string
    {
        if ($timestamp === null || !is_numeric($timestamp)) {
            return null;
        }
        $ts = (int) $timestamp;
        if ($format === null) {
            return date('Y-m-d H:i:s', $ts);
        }
        return date(self::phpDateFormat((string) $format), $ts);
    }
}

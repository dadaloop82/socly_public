<?php

declare(strict_types=1);

namespace Socly\Support;

/**
 * Driver-aware SQL fragments for the few constructs that cannot be shimmed.
 *
 * Most MySQL functions (NOW, CURDATE, YEAR, DATE_FORMAT, CONCAT_WS, IF, FIELD, …) are
 * registered on the SQLite connection by `Socly\Core\SqliteFunctions`, so those queries keep a
 * single text for both drivers. What is left are *syntax* differences: keyword positions
 * (INSERT IGNORE), argument syntax (GROUP_CONCAT … ORDER BY) and upsert clauses. INTERVAL
 * arithmetic is not shimmed either: the bound value is computed in PHP and bound (which also
 * keeps the date column index usable).
 */
final class Sql
{
    public static function isSqlite(): bool
    {
        try {
            $driver = (string) config('db.driver', 'mysql');
        } catch (\Throwable) {
            return false;
        }
        return strtolower(trim($driver)) === 'sqlite';
    }

    /** `INSERT IGNORE INTO …` on MySQL, `INSERT OR IGNORE INTO …` on SQLite. */
    public static function insertIgnore(): string
    {
        return self::isSqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
    }

    /**
     * Ordered aggregate of a column: SQLite has no `GROUP_CONCAT(x ORDER BY y)` before 3.44.
     */
    public static function groupConcat(string $expr, string $orderBy): string
    {
        return self::isSqlite()
            ? 'GROUP_CONCAT(' . $expr . ')'
            : 'GROUP_CONCAT(' . $expr . ' ORDER BY ' . $orderBy . ')';
    }
}

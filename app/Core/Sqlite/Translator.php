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

namespace Socly\Core\Sqlite;

/**
 * MySQL → SQLite schema/DML translator (shared).
 *
 * Same code the mirror generator uses: the desktop build needs it at runtime for the SQL of
 * drop-in plugins (`Migrator::runPluginSql`), which is written against MariaDB/MySQL.
 * The namespaced functions below are the implementation; `Translator::translate()` is the
 * entry point. Regenerate the mirror with tools/sqlite/translate-migrations.php.
 */

const UPSERT_TARGETS = [
    '005_association_people.sql' => ['key'],
    '022_association_roles_extended.sql' => ['key'],
    '049_addons_manage_permission.sql' => ['key'],
    '067_treasury_account_openings.sql' => ['account'],
];

/**
 * Columns that are unique + looked up by value and rely on MySQL's case-insensitive collation.
 *
 * SQLite compares TEXT byte-wise by default, so `UNIQUE` and `=` would start rejecting
 * `Admin@x.it` when `admin@x.it` exists (MySQL accepts it). `COLLATE NOCASE` gives the same
 * behaviour for those four columns only.
 *
 * @var array<string, list<string>>
 */
const NOCASE_COLUMNS = [
    'users' => ['email'],
    'password_resets' => ['email'],
    'members' => ['member_number'],
    'membership_cards' => ['card_number'],
];

/**
 * Statements that cannot be derived mechanically (hand-written SQLite equivalent).
 *
 * @var array<string, string>
 */
const FILE_OVERRIDES = [
    // MySQL: UPDATE … LEFT JOIN (…) a ON … SET m.updated_at = … with a @user variable.
    '051_restore_updated_at_after_runts_remap.sql' => <<<'SQL'
UPDATE treasury_movements
SET updated_at = COALESCE(
        (SELECT MAX(a.created_at) FROM audit_logs a WHERE a.entity_type = 'treasury' AND a.entity_id = treasury_movements.id),
        created_at
    )
WHERE updated_at IS NOT NULL
  AND updated_at >= datetime(
        (SELECT ran_at FROM migrations WHERE migration = '050_runts_official_model_lines.sql' LIMIT 1),
        '-10 minutes'
      )
  AND updated_at > COALESCE(
        (SELECT MAX(a.created_at) FROM audit_logs a WHERE a.entity_type = 'treasury' AND a.entity_id = treasury_movements.id),
        created_at
      )
SQL,
];

/**
 * Translate one MySQL migration file into SQLite statements.
 *
 * @return array{statements:list<string>,notes:list<string>,errors:list<string>}
 */
function translateMigration(string $file, string $sql): array
{
    if (isset(FILE_OVERRIDES[$file])) {
        return [
            'statements' => [trim(FILE_OVERRIDES[$file])],
            'notes' => ['hand-written SQLite equivalent (see tools/sqlite/translate-migrations.php)'],
            'errors' => [],
        ];
    }

    $out = ['statements' => [], 'notes' => [], 'errors' => []];

    foreach (splitStatements(stripComments($sql)) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }

        // `SET @s := IF(@c = 0, '<statement>', 'SELECT 1');` — the guarded statement.
        if (preg_match('/^SET\s+@\w+\s*:?=\s*IF\s*\(/is', $stmt)) {
            $args = splitTopLevel(innerOfCall($stmt), ',');
            if (count($args) < 3) {
                $out['errors'][] = 'unreadable guard: ' . oneLine($stmt);
                continue;
            }
            $payload = unquote($args[1]);
            if (strcasecmp(trim($payload), 'SELECT 1') === 0) {
                continue;
            }
            foreach (translateStatement($payload, $file, $out) as $inner) {
                $out['statements'][] = $inner;
            }
            continue;
        }
        if (preg_match('/^(PREPARE|EXECUTE|DEALLOCATE)\b/i', $stmt)) {
            continue;
        }
        // Any other `SET @var := …` only feeds a guard or a variable used by an overridden file.
        if (preg_match('/^SET\s+@\w+\s*:?=\s*/i', $stmt)) {
            continue;
        }
        if (preg_match('/^SELECT\s+1$/i', $stmt)) {
            continue;
        }
        $translated = translateStatement($stmt, $file, $out);
        foreach ($translated as $one) {
            $out['statements'][] = $one;
        }
    }

    return $out;
}

// ---------------------------------------------------------------------------------------------
// Parsing helpers
// ---------------------------------------------------------------------------------------------

function oneLine(string $s, int $max = 160): string
{
    $s = trim((string) preg_replace('/\s+/', ' ', $s));
    return strlen($s) > $max ? substr($s, 0, $max) . '…' : $s;
}

function stripComments(string $sql): string
{
    $sql = (string) preg_replace('/\/\*.*?\*\//s', ' ', $sql);
    return (string) preg_replace('/^\s*--.*$/m', '', $sql);
}

/** @return list<string> */
function splitStatements(string $sql): array
{
    return splitTopLevel($sql, ';');
}

/** Split on a delimiter at paren depth 0, respecting quoted literals. @return list<string> */
function splitTopLevel(string $s, string $delimiter): array
{
    $parts = [];
    $buf = '';
    $depth = 0;
    $quote = null;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $c = $s[$i];
        if ($quote !== null) {
            $buf .= $c;
            if ($c === '\\' && $quote !== '`' && $i + 1 < $len) {
                $buf .= $s[++$i];
                continue;
            }
            if ($c === $quote) {
                if ($quote === "'" && $i + 1 < $len && $s[$i + 1] === "'") {
                    $buf .= $s[++$i];
                    continue;
                }
                $quote = null;
            }
            continue;
        }
        if ($c === "'" || $c === '"' || $c === '`') {
            $quote = $c;
            $buf .= $c;
            continue;
        }
        if ($c === '(') {
            $depth++;
        } elseif ($c === ')') {
            $depth--;
        } elseif ($c === $delimiter && $depth === 0) {
            // `CREATE TRIGGER … BEGIN … ; … END;` is one statement: split only after END.
            if (
                $delimiter === ';'
                && preg_match('/^\s*CREATE\s+(?:TEMP\s+|TEMPORARY\s+)?TRIGGER\b/i', $buf) === 1
                && preg_match('/\bEND\s*$/', $buf) !== 1
            ) {
                $buf .= $c;
                continue;
            }
            if (trim($buf) !== '') {
                $parts[] = trim($buf);
            }
            $buf = '';
            continue;
        }
        $buf .= $c;
    }
    if (trim($buf) !== '') {
        $parts[] = trim($buf);
    }
    return $parts;
}

/** Content between the outer parentheses of `FN(...)`. */
function innerOfCall(string $expr): string
{
    $start = strpos($expr, '(');
    $end = strrpos($expr, ')');
    return ($start === false || $end === false) ? '' : substr($expr, $start + 1, $end - $start - 1);
}

function unquote(string $s): string
{
    $s = trim($s);
    if (strlen($s) >= 2 && $s[0] === "'" && $s[strlen($s) - 1] === "'") {
        $s = substr($s, 1, -1);
    }
    return str_replace(["''", "\\'", '\\\\'], ["'", "'", '\\'], $s);
}

/** Read a quoted literal starting at $i. @return array{0:string,1:int} */
function readQuoted(string $sql, int $i): array
{
    $quote = $sql[$i];
    $len = strlen($sql);
    $chunk = $quote;
    for ($i++; $i < $len; $i++) {
        $c = $sql[$i];
        $chunk .= $c;
        if ($c === '\\' && $i + 1 < $len) {
            $chunk .= $sql[++$i];
            continue;
        }
        if ($c === $quote) {
            if ($quote === "'" && $i + 1 < $len && $sql[$i + 1] === "'") {
                $chunk .= $sql[++$i];
                continue;
            }
            return [$chunk, $i + 1];
        }
    }
    return [$chunk, $i];
}

// ---------------------------------------------------------------------------------------------
// Column types and DDL helpers
// ---------------------------------------------------------------------------------------------

function translateColumnDef(string $def): string
{
    $d = trim((string) preg_replace('/\s+/', ' ', $def));

    $d = (string) preg_replace('/\bCHARACTER\s+SET\s+\w+/i', '', $d);
    $d = (string) preg_replace('/\bCOLLATE\s+\w+/i', '', $d);
    $d = (string) preg_replace("/\\bCOMMENT\\s+'(?:[^'\\\\\\\\]|''|\\\\.)*'/i", '', $d);
    $d = (string) preg_replace('/\bON\s+UPDATE\s+CURRENT_TIMESTAMP(?:\s*\(\s*\d*\s*\))?/i', '', $d);

    // `id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY` -> INTEGER PRIMARY KEY AUTOINCREMENT
    $d = (string) preg_replace(
        '/^(`?\w+`?)\s+(?:TINYINT|SMALLINT|MEDIUMINT|BIGINT|INT|INTEGER)(?:\s*\(\s*\d+\s*\))?\s*(?:UNSIGNED\s*)?(?:NOT\s+NULL\s*)?AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i',
        '$1 INTEGER PRIMARY KEY AUTOINCREMENT',
        $d
    );

    $d = (string) preg_replace('/\bAUTO_INCREMENT\b/i', '', $d);
    $d = (string) preg_replace('/\bUNSIGNED\b/i', '', $d);
    $d = (string) preg_replace('/\b(?:TINYINT|SMALLINT|MEDIUMINT|BIGINT|INT)\b(?:\s*\(\s*\d+\s*\))?/i', 'INTEGER', $d);
    $d = (string) preg_replace('/\bENUM\s*\([^)]*\)/i', 'TEXT', $d);
    $d = (string) preg_replace('/\b(?:LONGTEXT|MEDIUMTEXT|TINYTEXT|JSON)\b/i', 'TEXT', $d);
    $d = (string) preg_replace('/\b(?:DATETIME|TIMESTAMP|DATE)\b/i', 'TEXT', $d);
    $d = (string) preg_replace('/\b(?:DOUBLE|FLOAT)\b/i', 'REAL', $d);
    $d = (string) preg_replace('/\bVARBINARY\s*\(\s*\d+\s*\)/i', 'TEXT', $d);

    return trim((string) preg_replace('/\s+/', ' ', $d));
}

/** Remove MySQL index prefix lengths: `value(64)` -> `value`. */
function stripPrefixLengths(string $cols): string
{
    return (string) preg_replace('/(`?\w+`?)\s*\(\s*\d+\s*\)/', '$1', $cols);
}

/** Strip `AFTER col` / `FIRST` from an ADD COLUMN definition. */
function stripPosition(string $def): string
{
    return (string) preg_replace('/\s+(?:AFTER\s+`?\w+`?|FIRST)\s*$/i', '', trim($def));
}

// ---------------------------------------------------------------------------------------------
// MySQL-only functions -> SQLite
// ---------------------------------------------------------------------------------------------

/** Read a balanced `( … )` block starting at $open. @return array{0:string,1:int} body + close index */
function readBalanced(string $sql, int $open): array
{
    $len = strlen($sql);
    $depth = 0;
    $body = '';
    for ($i = $open; $i < $len; $i++) {
        $c = $sql[$i];
        if ($c === "'" || $c === '"' || $c === '`') {
            [$chunk, $i] = readQuoted($sql, $i);
            $body .= $chunk;
            $i--;
            continue;
        }
        if ($c === '(') {
            $depth++;
            if ($depth === 1) {
                continue;
            }
        } elseif ($c === ')') {
            $depth--;
            if ($depth === 0) {
                return [$body, $i];
            }
        }
        $body .= $c;
    }
    return [$body, $len - 1];
}

/**
 * Rewrite MySQL-only scalar functions. Nested calls are handled by rewriting the arguments
 * first; anything not in the map is copied verbatim.
 */
function rewriteFunctions(string $sql): string
{
    $out = '';
    $len = strlen($sql);
    $i = 0;
    while ($i < $len) {
        $c = $sql[$i];
        if ($c === "'" || $c === '"' || $c === '`') {
            [$chunk, $i] = readQuoted($sql, $i);
            $out .= $chunk;
            continue;
        }
        if (preg_match('/\G([A-Za-z_]\w*)\(/', $sql, $m, 0, $i) === 1) {
            $open = $i + strlen($m[0]) - 1;
            [$body, $close] = readBalanced($sql, $open);
            $args = array_map(
                static fn (string $a): string => trim(rewriteFunctions($a)),
                splitTopLevel($body, ',')
            );
            $replacement = mapFunction(strtoupper($m[1]), $args);
            $out .= $replacement ?? ($m[1] . '(' . implode(', ', $args) . ')');
            $i = $close + 1;
            continue;
        }
        $out .= $c;
        $i++;
    }
    return $out;
}

/** @param list<string> $args */
function mapFunction(string $name, array $args): ?string
{
    switch ($name) {
        case 'NOW':
            return 'CURRENT_TIMESTAMP';
        case 'CURDATE':
        case 'CURRENT_DATE':
            return 'CURRENT_DATE';
        case 'YEAR':
            return isset($args[0]) ? "CAST(strftime('%Y', {$args[0]}) AS INTEGER)" : null;
        case 'MONTH':
            return isset($args[0]) ? "CAST(strftime('%m', {$args[0]}) AS INTEGER)" : null;
        case 'DAY':
        case 'DAYOFMONTH':
            return isset($args[0]) ? "CAST(strftime('%d', {$args[0]}) AS INTEGER)" : null;
        case 'CONCAT':
            return count($args) > 0 ? '(' . implode(' || ', $args) . ')' : null;
        case 'CONCAT_WS':
            return count($args) > 1
                ? '(' . implode(' || ' . $args[0] . ' || ', array_slice($args, 1)) . ')'
                : null;
        case 'SUBSTRING':
        case 'SUBSTR':
            return 'substr(' . implode(', ', $args) . ')';
        case 'LEFT':
            return count($args) === 2 ? "substr({$args[0]}, 1, {$args[1]})" : null;
        case 'RIGHT':
            return count($args) === 2 ? "substr({$args[0]}, -{$args[1]})" : null;
        case 'LPAD':
            if (count($args) !== 3 || preg_match('/^\d+$/', $args[1]) !== 1) {
                return null;
            }
            $pad = unquote($args[2]);
            if (strlen($pad) !== 1) {
                return null;
            }
            $width = (int) $args[1];
            return "substr('" . str_repeat($pad, $width) . "' || CAST({$args[0]} AS TEXT), -{$width})";
        case 'IF':
            return count($args) === 3 ? "CASE WHEN {$args[0]} THEN {$args[1]} ELSE {$args[2]} END" : null;
    }
    return null;
}

/** Index of a keyword at paren depth 0 outside literals, or null. */
function findTopLevelKeyword(string $sql, string $keyword): ?int
{
    $len = strlen($sql);
    $depth = 0;
    $kw = strtolower($keyword);
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if ($c === "'" || $c === '"' || $c === '`') {
            [, $i] = readQuoted($sql, $i);
            $i--;
            continue;
        }
        if ($c === '(') {
            $depth++;
            continue;
        }
        if ($c === ')') {
            $depth--;
            continue;
        }
        if ($depth === 0 && strncasecmp(substr($sql, $i, strlen($kw)), $kw, strlen($kw)) === 0) {
            $before = $i === 0 ? '' : $sql[$i - 1];
            $after = $sql[$i + strlen($kw)] ?? '';
            if (preg_match('/[\w`]/', $before) !== 1 && preg_match('/[\w`]/', $after) !== 1) {
                return $i;
            }
        }
    }
    return null;
}

/** MySQL-only DML pieces: `BINARY x`, `UPDATE t AS a SET a.col = …`, `INSERT IGNORE`. */
function translateDml(string $sql): string
{
    $sql = rewriteFunctions($sql);

    // SQLite compares TEXT byte-wise already: the MySQL `BINARY` prefix has no equivalent.
    $sql = (string) preg_replace('/\bBINARY\s+(?=[A-Za-z_`(])/i', '', $sql);

    // `UPDATE t AS a SET a.col = …` — SQLite accepts the alias but not a qualified target column.
    if (preg_match('/^\s*UPDATE\s+`?\w+`?(?:\s+AS)?\s+`?(\w+)`?\s+SET\s/is', $sql, $m) === 1) {
        $alias = $m[1];
        $head = substr($sql, 0, strlen($m[0]));
        $tail = substr($sql, strlen($m[0]));
        $wherePos = findTopLevelKeyword($tail, 'WHERE');
        $setPart = $wherePos === null ? $tail : substr($tail, 0, $wherePos);
        $rest = $wherePos === null ? '' : substr($tail, $wherePos);
        $setPart = (string) preg_replace('/(?<![\w.`])' . preg_quote($alias, '/') . '\.(?=\w)/i', '', $setPart);
        $sql = $head . $setPart . $rest;
    }

    return (string) preg_replace('/^(\s*)INSERT\s+IGNORE\s+INTO/i', '$1INSERT OR IGNORE INTO', $sql);
}

// ---------------------------------------------------------------------------------------------
// DDL translation
// ---------------------------------------------------------------------------------------------

/**
 * @return array{sql:?string,indexes:list<array{name:string,table:string,unique:bool,cols:string}>,notes:list<string>}
 */
function translateCreateTable(string $s): array
{
    if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s*\(/i', $s, $m) !== 1) {
        return ['sql' => null, 'indexes' => [], 'notes' => []];
    }
    $table = $m[1];
    $open = (int) strpos($s, '(');
    [$body] = readBalanced($s, $open);
    $cols = [];
    $indexes = [];
    $notes = [];
    foreach (splitTopLevel($body, ',') as $item) {
        $it = trim($item);
        if ($it === '') {
            continue;
        }
        if (preg_match('/^FULLTEXT\s+(?:KEY|INDEX)\s+`?(\w+)`?/i', $it, $ft) === 1) {
            $notes[] = "skipped FULLTEXT index {$ft[1]} on {$table} (search falls back to LIKE)";
            continue;
        }
        if (preg_match('/^(UNIQUE\s+)?(?:KEY|INDEX)\s+`?(\w+)`?\s*\((.+)\)$/is', $it, $mm) === 1) {
            $indexes[] = [
                'name' => $mm[2],
                'table' => $table,
                'unique' => trim($mm[1]) !== '',
                'cols' => $mm[3],
            ];
            continue;
        }
        if (preg_match('/^(?:PRIMARY\s+KEY|(?:CONSTRAINT\s+`?\w+`?\s+)?FOREIGN\s+KEY)\b/i', $it) === 1) {
            $cols[] = $it;
            continue;
        }
        $def = translateColumnDef($it);
        $colName = strtolower(trim((string) strtok($def, ' '), '`'));
        if (in_array($colName, array_map('strtolower', NOCASE_COLUMNS[$table] ?? []), true)) {
            $def .= ' COLLATE NOCASE';
        }
        $cols[] = $def;
    }

    return [
        'sql' => "CREATE TABLE IF NOT EXISTS `{$table}` (\n    " . implode(",\n    ", $cols) . "\n)",
        'indexes' => $indexes,
        'notes' => $notes,
    ];
}

function createIndexSql(string $name, string $table, string $cols, bool $unique): string
{
    return 'CREATE ' . ($unique ? 'UNIQUE ' : '') . "INDEX IF NOT EXISTS `{$name}` ON `{$table}` ("
        . stripPrefixLengths($cols) . ')';
}

/**
 * @param array{statements:list<string>,notes:list<string>,errors:list<string>} $out
 * @return list<string>
 */
function translateAlter(string $table, string $rest, array &$out): array
{
    $stmts = [];
    foreach (splitTopLevel($rest, ',') as $clause) {
        $c = trim($clause);
        if ($c === '') {
            continue;
        }
        if (preg_match('/^ADD\s+COLUMN\s+(.+)$/is', $c, $m) === 1) {
            $stmts[] = "ALTER TABLE `{$table}` ADD COLUMN " . translateColumnDef(stripPosition($m[1]));
            continue;
        }
        if (preg_match('/^ADD\s+FULLTEXT\b/i', $c) === 1) {
            $out['notes'][] = "skipped FULLTEXT index on {$table} (search falls back to LIKE)";
            continue;
        }
        if (preg_match('/^ADD\s+(UNIQUE\s+)?(?:INDEX|KEY)\s+`?(\w+)`?\s*\((.+)\)\s*$/is', $c, $m) === 1) {
            $stmts[] = createIndexSql($m[2], $table, $m[3], trim($m[1]) !== '');
            continue;
        }
        // ADD CONSTRAINT … FOREIGN KEY (col) REFERENCES parent(pcol) ON DELETE SET NULL
        if (preg_match(
            '/^ADD\s+(?:CONSTRAINT\s+`?(\w+)`?\s+)?FOREIGN\s+KEY\s*\(\s*`?(\w+)`?\s*\)\s+REFERENCES\s+`?(\w+)`?\s*\(\s*`?(\w+)`?\s*\)\s*(.*)$/is',
            $c,
            $m
        ) === 1) {
            if (strcasecmp(trim($m[5]), 'ON DELETE SET NULL') !== 0) {
                $out['errors'][] = 'foreign key with an action other than ON DELETE SET NULL: ' . oneLine($c);
                continue;
            }
            $name = $m[1] !== '' ? $m[1] : 'fk_' . $table . '_' . $m[2];
            $stmts[] = "CREATE TRIGGER IF NOT EXISTS `trg_{$name}` AFTER DELETE ON `{$m[3]}`\nBEGIN\n"
                . "    UPDATE `{$table}` SET `{$m[2]}` = NULL WHERE `{$m[2]}` = OLD.`{$m[4]}`;\nEND";
            $out['notes'][] = "foreign key {$name} ({$table}.{$m[2]} -> {$m[3]}.{$m[4]}) replaced by an AFTER DELETE trigger";
            continue;
        }
        if (preg_match('/^MODIFY\s+(?:COLUMN\s+)?(.+)$/is', $c, $m) === 1) {
            $out['notes'][] = "skipped MODIFY on {$table} (" . oneLine($m[1], 60) . '): TEXT affinity, no-op';
            continue;
        }
        if (preg_match('/^CHANGE\s+(?:COLUMN\s+)?`?(\w+)`?\s+(.+)$/is', $c, $m) === 1) {
            $newDef = translateColumnDef(stripPosition($m[2]));
            $newName = trim((string) strtok($newDef, ' '), '`');
            if (strcasecmp($newName, $m[1]) === 0) {
                $out['notes'][] = "skipped CHANGE on {$table}.{$m[1]} (same name, no-op)";
                continue;
            }
            $stmts[] = "ALTER TABLE `{$table}` RENAME COLUMN `{$m[1]}` TO `{$newName}`";
            continue;
        }
        if (preg_match('/^DROP\s+(?:INDEX|KEY)\s+`?(\w+)`?/i', $c, $m) === 1) {
            $stmts[] = "DROP INDEX IF EXISTS `{$m[1]}`";
            continue;
        }
        if (preg_match('/^DROP\s+(?:COLUMN\s+)?`?(\w+)`?\s*$/i', $c, $m) === 1) {
            $stmts[] = "ALTER TABLE `{$table}` DROP COLUMN `{$m[1]}`";
            continue;
        }
        $out['errors'][] = 'untranslated ALTER clause: ' . oneLine($c);
    }
    return $stmts;
}

/**
 * @param array{statements:list<string>,notes:list<string>,errors:list<string>} $out
 * @return list<string>
 */
function translateStatement(string $stmt, string $file, array &$out): array
{
    $s = trim($stmt);
    if ($s === '') {
        return [];
    }

    if (preg_match('/^CREATE\s+TABLE\b/i', $s) === 1) {
        $t = translateCreateTable($s);
        if ($t['sql'] === null) {
            $out['errors'][] = 'unreadable CREATE TABLE: ' . oneLine($s);
            return [];
        }
        $stmts = [$t['sql']];
        foreach ($t['indexes'] as $idx) {
            $stmts[] = createIndexSql($idx['name'], $idx['table'], $idx['cols'], $idx['unique']);
        }
        foreach ($t['notes'] as $note) {
            $out['notes'][] = $note;
        }
        return $stmts;
    }

    if (preg_match('/^ALTER\s+TABLE\s+`?(\w+)`?\s+(.+)$/is', $s, $m) === 1) {
        return translateAlter($m[1], $m[2], $out);
    }

    if (preg_match(
        '/^CREATE\s+(UNIQUE\s+)?INDEX\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s+ON\s+`?(\w+)`?\s*\((.+)\)\s*$/is',
        $s,
        $m
    ) === 1) {
        return [createIndexSql($m[2], $m[3], $m[4], trim($m[1]) !== '')];
    }

    if (preg_match('/^INSERT\b/i', $s) === 1) {
        return [translateInsert($s, $file, $out)];
    }

    return [translateDml($s)];
}

/**
 * @param array{statements:list<string>,notes:list<string>,errors:list<string>} $out
 */
function translateInsert(string $s, string $file, array &$out): string
{
    if (preg_match('/\bON\s+DUPLICATE\s+KEY\s+UPDATE\b/i', $s) !== 1) {
        return translateDml($s);
    }
    $target = UPSERT_TARGETS[$file] ?? null;
    if ($target === null) {
        $out['errors'][] = "ON DUPLICATE KEY UPDATE without an UPSERT_TARGETS entry ({$file})";
        return translateDml($s);
    }
    $cols = implode(', ', array_map(static fn (string $c): string => '`' . $c . '`', $target));
    $s = (string) preg_replace('/\bON\s+DUPLICATE\s+KEY\s+UPDATE\b/i', "ON CONFLICT({$cols}) DO UPDATE SET", $s, 1);
    $s = (string) preg_replace('/\bVALUES\s*\(\s*`?(\w+)`?\s*\)/i', 'excluded.$1', $s);
    $s = (string) preg_replace('/^(\s*)INSERT\s+IGNORE\s+INTO/i', '$1INSERT INTO', $s);
    $out['notes'][] = "upsert rewritten as ON CONFLICT({$cols})";
    return translateDml($s);
}

/**
 * Entry point used at runtime and by the generator.
 */
final class Translator
{
    /**
     * @return array{statements:list<string>,notes:list<string>,errors:list<string>}
     */
    public static function translate(string $name, string $sql): array
    {
        return translateMigration($name, $sql);
    }
}

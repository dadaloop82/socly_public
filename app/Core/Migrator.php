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

namespace Socly\Core;

final class Migrator
{
    public function __construct(
        private readonly Database $db,
        private readonly string $path
    ) {
    }

    public function migrate(): void
    {
        $this->db->pdo()->exec($this->db->isSqlite()
            ? 'CREATE TABLE IF NOT EXISTS migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                migration TEXT NOT NULL UNIQUE,
                batch INTEGER NOT NULL,
                ran_at TEXT DEFAULT CURRENT_TIMESTAMP
            )'
            : 'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL UNIQUE,
                batch INT UNSIGNED NOT NULL,
                ran_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        if (!$this->db->isSqlite()) {
            $this->repairLegacyMigrationNames();
        }

        $ran = array_column($this->db->fetchAll('SELECT migration FROM migrations'), 'migration');
        $batch = (int) ($this->db->fetch('SELECT MAX(batch) AS m FROM migrations')['m'] ?? 0) + 1;
        $files = glob($this->migrationsPath() . '/*.sql') ?: [];
        sort($files);

        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $ran, true)) {
                continue;
            }
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new \RuntimeException("Cannot read migration {$name}");
            }
            $this->execSqlFile($sql);
            $this->db->insert('migrations', ['migration' => $name, 'batch' => $batch]);
        }
    }

    /**
     * Folder with the migration files for the active driver. The stand-alone (SQLite) edition
     * replays the generated mirror `database/migrations_sqlite/` (same file names, translated by
     * tools/sqlite/translate-migrations.php), so the schema history stays comparable.
     */
    private function migrationsPath(): string
    {
        if (!$this->db->isSqlite()) {
            return $this->path;
        }
        $mirror = dirname($this->path) . '/migrations_sqlite';
        if (!is_dir($mirror)) {
            throw new \RuntimeException("SQLite migrations folder not found: {$mirror}");
        }
        return $mirror;
    }

    private function execSqlFile(string $sql): void
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach ($this->splitStatements($sql) as $statement) {
            $this->execStatement($statement);
        }
    }

    /**
     * Split a migration file on `;` at paren depth 0, keeping literals and `CREATE TRIGGER …
     * BEGIN … END;` bodies whole (SQLite triggers carry a `;` inside).
     *
     * @return list<string>
     */
    private function splitStatements(string $sql): array
    {
        $parts = [];
        $buf = '';
        $quote = null;
        $depth = 0;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($quote !== null) {
                $buf .= $c;
                if ($c === '\\' && $quote !== '`' && $i + 1 < $len) {
                    $buf .= $sql[++$i];
                    continue;
                }
                if ($c === $quote) {
                    if ($quote === "'" && $i + 1 < $len && $sql[$i + 1] === "'") {
                        $buf .= $sql[++$i];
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
            } elseif ($c === ';' && $depth === 0) {
                $isTrigger = preg_match('/^\s*CREATE\s+(?:TEMP\s+|TEMPORARY\s+)?TRIGGER\b/i', $buf) === 1;
                if ($isTrigger && preg_match('/\bEND\s*$/', $buf) !== 1) {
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

    /**
     * Run one schema statement. A guarded migration ends with SELECT 1 (or EXECUTE of a
     * SELECT) when there is nothing to do: PDO::exec() leaves an active cursor there and
     * the next statement crashes with HY000/2014, so result-producing statements are
     * executed and fully fetched instead.
     */
    private function execStatement(string $statement): void
    {
        if (preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH|EXECUTE)\b/i', $statement) === 1) {
            $query = $this->db->pdo()->query($statement);
            if ($query instanceof \PDOStatement) {
                $query->closeCursor();
            }

            return;
        }
        $this->db->pdo()->exec($statement);
    }

    public function runPluginSql(string $pluginId, array $migrations): void
    {
        $this->db->pdo()->exec($this->db->isSqlite()
            ? 'CREATE TABLE IF NOT EXISTS plugin_migrations (
                plugin_id TEXT NOT NULL,
                version TEXT NOT NULL,
                ran_at TEXT DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (plugin_id, version)
            )'
            : 'CREATE TABLE IF NOT EXISTS plugin_migrations (
                plugin_id VARCHAR(100) NOT NULL,
                version VARCHAR(50) NOT NULL,
                ran_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (plugin_id, version)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        foreach ($migrations as $version => $sql) {
            $exists = $this->db->fetch(
                'SELECT 1 AS x FROM plugin_migrations WHERE plugin_id = :p AND version = :v',
                ['p' => $pluginId, 'v' => (string) $version]
            );
            if ($exists) {
                continue;
            }
            $this->execPluginStatement((string) $sql);
            $this->db->insert('plugin_migrations', [
                'plugin_id' => $pluginId,
                'version' => (string) $version,
            ]);
        }
    }

    /**
     * Run one plugin migration statement. SELECT/SHOW/... must be fully fetched: PDO::exec() on a
     * result-producing query leaves an active cursor and the next query crashes with HY000/2014.
     */
    private function execPluginStatement(string $sql): void
    {
        $sql = trim($sql);
        if ($sql === '') {
            return;
        }
        if (preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH)\b/i', $sql) === 1) {
            $this->db->fetchAll($sql);

            return;
        }
        if ($this->db->isSqlite()) {
            // Plugin SQL is written against MySQL: translate it like the mirror generator does.
            $translated = Sqlite\Translator::translate('plugin', $sql);
            if ($translated['errors'] !== []) {
                throw new \RuntimeException(
                    'Plugin SQL cannot be translated to SQLite: ' . implode('; ', $translated['errors'])
                );
            }
            foreach ($translated['statements'] as $statement) {
                $this->db->pdo()->exec($statement);
            }

            return;
        }
        $this->db->pdo()->exec($sql);
    }

    /** Some installs applied treasury invoice columns under the old filename 015_treasury_invoice_details.sql. */
    private function repairLegacyMigrationNames(): void
    {
        try {
            $ran = array_column($this->db->fetchAll('SELECT migration FROM migrations'), 'migration');
        } catch (\Throwable) {
            return;
        }
        if (in_array('016_treasury_invoice_details.sql', $ran, true)) {
            return;
        }
        if (!in_array('015_treasury_invoice_details.sql', $ran, true)) {
            return;
        }
        try {
            $col = $this->db->fetch(
                "SELECT 1 AS x FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'treasury_movements'
                   AND COLUMN_NAME = 'invoice_payment'
                 LIMIT 1"
            );
        } catch (\Throwable) {
            return;
        }
        if (!$col) {
            return;
        }
        $batch = (int) ($this->db->fetch('SELECT MAX(batch) AS m FROM migrations')['m'] ?? 0);
        try {
            $this->db->insert('migrations', [
                'migration' => '016_treasury_invoice_details.sql',
                'batch' => $batch > 0 ? $batch : 1,
            ]);
        } catch (\Throwable) {
            // Already recorded by a parallel request.
        }
    }
}

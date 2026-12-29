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

use PDO;

final class Database
{
    private ?PDO $pdo = null;
    private static ?bool $reachableCache = null;

    public function __construct(
        private readonly array $config
    ) {
    }

    /**
     * True when the failure is about reaching/authenticating to MySQL
     * (misconfigured .env), not a later SQL error on a live connection.
     *
     * Also matches ErrorException wrappers from the fatal handler
     * ("Uncaught PDOException: … Access denied …").
     *
     * Note: SQLSTATE HY000 is *not* treated as a connection failure on its own —
     * it also covers runtime SQL errors such as 2014 (unbuffered queries).
     */
    public static function isConnectionException(\Throwable $e): bool
    {
        $candidates = [$e];
        $prev = $e->getPrevious();
        if ($prev instanceof \Throwable) {
            $candidates[] = $prev;
        }

        foreach ($candidates as $ex) {
            if ($ex instanceof \PDOException) {
                $sqlState = is_string($ex->errorInfo[0] ?? null) ? (string) $ex->errorInfo[0] : '';
                $driverCode = (int) ($ex->errorInfo[1] ?? 0);

                // Common MySQL/MariaDB connect / auth failures (not HY000/2014 etc.)
                if (in_array($driverCode, [1044, 1045, 1049, 2002, 2003, 2006, 2013], true)) {
                    return true;
                }
                if ($sqlState === '28000' || $sqlState === '08006') {
                    return true;
                }
            }

            $msg = $ex->getMessage();
            // Driver codes embedded in wrapped fatal messages (ErrorException).
            if (preg_match('/SQLSTATE\[[^\]]+\]\s*\[(1044|1045|1049|2002|2003|2006|2013)\]/', $msg) === 1) {
                return true;
            }
            if (preg_match(
                '/Access denied|Unknown database|Connection refused|Can\'t connect|could not find driver|No such file or directory|unable to open database file|server has gone away|Connection timed out/i',
                $msg
            ) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Lightweight connect probe (cached per request). */
    public function isReachable(): bool
    {
        if (self::$reachableCache !== null) {
            return self::$reachableCache;
        }
        try {
            $this->pdo()->query('SELECT 1');
            self::$reachableCache = true;
        } catch (\Throwable $e) {
            // Only connection/auth failures count as unreachable.
            self::$reachableCache = !self::isConnectionException($e);
        }
        return self::$reachableCache;
    }

    /** @internal Reset probe cache (tests / after writing .env). */
    public static function clearReachableCache(): void
    {
        self::$reachableCache = null;
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = $this->isSqlite() ? $this->connectSqlite() : $this->connectMysql();
            self::$reachableCache = true;
        }
        return $this->pdo;
    }

    /** Driver in use: `mysql` for hosted installs, `sqlite` for the stand-alone (desktop) edition. */
    public function driver(): string
    {
        return strtolower(trim((string) ($this->config['driver'] ?? 'mysql')));
    }

    public function isSqlite(): bool
    {
        return $this->driver() === 'sqlite';
    }

    /**
     * True when the table actually has the column (MariaDB `information_schema`, SQLite
     * `PRAGMA table_info`): the stand-alone edition has no `information_schema`, so the schema
     * probes must work on both drivers. Missing table/column or any failure = false.
     */
    public function columnExists(string $table, string $column): bool
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            return false;
        }
        try {
            if ($this->isSqlite()) {
                foreach ($this->fetchAll('PRAGMA table_info(' . $table . ')') as $row) {
                    if ((string) ($row['name'] ?? '') === $column) {
                        return true;
                    }
                }
                return false;
            }
            $row = $this->fetch(
                'SELECT COUNT(*) AS c FROM information_schema.columns'
                . ' WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$table, $column]
            );
            return (int) ($row['c'] ?? 0) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private function connectMysql(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $this->config['host'],
            $this->config['port'],
            $this->config['database']
        );
        return new PDO($dsn, $this->config['username'], $this->config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            // Native prepares + an unconsumed SELECT (e.g. plugin migration “SELECT 1” via
            // PDO::exec) leave MySQL with an active result set and the next prepare fails with
            // HY000/2014. Buffering keeps every statement self-contained.
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]);
    }

    /**
     * SQLite: the database is a file inside the instance data folder, no server, no credentials.
     * `foreign_keys` and `busy_timeout` are per connection; `journal_mode = WAL` persists on the file
     * and lets readers work while a write is in progress (the app has a single local operator, but
     * the browser keeps several requests in flight).
     */
    private function connectSqlite(): PDO
    {
        $path = trim((string) ($this->config['sqlite_path'] ?? ''));
        if ($path === '') {
            throw new \RuntimeException('SQLite database path is not configured (DB_SQLITE_PATH)');
        }
        $folder = dirname($path);
        if ($folder !== '' && !is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new \RuntimeException("Cannot create the SQLite folder: {$folder}");
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->query('PRAGMA journal_mode = WAL')->closeCursor();
        $pdo->exec('PRAGMA synchronous = NORMAL');
        // MySQL function shim: the app SQL stays single-source (see SqliteFunctions).
        SqliteFunctions::register($pdo);
        return $pdo;
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        try {
            $stmt = $this->pdo()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (\PDOException $e) {
            $this->logFailedStatement($sql, $e);
            throw $e;
        }
    }

    /**
     * A failed statement is logged with its placeholders only: the bound values may contain
     * personal data, while the SQL text is what makes a crash report actionable.
     */
    private function logFailedStatement(string $sql, \PDOException $e): void
    {
        if (!\function_exists('app')) {
            return;
        }
        $flat = (string) preg_replace('/\s+/', ' ', trim($sql));
        if (\strlen($flat) > 1500) {
            $flat = substr($flat, 0, 1500) . '…';
        }
        try {
            app('logger')->error('db.query_failed', [
                'sql' => $flat,
                'sqlstate' => (string) ($e->errorInfo[0] ?? $e->getCode()),
                'driver_code' => (int) ($e->errorInfo[1] ?? 0),
            ]);
        } catch (\Throwable) {
            // Logging must never mask the original database error.
        }
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $placeholders = array_map(fn ($c) => ':' . $c, $cols);
        $sql = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', $cols),
            implode(', ', $placeholders)
        );
        $this->query($sql, $data);
        return (int) $this->pdo()->lastInsertId();
    }

    public function update(string $table, array $data, string $where, array $whereParams = []): void
    {
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = "`{$col}` = :{$col}";
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $sets), $where);
        $this->query($sql, $data + $whereParams);
    }

    /**
     * Optimistic UPDATE: increment `row_version` and only touch the row if the expected version
     * still matches. Returns false when another user has saved in the meantime (or the row no
     * longer exists), so the caller can warn without overwriting.
     *
     * @param array<string,mixed> $data
     */
    public function updateVersioned(
        string $table,
        array $data,
        string $keyColumn,
        int $id,
        int $expectedVersion
    ): bool {
        $sets = [];
        $params = $data;
        foreach (array_keys($data) as $col) {
            $sets[] = "`{$col}` = :{$col}";
        }
        $sets[] = '`row_version` = `row_version` + 1';
        $where = "`{$keyColumn}` = :__lock_id";
        $params['__lock_id'] = $id;
        if ($expectedVersion > 0) {
            $where .= ' AND `row_version` = :__lock_version';
            $params['__lock_version'] = $expectedVersion;
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $sets), $where);
        return $this->query($sql, $params)->rowCount() > 0;
    }

    /**
     * Current version of the row (0 when the table has no `row_version` or the row is missing).
     */
    public function rowVersion(string $table, string $keyColumn, int $id): int
    {
        $row = $this->fetch(
            sprintf('SELECT `row_version` FROM `%s` WHERE `%s` = :id', $table, $keyColumn),
            ['id' => $id]
        );
        return (int) ($row['row_version'] ?? 0);
    }

    public function beginTransaction(): void
    {
        $this->pdo()->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo()->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo()->inTransaction()) {
            $this->pdo()->rollBack();
        }
    }
}

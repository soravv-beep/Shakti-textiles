<?php
// ── YE FILE KYA HAI: Database connection (PDO) + saari tables ka structure.
//    Primary MySQL, fallback SQLite (sirf local testing ke liye). ──────────
/**
 * Database layer — PDO with prepared statements only.
 * Driver: MySQL (Hostinger) with an automatic SQLite fallback.
 * The SQL used by the repositories is deliberately dialect-neutral
 * (VARCHAR/TEXT/INT columns, ISO date strings) so both drivers behave the same.
 */

declare(strict_types=1);

final class DB
{
    private static ?PDO $pdo = null;
    private static string $driver = '';

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $driver = strtolower((string) cfg('db.driver', 'mysql'));

        if ($driver === 'sqlite') {
            self::$pdo = self::connectSqlite();
            self::$driver = 'sqlite';
            return self::$pdo;
        }

        try {
            self::$pdo = self::connectMysql();
            self::$driver = 'mysql';
        } catch (Throwable $e) {
            /* Production sets db.allow_sqlite_fallback = false: a host with a
               wrong MySQL password must fail loudly instead of quietly serving
               an empty local SQLite catalogue. */
            if (!boolish(cfg('db.allow_sqlite_fallback', true))) {
                error_log('[db] MySQL connection failed and fallback is disabled: ' . $e->getMessage());
                throw new RuntimeException('Database unavailable: ' . $e->getMessage(), 0, $e);
            }
            error_log('[db] MySQL connection failed: ' . $e->getMessage() . ' — falling back to SQLite.');
            self::$pdo = self::connectSqlite();
            self::$driver = 'sqlite';
        }
        return self::$pdo;
    }

    private static function connectMysql(): PDO
    {
        /* Without this check, a host with pdo_mysql disabled fails later on an
           undefined PDO::MYSQL_ATTR_INIT_COMMAND constant and the log is
           useless. Say what is actually wrong. */
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException('The pdo_mysql PHP extension is not enabled on this host (hPanel → Advanced → PHP Configuration → PHP extensions).');
        }
        $name = (string) cfg('db.name', '');
        if ($name === '') {
            throw new RuntimeException('DB_NAME is not configured.');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            cfg('db.host', 'localhost'),
            cfg('db.port', '3306'),
            $name,
            cfg('db.charset', 'utf8mb4')
        );
        return new PDO($dsn, (string) cfg('db.user', ''), (string) cfg('db.pass', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, sql_mode='STRICT_TRANS_TABLES'",
        ]);
    }

    private static function connectSqlite(): PDO
    {
        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('The pdo_sqlite PHP extension is not enabled and MySQL is unavailable.');
        }
        $path = (string) cfg('db.sqlite_path', PHPB_ROOT . '/data/shakti.sqlite');
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    public static function driver(): string
    {
        self::pdo();
        return self::$driver;
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $statement = self::pdo()->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function val(string $sql, array $params = [])
    {
        $value = self::run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    public static function insert(string $table, array $row): void
    {
        $columns = array_keys($row);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        self::run($sql, array_values($row));
    }

    public static function update(string $table, array $set, string $where, array $params = []): void
    {
        if ($set === []) {
            return;
        }
        $assignments = implode(', ', array_map(static fn ($c) => "$c = ?", array_keys($set)));
        self::run("UPDATE $table SET $assignments WHERE $where", array_merge(array_values($set), $params));
    }

    public static function delete(string $table, string $where, array $params = []): void
    {
        self::run("DELETE FROM $table WHERE $where", $params);
    }

    /* ── schema ───────────────────────────────────────────── */

    /** Dialect-neutral DDL, created in FK-safe order. */
    public static function schemaStatements(): array
    {
        return [
            'admins' => "CREATE TABLE IF NOT EXISTS admins (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                email VARCHAR(191) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL,
                UNIQUE (email)
            )",
            'enquiries' => "CREATE TABLE IF NOT EXISTS enquiries (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                company VARCHAR(255) NOT NULL,
                phone VARCHAR(64) NOT NULL,
                email VARCHAR(255) NOT NULL,
                product VARCHAR(255) NOT NULL,
                quantity VARCHAR(64) NOT NULL,
                message TEXT NULL,
                status VARCHAR(24) NOT NULL,
                source VARCHAR(64) NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL
            )",
            'products' => "CREATE TABLE IF NOT EXISTS products (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                slug VARCHAR(191) NOT NULL,
                name VARCHAR(255) NOT NULL,
                category VARCHAR(64) NOT NULL,
                image VARCHAR(512) NOT NULL,
                short_description VARCHAR(300) NOT NULL,
                description TEXT NULL,
                benefits TEXT NULL,
                specs TEXT NULL,
                industries TEXT NULL,
                certifications TEXT NULL,
                tags TEXT NULL,
                min_order_qty VARCHAR(128) NOT NULL,
                featured INT NOT NULL,
                active INT NOT NULL,
                sort_order INT NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL,
                UNIQUE (slug)
            )",
            'industries' => "CREATE TABLE IF NOT EXISTS industries (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                name VARCHAR(191) NOT NULL,
                icon VARCHAR(128) NOT NULL,
                description TEXT NULL,
                sub_industries TEXT NULL,
                sort_order INT NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL,
                UNIQUE (name)
            )",
            'stats' => "CREATE TABLE IF NOT EXISTS stats (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                stat_key VARCHAR(64) NOT NULL,
                value INT NOT NULL,
                suffix VARCHAR(32) NOT NULL,
                label VARCHAR(255) NOT NULL,
                caption VARCHAR(512) NOT NULL,
                order_index INT NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL,
                UNIQUE (stat_key)
            )",
            'testimonials' => "CREATE TABLE IF NOT EXISTS testimonials (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                quote TEXT NOT NULL,
                name VARCHAR(255) NOT NULL,
                role VARCHAR(255) NOT NULL,
                company VARCHAR(255) NOT NULL,
                city VARCHAR(128) NOT NULL,
                featured INT NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL
            )",
            'certificates' => "CREATE TABLE IF NOT EXISTS certificates (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                cert_key VARCHAR(64) NOT NULL,
                name VARCHAR(255) NOT NULL,
                description TEXT NULL,
                file_url VARCHAR(512) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL,
                UNIQUE (cert_key)
            )",
            'hero_slides' => "CREATE TABLE IF NOT EXISTS hero_slides (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                img VARCHAR(512) NOT NULL,
                alt VARCHAR(512) NOT NULL,
                eyebrow VARCHAR(255) NOT NULL,
                line1 VARCHAR(255) NOT NULL,
                line2 VARCHAR(255) NOT NULL,
                slide_desc TEXT NULL,
                cta_label VARCHAR(128) NOT NULL,
                cta_to VARCHAR(255) NOT NULL,
                secondary_label VARCHAR(128) NOT NULL,
                secondary_to VARCHAR(255) NOT NULL,
                sort_order INT NOT NULL,
                active INT NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL
            )",
            'site_content' => "CREATE TABLE IF NOT EXISTS site_content (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                content_key VARCHAR(64) NOT NULL,
                data TEXT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL,
                UNIQUE (content_key)
            )",
            'contacts' => "CREATE TABLE IF NOT EXISTS contacts (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                email VARCHAR(255) NOT NULL,
                company VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                handled INT NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL
            )",
        ];
    }

    /** Creates missing tables (idempotent) and returns the driver in use. */
    public static function install(): string
    {
        foreach (self::schemaStatements() as $sql) {
            self::pdo()->exec($sql);
        }
        // Secondary indexes: MySQL has no "IF NOT EXISTS" for indexes, so a
        // duplicate-name failure on a re-run is expected and ignored.
        $indexes = [
            'CREATE INDEX idx_enquiries_status ON enquiries (status, created_at)',
            'CREATE INDEX idx_products_category ON products (category, sort_order)',
            'CREATE INDEX idx_contacts_created ON contacts (created_at)',
            'CREATE INDEX idx_testimonials_created ON testimonials (created_at)',
        ];
        foreach ($indexes as $sql) {
            try {
                self::pdo()->exec($sql);
            } catch (Throwable $e) {
                /* already exists */
            }
        }
        return self::driver();
    }

    public static function tableExists(string $table): bool
    {
        try {
            self::run("SELECT 1 FROM $table LIMIT 1");
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

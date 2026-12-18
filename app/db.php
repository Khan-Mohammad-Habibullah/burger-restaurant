<?php
/**
 * Database access (PDO, prepared statements only) and the schema for SQLite and MySQL.
 */
declare(strict_types=1);
defined('APP') || exit;

function config_path(): string
{
    $env = getenv('BURGER_CONFIG_FILE');
    return ($env !== false && $env !== '') ? $env : APP_ROOT . '/data/config.php';
}

function load_config(): ?array
{
    $path = config_path();
    if (!is_file($path)) {
        return null;
    }
    $config = require $path;
    return is_array($config) && !empty($config['installed']) ? $config : null;
}

/** SQLite file location. Relative paths are inside the site folder, so the site can be moved. */
function sqlite_path(array $db): string
{
    $path = (string)$db['path'];
    return preg_match('~^(/|[A-Za-z]:[\\\\/])~', $path) ? $path : APP_ROOT . '/' . $path;
}

function connect_db(array $db): PDO
{
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ];
    if (($db['driver'] ?? 'sqlite') === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], (int)($db['port'] ?? 3306), $db['name']);
        $pdo = new PDO($dsn, (string)$db['user'], (string)$db['pass'], $options);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . sqlite_path($db), null, null, $options);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    try {
        $pdo->exec('PRAGMA journal_mode = WAL');
    } catch (Throwable $e) {
        // Some network file systems do not support WAL; the default journal still works.
    }
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        global $CONFIG;
        $pdo = connect_db($CONFIG['db']);
    }
    return $pdo;
}

function db_driver(): string
{
    global $CONFIG;
    return (string)($CONFIG['db']['driver'] ?? 'sqlite');
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute(array_values($params));
    return $stmt;
}

function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

/** Insert a row. Table and column names always come from code, never from user input. */
function insert_row(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int)db()->lastInsertId();
}

function update_row(string $table, int $id, array $data): void
{
    $sets = implode(', ', array_map(fn($c) => $c . ' = ?', array_keys($data)));
    q('UPDATE ' . $table . ' SET ' . $sets . ' WHERE id = ?', [...array_values($data), $id]);
}

function create_schema(PDO $pdo, string $driver): void
{
    $mysql = $driver === 'mysql';
    $id = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $mysql ? 'INT' : 'INTEGER';
    $big = $mysql ? 'BIGINT' : 'INTEGER';
    $key = $mysql ? 'VARCHAR(191)' : 'TEXT';
    $short = $mysql ? 'VARCHAR(255)' : 'TEXT';
    $tail = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $ref = $mysql ? 'INT UNSIGNED' : 'INTEGER';

    $tables = [
        "CREATE TABLE IF NOT EXISTS admins (
            id $id,
            username $key NOT NULL UNIQUE,
            password_hash $short NOT NULL,
            created_at $big NOT NULL,
            last_login_at $big NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS burgers (
            id $id,
            name $short NOT NULL,
            description TEXT NOT NULL,
            price $int NOT NULL,
            ingredients TEXT NOT NULL,
            allergens $short NOT NULL DEFAULT '',
            diet $short NOT NULL DEFAULT '',
            kcal $int NULL,
            co2e $int NULL,
            spicy $int NOT NULL DEFAULT 0,
            image $short NULL,
            featured $int NOT NULL DEFAULT 0,
            available $int NOT NULL DEFAULT 1,
            sort $int NOT NULL DEFAULT 0,
            created_at $big NOT NULL,
            updated_at $big NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS meals (
            id $id,
            name $short NOT NULL,
            description TEXT NOT NULL,
            burger_id $ref NOT NULL,
            price $int NOT NULL,
            image $short NULL,
            available $int NOT NULL DEFAULT 1,
            sort $int NOT NULL DEFAULT 0,
            created_at $big NOT NULL,
            updated_at $big NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS addons (
            id $id,
            name $short NOT NULL,
            kind $short NOT NULL,
            description TEXT NOT NULL,
            price $int NOT NULL,
            meal_upcharge $int NOT NULL DEFAULT 0,
            allergens $short NOT NULL DEFAULT '',
            diet $short NOT NULL DEFAULT '',
            kcal $int NULL,
            co2e $int NULL,
            image $short NULL,
            sold_alone $int NOT NULL DEFAULT 0,
            available $int NOT NULL DEFAULT 1,
            sort $int NOT NULL DEFAULT 0,
            created_at $big NOT NULL,
            updated_at $big NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS orders (
            id $id,
            day $int NOT NULL,
            number $int NOT NULL,
            token $key NOT NULL UNIQUE,
            service $short NOT NULL,
            table_no $short NULL,
            pickup_at $big NULL,
            customer_name $short NOT NULL,
            phone $short NULL,
            notes TEXT NULL,
            total $int NOT NULL,
            vat_rate $int NOT NULL,
            vat_amount $int NOT NULL,
            status $short NOT NULL DEFAULT 'new',
            rating $int NULL,
            feedback TEXT NULL,
            ip_hash $short NULL,
            created_at $big NOT NULL,
            updated_at $big NOT NULL,
            UNIQUE (day, number)
        )$tail",
        "CREATE TABLE IF NOT EXISTS order_items (
            id $id,
            order_id $ref NOT NULL,
            kind $short NOT NULL,
            ref_id $int NOT NULL,
            name $short NOT NULL,
            qty $int NOT NULL,
            unit_price $int NOT NULL,
            line_total $int NOT NULL,
            details TEXT NOT NULL" . ($mysql ? ",
            INDEX idx_items_order (order_id),
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE" : ",
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE") . "
        )$tail",
        "CREATE TABLE IF NOT EXISTS settings (
            skey $key NOT NULL PRIMARY KEY,
            svalue TEXT NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS attempts (
            id $id,
            akey $key NOT NULL,
            created_at $big NOT NULL
        )$tail",
    ];
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
    $indexes = [
        'CREATE INDEX idx_orders_status ON orders (status, created_at)',
        'CREATE INDEX idx_orders_created ON orders (created_at)',
        'CREATE INDEX idx_attempts_key ON attempts (akey, created_at)',
    ];
    if (!$mysql) {
        $indexes[] = 'CREATE INDEX idx_items_order ON order_items (order_id)';
    }
    foreach ($indexes as $sql) {
        try {
            $pdo->exec($mysql ? $sql : str_replace('CREATE INDEX', 'CREATE INDEX IF NOT EXISTS', $sql));
        } catch (Throwable $e) {
            // Index already exists (MySQL has no IF NOT EXISTS for indexes).
        }
    }
}

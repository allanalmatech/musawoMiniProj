<?php
/**
 * Musawo - database access (PDO, prepared statements only).
 *
 * Native prepared statements are used (emulation off), so a named placeholder
 * cannot be repeated inside one query. Use positional "?" placeholders, or
 * give each occurrence its own name.
 */

/** Shared PDO connection. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $name = (string) env('DB_NAME', 'musawo');
    $socket = env('DB_SOCKET');
    if ($socket) {
        $dsn = 'mysql:unix_socket=' . $socket . ';dbname=' . $name;
    } else {
        $dsn = 'mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . (int) env('DB_PORT', 3306) . ';dbname=' . $name;
    }
    $dsn .= ';charset=utf8mb4';

    $pdo = new PDO($dsn, (string) env('DB_USER', 'root'), (string) env('DB_PASS', ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ]);

    // Store and read DATETIME values in the application timezone (Africa/Kampala = +03:00).
    $stmt = $pdo->prepare('SET time_zone = ?');
    $stmt->execute([date('P')]);

    return $pdo;
}

/** Prepare, bind (typed) and execute a statement. */
function db_run(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    foreach ($params as $key => $value) {
        $name = is_int($key) ? $key + 1 : (strpos((string) $key, ':') === 0 ? $key : ':' . $key);
        if ($value === null) {
            $stmt->bindValue($name, null, PDO::PARAM_NULL);
        } elseif (is_bool($value)) {
            $stmt->bindValue($name, $value ? 1 : 0, PDO::PARAM_INT);
        } elseif (is_int($value)) {
            $stmt->bindValue($name, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($name, (string) $value, PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    return $stmt;
}

/** First row or null. */
function db_one(string $sql, array $params = []): ?array
{
    $row = db_run($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** All rows. */
function db_all(string $sql, array $params = []): array
{
    return db_run($sql, $params)->fetchAll();
}

/** First column of the first row, or null. */
function db_value(string $sql, array $params = [])
{
    $value = db_run($sql, $params)->fetchColumn();
    return $value === false ? null : $value;
}

/** First column of every row. */
function db_column(string $sql, array $params = []): array
{
    return db_run($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
}

/** Run an INSERT and return the new id. */
function db_insert(string $sql, array $params = []): int
{
    db_run($sql, $params);
    return (int) db()->lastInsertId();
}

/** Run an UPDATE/DELETE and return the number of affected rows. */
function db_exec(string $sql, array $params = []): int
{
    return db_run($sql, $params)->rowCount();
}

/**
 * Run $fn inside a transaction and return its result.
 * Nested calls join the outer transaction. Any exception rolls everything back.
 */
function db_transaction(callable $fn)
{
    static $depth = 0;
    $pdo = db();
    if ($depth === 0) {
        $pdo->beginTransaction();
    }
    $depth++;
    try {
        $result = $fn($pdo);
        $depth--;
        if ($depth === 0) {
            $pdo->commit();
        }
        return $result;
    } catch (Throwable $ex) {
        $depth--;
        if ($depth === 0 && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/** "?, ?, ?" for an IN (...) list. The list must not be empty. */
function db_placeholders(array $values): string
{
    return implode(', ', array_fill(0, count($values), '?'));
}

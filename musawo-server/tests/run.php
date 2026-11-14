<?php
/**
 * Musawo test runner:  php tests/run.php [name-filter]
 *
 * Uses the database credentials from .env but a SEPARATE database
 * (TEST_DB_NAME, default "<DB_NAME>_test") that is dropped and rebuilt from
 * database/schema.sql + database/seed.sql before every test file.
 * The DB user needs CREATE / DROP rights on that database. Push, SMS, email and
 * AI are switched off for the tests, so nothing leaves the machine.
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createArrayBacked($root);
$file = is_file($root . '/.env') ? $dotenv->safeLoad() : [];
$baseDb = $file['DB_NAME'] ?? getenv('DB_NAME') ?: 'musawo';
$testDb = getenv('TEST_DB_NAME') ?: ($file['TEST_DB_NAME'] ?? $baseDb . '_test');
if ($testDb === $baseDb) {
    exit("Refusing to run: TEST_DB_NAME must differ from DB_NAME.\n");
}

// Environment for the tests (inherited by the race-test worker processes).
$overrides = [
    'APP_ENV' => 'testing', 'DB_NAME' => $testDb, 'FCM_PROJECT_ID' => '', 'FCM_SERVICE_ACCOUNT_PATH' => '',
    'SMS_ENABLED' => 'false', 'AT_API_KEY' => '', 'SMTP_HOST' => '', 'AI_TRIAGE_ENABLED' => 'false',
    'ESCALATION_TIMEOUT_SECONDS' => '90', 'CRITICAL_ESCALATION_TIMEOUT_SECONDS' => '60', 'MAX_ESCALATION_ROUNDS' => '4',
    'APP_KEY' => $file['APP_KEY'] ?? str_repeat('t', 64), 'JWT_SECRET' => $file['JWT_SECRET'] ?? str_repeat('j', 64),
];
foreach ($overrides as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}

/** Rebuild the test database from the schema and seed files. */
function test_reset_database(string $root, string $testDb, array $env): void
{
    $socket = $env['DB_SOCKET'] ?? '';
    $dsn = $socket !== '' ? "mysql:unix_socket=$socket;charset=utf8mb4" : 'mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['DB_PORT'] ?? 3306) . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $env['DB_USER'] ?? 'root', $env['DB_PASS'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("DROP DATABASE IF EXISTS `$testDb`");
    $pdo->exec("CREATE DATABASE `$testDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$testDb`");
    foreach (['schema.sql', 'seed.sql'] as $f) {
        foreach (test_split_sql((string) file_get_contents("$root/database/$f")) as $stmt) {
            $pdo->exec($stmt);
        }
    }
}

function test_split_sql(string $sql): array
{
    $lines = array_filter(preg_split('/\R/', $sql), function ($l) {
        return trim($l) !== '' && !preg_match('/^\s*(--|#)/', $l);
    });
    return array_values(array_filter(array_map('trim', preg_split('/;\s*(\n|$)/', implode("\n", $lines))), 'strlen'));
}

$env = array_merge(['DB_USER' => getenv('DB_USER') ?: 'root', 'DB_PASS' => getenv('DB_PASS') ?: ''], $file);
$filter = $argv[1] ?? '';
$files = glob(__DIR__ . '/*_test.php');
sort($files);
$totalPass = 0;
$totalFail = 0;
foreach ($files as $testFile) {
    if ($filter !== '' && strpos(basename($testFile), $filter) === false) {
        continue;
    }
    test_reset_database($root, $testDb, $env);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/harness.php') . ' ' . escapeshellarg($testFile);
    $output = [];
    exec($cmd . ' 2>&1', $output, $code);
    $summary = end($output);
    echo implode("\n", $output), "\n";
    if (preg_match('/(\d+) passed, (\d+) failed/', (string) $summary, $m)) {
        $totalPass += (int) $m[1];
        $totalFail += (int) $m[2];
    } else {
        $totalFail++;
    }
    if ($code !== 0 && !preg_match('/(\d+) passed, (\d+) failed/', (string) $summary)) {
        echo "  (the test file crashed, exit code $code)\n";
    }
}
echo str_repeat('=', 60), "\nTOTAL: $totalPass passed, $totalFail failed\n";
exit($totalFail === 0 ? 0 : 1);

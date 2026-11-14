<?php
/**
 * Musawo - database migration runner.
 *
 *   php cli/migrate.php            apply every pending migration in database/migrations/
 *   php cli/migrate.php --status   list migrations and whether they were applied
 *
 * Applied migrations are recorded in the `migrations` table. Files run in
 * name order (0001_..., 0002_...). If you imported database/schema.sql by
 * hand, 0001 is already recorded and will not run again.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
cli_only();

db()->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        migration VARCHAR(190) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_migrations_migration (migration)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$files = glob(MUSAWO_ROOT . '/database/migrations/*.sql') ?: [];
sort($files);
$applied = array_flip(db_column('SELECT migration FROM migrations'));

if (cli_option('status')) {
    foreach ($files as $file) {
        echo (isset($applied[basename($file)]) ? '[applied] ' : '[pending] ') . basename($file) . PHP_EOL;
    }
    exit(0);
}

$ran = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (isset($applied[$name])) {
        continue;
    }
    cli_out('Applying ' . $name . ' ...');
    $statements = sql_split_statements((string) file_get_contents($file));
    foreach ($statements as $index => $statement) {
        try {
            db()->exec($statement);
        } catch (Throwable $ex) {
            fwrite(STDERR, 'FAILED in ' . $name . ', statement ' . ($index + 1) . ': ' . $ex->getMessage() . PHP_EOL . substr($statement, 0, 300) . PHP_EOL);
            fwrite(STDERR, 'Fix the problem and run the command again. Statements that already ran in this file are not undone (MySQL commits DDL at once).' . PHP_EOL);
            exit(1);
        }
    }
    db_run('INSERT INTO migrations (migration) VALUES (?)', [$name]);
    cli_out('Applied ' . $name . ' (' . count($statements) . ' statements).');
    $ran++;
}
cli_out($ran === 0 ? 'Nothing to migrate. The database is up to date.' : 'Done. ' . $ran . ' migration(s) applied.');

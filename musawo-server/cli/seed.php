<?php
/**
 * Musawo - seed the database from database/seed.sql.
 *
 *   php cli/seed.php             reference data + DEMO data (development, demos)
 *   php cli/seed.php --no-demo   reference data only (production)
 *
 * Run once on a fresh database, after cli/migrate.php (or after importing schema.sql).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
cli_only();

if ((int) db_value('SELECT COUNT(*) FROM roles') > 0) {
    fwrite(STDERR, 'The database is already seeded (the roles table is not empty). Nothing was changed.' . PHP_EOL);
    exit(1);
}
$sql = (string) file_get_contents(MUSAWO_ROOT . '/database/seed.sql');
$noDemo = (bool) cli_option('no-demo');
if ($noDemo) {
    $marker = strpos($sql, "\n-- >>> DEMO DATA BELOW"); // the marker at the start of a line, not its mention in the file header
    if ($marker === false) {
        fwrite(STDERR, 'The demo marker was not found in database/seed.sql.' . PHP_EOL);
        exit(1);
    }
    $sql = substr($sql, 0, $marker);
}
$statements = sql_split_statements($sql);
try {
    db_transaction(function () use ($statements) {
        foreach ($statements as $statement) {
            db()->exec($statement);
        }
    });
} catch (Throwable $ex) {
    fwrite(STDERR, 'Seeding failed and was rolled back: ' . $ex->getMessage() . PHP_EOL);
    exit(1);
}
cli_out('Seeded ' . count($statements) . ' statements' . ($noDemo ? ' (reference data only).' : ' (reference + DEMO data).'));
if ($noDemo) {
    cli_out('Next: php cli/create_super_admin.php');
} else {
    cli_out('DEMO logins are listed in README.md. Never use demo data in production.');
}

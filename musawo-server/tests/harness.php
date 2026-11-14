<?php
/**
 * Runs one test file in a fresh PHP process (the database was just rebuilt by run.php).
 * Test files call t($condition, 'description') and may use the helpers below.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$GLOBALS['__pass'] = 0;
$GLOBALS['__fail'] = 0;

function t(bool $condition, string $label): void
{
    if ($condition) {
        $GLOBALS['__pass']++;
        echo "  ok    $label\n";
    } else {
        $GLOBALS['__fail']++;
        echo "  FAIL  $label\n";
    }
}

/** Answers for every question of a category; $yes lists the question keys answered YES. */
function answers_for(int $categoryId, array $yes = []): array
{
    $answers = [];
    foreach (db_all('SELECT id, question_key FROM triage_questions WHERE category_id = ?', [$categoryId]) as $q) {
        $answers[(int) $q['id']] = in_array($q['question_key'], $yes, true);
    }
    return $answers;
}

function category_id(string $key): int
{
    return (int) db_value('SELECT id FROM triage_categories WHERE category_key = ?', [$key]);
}

/** All demo facilities 24/7 and the listed doctors available, so tests do not depend on the clock. */
function make_routing_predictable(array $available = [6, 7, 9, 12], array $onCall = [8, 11]): void
{
    db_run('UPDATE facilities SET is_24_7 = 1');
    db_run("UPDATE availability_status SET status = 'off_duty', previous_status = NULL, last_heartbeat_at = NOW()");
    if ($available) {
        db_run('UPDATE availability_status SET status = \'available\' WHERE doctor_id IN (' . db_placeholders($available) . ')', $available);
    }
    if ($onCall) {
        db_run('UPDATE availability_status SET status = \'on_call\' WHERE doctor_id IN (' . db_placeholders($onCall) . ')', $onCall);
    }
}

function report(int $studentId, string $category, array $yes = [], float $lat = -0.6152, float $lng = 30.6582): array
{
    $result = case_create($studentId, ['category_id' => category_id($category), 'answers' => answers_for(category_id($category), $yes), 'lat' => $lat, 'lng' => $lng, 'patient_type' => 'self']);
    if (!$result['ok']) {
        throw new RuntimeException('case_create failed: ' . json_encode($result['errors']));
    }
    return $result;
}

/** Start several PHP workers that call one function at the same moment. Returns their outputs. */
function run_concurrently(string $action, int $caseId, array $args): array
{
    $startAt = microtime(true) + 0.8;
    $procs = [];
    foreach ($args as $arg) {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/race_worker.php') . " $action $caseId " . (int) $arg . " $startAt";
        $procs[] = popen($cmd, 'r');
    }
    $out = [];
    foreach ($procs as $p) {
        $out[] = trim((string) stream_get_contents($p));
        pclose($p);
    }
    return $out;
}

$testFile = $argv[1];
echo basename($testFile), "\n";
try {
    require $testFile;
} catch (Throwable $ex) {
    $GLOBALS['__fail']++;
    echo '  FAIL  uncaught ' . get_class($ex) . ': ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ")\n";
}
echo '  ' . $GLOBALS['__pass'] . ' passed, ' . $GLOBALS['__fail'] . " failed\n";
exit($GLOBALS['__fail'] === 0 ? 0 : 1);

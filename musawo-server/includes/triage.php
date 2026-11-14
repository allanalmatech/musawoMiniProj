<?php
/**
 * Musawo - rule-based triage engine.
 *
 * Transparent scoring driven entirely by the database:
 *   triage_categories  the emergency categories and their default service
 *   triage_questions   3-5 yes/no red-flag questions per category
 *   triage_rules       one 'base' rule per category + one 'red_flag' rule per question
 *
 * score     = base score + score of every red-flag rule that fired (capped at 100)
 * severity  = from the score thresholds, then raised to the highest floor
 *             (min_severity) among the fired rules
 * service   = the category default, unless a fired rule overrides it
 *
 * See docs/TRIAGE_RULES.md. The result of this engine is authoritative; the
 * optional AI suggestion (ai_triage.php) never changes it.
 */

const TRIAGE_SEVERITIES = ['low', 'moderate', 'urgent', 'critical'];

/** low = 0 ... critical = 3. */
function triage_severity_rank(string $severity): int
{
    $rank = array_search($severity, TRIAGE_SEVERITIES, true);
    return $rank === false ? 0 : (int) $rank;
}

function triage_thresholds(): array
{
    return [
        'critical' => (int) setting('triage_critical_min_score', 80),
        'urgent'   => (int) setting('triage_urgent_min_score', 50),
        'moderate' => (int) setting('triage_moderate_min_score', 25),
    ];
}

function triage_severity_from_score(int $score): string
{
    $t = triage_thresholds();
    if ($score >= $t['critical']) {
        return 'critical';
    }
    if ($score >= $t['urgent']) {
        return 'urgent';
    }
    if ($score >= $t['moderate']) {
        return 'moderate';
    }
    return 'low';
}

/** Active categories with their active questions, for the app's report form. */
function triage_categories_with_questions(): array
{
    $categories = db_all(
        'SELECT c.id, c.category_key, c.name, c.description, c.icon, s.service_key AS default_service
         FROM triage_categories c
         JOIN services s ON s.id = c.default_service_id
         WHERE c.is_active = 1
         ORDER BY c.sort_order, c.id'
    );
    $questions = db_all(
        'SELECT q.id, q.category_id, q.question_key, q.question_text
         FROM triage_questions q
         JOIN triage_categories c ON c.id = q.category_id
         WHERE q.is_active = 1 AND c.is_active = 1
         ORDER BY q.category_id, q.sort_order, q.id'
    );
    $byCategory = [];
    foreach ($questions as $q) {
        $byCategory[(int) $q['category_id']][] = [
            'id'   => (int) $q['id'],
            'key'  => $q['question_key'],
            'text' => $q['question_text'],
        ];
    }
    $out = [];
    foreach ($categories as $c) {
        $out[] = [
            'id'              => (int) $c['id'],
            'key'             => $c['category_key'],
            'name'            => $c['name'],
            'description'     => $c['description'],
            'icon'            => $c['icon'],
            'default_service' => $c['default_service'],
            'questions'       => $byCategory[(int) $c['id']] ?? [],
        ];
    }
    return $out;
}

/**
 * Turn submitted answers into [question_id => bool].
 * Accepts {"12": true, "13": "no"} as well as [{"question_id": 12, "answer": true}, ...].
 */
function triage_normalise_answers($answers): array
{
    $clean = [];
    if (!is_array($answers)) {
        return $clean;
    }
    foreach ($answers as $key => $value) {
        if (is_array($value)) {
            $key = $value['question_id'] ?? null;
            $value = $value['answer'] ?? null;
        }
        if (filter_var($key, FILTER_VALIDATE_INT) === false) {
            continue;
        }
        if (is_string($value)) {
            $value = strtolower(trim($value));
            if ($value === 'yes' || $value === 'y') {
                $value = true;
            } elseif ($value === 'no' || $value === 'n') {
                $value = false;
            }
        }
        $bool = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($bool !== null) {
            $clean[(int) $key] = $bool;
        }
    }
    return $clean;
}

/**
 * Run the triage rules for one category.
 *
 * $answers: anything triage_normalise_answers() accepts. Every active question
 * of the category must be answered.
 *
 * Success: ['ok' => true, 'category_id', 'category_key', 'category_name', 'score',
 *           'severity', 'required_service_id', 'required_service_key',
 *           'explanation' => array (stored as JSON), 'answers' => [question_id => bool]]
 * Failure: ['ok' => false, 'errors' => [field => message]]
 */
function triage_evaluate(int $categoryId, $answers): array
{
    $category = db_one(
        'SELECT c.*, s.service_key AS default_service_key
         FROM triage_categories c JOIN services s ON s.id = c.default_service_id
         WHERE c.id = ? AND c.is_active = 1',
        [$categoryId]
    );
    if ($category === null) {
        return ['ok' => false, 'errors' => ['category_id' => 'Choose a valid emergency category.']];
    }

    $questions = db_all(
        'SELECT id, question_key, question_text FROM triage_questions WHERE category_id = ? AND is_active = 1 ORDER BY sort_order, id',
        [$categoryId]
    );
    $given = triage_normalise_answers($answers);
    $used = [];
    $missing = [];
    $questionText = [];
    foreach ($questions as $q) {
        $qid = (int) $q['id'];
        $questionText[$qid] = $q['question_text'];
        if (!array_key_exists($qid, $given)) {
            $missing[] = $qid;
        } else {
            $used[$qid] = $given[$qid];
        }
    }
    if ($missing) {
        return ['ok' => false, 'errors' => ['answers' => 'Answer every question (missing: ' . implode(', ', $missing) . ').']];
    }

    $rules = db_all(
        'SELECT r.*, s.service_key AS override_service_key
         FROM triage_rules r
         LEFT JOIN services s ON s.id = r.service_override_id
         WHERE r.category_id = ? AND r.is_active = 1
         ORDER BY r.rule_type, r.id',
        [$categoryId]
    );

    $score = 0;
    $baseScore = 0;
    $floor = null;
    $serviceId = (int) $category['default_service_id'];
    $serviceKey = $category['default_service_key'];
    $overrideScore = -1;
    $fired = [];
    $summary = [];

    foreach ($rules as $rule) {
        if ($rule['rule_type'] === 'base') {
            $baseScore += (int) $rule['score'];
            $score += (int) $rule['score'];
            array_unshift($summary, $rule['explanation']);
            continue;
        }
        $qid = $rule['question_id'] !== null ? (int) $rule['question_id'] : null;
        if ($qid === null || !array_key_exists($qid, $used)) {
            continue;
        }
        if ((bool) $used[$qid] !== ((int) $rule['trigger_answer'] === 1)) {
            continue;
        }
        $ruleScore = (int) $rule['score'];
        $score += $ruleScore;
        if ($rule['min_severity'] !== null && ($floor === null || triage_severity_rank($rule['min_severity']) > triage_severity_rank($floor))) {
            $floor = $rule['min_severity'];
        }
        if ($rule['service_override_id'] !== null && $ruleScore > $overrideScore) {
            $overrideScore = $ruleScore;
            $serviceId = (int) $rule['service_override_id'];
            $serviceKey = $rule['override_service_key'];
        }
        $fired[] = [
            'rule_id'          => (int) $rule['id'],
            'question_id'      => $qid,
            'question'         => $questionText[$qid] ?? null,
            'answer'           => $used[$qid] ? 'yes' : 'no',
            'score'            => $ruleScore,
            'min_severity'     => $rule['min_severity'],
            'service_override' => $rule['override_service_key'],
            'explanation'      => $rule['explanation'],
        ];
        $line = $rule['explanation'] . ' (' . ($ruleScore >= 0 ? '+' : '') . $ruleScore;
        if ($rule['min_severity'] !== null) {
            $line .= ', at least ' . $rule['min_severity'];
        }
        $summary[] = $line . ')';
    }

    $score = max(0, min(100, $score));
    $scoreSeverity = triage_severity_from_score($score);
    $severity = $scoreSeverity;
    if ($floor !== null && triage_severity_rank($floor) > triage_severity_rank($severity)) {
        $severity = $floor;
    }
    $summary[] = 'Total score ' . $score . ' = ' . $scoreSeverity
        . ($severity !== $scoreSeverity ? ', raised to ' . $severity . ' by a red flag' : '');

    return [
        'ok'                   => true,
        'category_id'          => (int) $category['id'],
        'category_key'         => $category['category_key'],
        'category_name'        => $category['name'],
        'score'                => $score,
        'severity'             => $severity,
        'required_service_id'  => $serviceId,
        'required_service_key' => $serviceKey,
        'answers'              => $used,
        'explanation'          => [
            'engine'           => 'rules-v1',
            'category'         => ['id' => (int) $category['id'], 'key' => $category['category_key'], 'name' => $category['name']],
            'base_score'       => $baseScore,
            'fired'            => $fired,
            'total_score'      => $score,
            'thresholds'       => triage_thresholds(),
            'score_severity'   => $scoreSeverity,
            'floor_severity'   => $floor,
            'severity'         => $severity,
            'required_service' => $serviceKey,
            'summary'          => $summary,
        ],
    ];
}

/** Store the yes/no answers of a case. */
function triage_save_answers(int $caseId, array $answers): void
{
    foreach ($answers as $questionId => $answer) {
        db_run(
            'INSERT INTO case_answers (case_id, question_id, answer) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE answer = VALUES(answer)',
            [$caseId, (int) $questionId, $answer ? 1 : 0]
        );
    }
}

/** Answers of a case with their question text, for the case detail view. */
function triage_case_answers(int $caseId): array
{
    return db_all(
        'SELECT q.id AS question_id, q.question_text, a.answer
         FROM case_answers a JOIN triage_questions q ON q.id = a.question_id
         WHERE a.case_id = ? ORDER BY q.sort_order, q.id',
        [$caseId]
    );
}

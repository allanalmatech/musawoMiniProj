<?php
/** Triage scoring: base scores, red flags, severity floors, service overrides, validation. */
$cases = [
    // [category, YES answers, expected score, severity, service]
    ['injury_trauma', [], 30, 'moderate', 'trauma'],
    ['injury_trauma', ['deformity', 'cannot_move'], 65, 'urgent', 'trauma'],
    ['injury_trauma', ['head_neck_back'], 55, 'urgent', 'trauma'],
    ['breathing_difficulty', [], 50, 'urgent', 'general'],
    ['breathing_difficulty', ['cannot_speak'], 85, 'critical', 'general'],
    ['chest_pain', ['after_chest_injury'], 65, 'urgent', 'trauma'],
    ['allergic_reaction', ['rash_spreading'], 50, 'urgent', 'general'],
    ['allergic_reaction', ['swelling_face_throat'], 80, 'critical', 'general'],
    ['mental_health_crisis', ['thoughts_self_harm'], 70, 'urgent', 'mental_health'],
    ['mental_health_crisis', ['already_harmed'], 85, 'critical', 'general'],
    ['fever_illness', [], 15, 'low', 'general'],
    ['fever_illness', ['fever_3_days'], 30, 'moderate', 'general'],
    ['fever_illness', ['stiff_neck'], 60, 'urgent', 'general'],
    ['fever_illness', ['confused_drowsy'], 80, 'critical', 'general'],
    ['other', ['life_in_danger'], 80, 'critical', 'general'],
    ['unconscious_fainting', ['not_breathing_normally', 'unresponsive', 'shaking'], 100, 'critical', 'general'],
];
foreach ($cases as [$cat, $yes, $score, $severity, $service]) {
    $r = triage_evaluate(category_id($cat), answers_for(category_id($cat), $yes));
    t($r['ok'] && $r['score'] === $score && $r['severity'] === $severity && $r['required_service_key'] === $service,
        sprintf('%s [%s] -> %d %s %s (got %s %s %s)', $cat, implode(',', $yes), $score, $severity, $service, $r['score'] ?? '-', $r['severity'] ?? '-', $r['required_service_key'] ?? '-'));
}

// A single life-threatening sign is critical even with a low total score (floor beats arithmetic)
db_run("UPDATE settings SET setting_value = '95' WHERE setting_key = 'triage_critical_min_score'");
settings_all(true);
$r = triage_evaluate(category_id('allergic_reaction'), answers_for(category_id('allergic_reaction'), ['swelling_face_throat']));
t($r['severity'] === 'critical' && $r['explanation']['score_severity'] === 'urgent', 'severity floor raises urgent score to critical');
db_run("UPDATE settings SET setting_value = '80' WHERE setting_key = 'triage_critical_min_score'");
settings_all(true);

// Explanation lists the rules that fired
$r = triage_evaluate(category_id('chest_pain'), answers_for(category_id('chest_pain'), ['pain_spreading', 'over_10_minutes']));
t(count($r['explanation']['fired']) === 2 && strpos(implode(' ', $r['explanation']['summary']), 'spreading') !== false, 'explanation lists fired rules');

// Validation
$all = answers_for(category_id('chest_pain'));
array_pop($all);
t(!triage_evaluate(category_id('chest_pain'), $all)['ok'], 'missing answer is rejected');
t(!triage_evaluate(9999, [])['ok'], 'unknown category is rejected');
t(triage_normalise_answers(['5' => 'yes', '6' => 'no', '7' => true, 'x' => 1]) === [5 => true, 6 => false, 7 => true], 'answer formats normalised');

// Inactive question is not required
$qid = (int) db_value("SELECT id FROM triage_questions WHERE question_key = 'over_10_minutes'");
db_run('UPDATE triage_questions SET is_active = 0 WHERE id = ?', [$qid]);
$partial = answers_for(category_id('chest_pain'));
unset($partial[$qid]);
t(triage_evaluate(category_id('chest_pain'), $partial)['ok'], 'inactive question no longer required');

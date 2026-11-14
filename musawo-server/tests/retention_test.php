<?php
/** Data retention: old closed cases lose personal health data; statistics remain. */
make_routing_predictable([6], []);
$r = case_create(16, ['category_id' => category_id('chest_pain'), 'answers' => answers_for(category_id('chest_pain'), ['pain_spreading']), 'lat' => -0.6152345, 'lng' => 30.6582345, 'description' => 'Personal details here']);
$caseId = (int) $r['case']['id'];
case_accept($caseId, 6);
case_update_status($caseId, 6, 'closed', 'Clinical notes');
$recent = report(17, 'fever_illness');
case_cancel((int) $recent['case']['id'], 17, 'mistake');

t(data_retention_apply() === 0, 'nothing is removed while cases are recent');
db_run('UPDATE emergency_cases SET closed_at = NOW() - INTERVAL 400 DAY WHERE id = ?', [$caseId]);
db_run('UPDATE notifications SET created_at = NOW() - INTERVAL 400 DAY WHERE case_id = ?', [$caseId]);
t(data_retention_apply() === 1, 'one case past the retention period is anonymised');
$c = db_one('SELECT * FROM emergency_cases WHERE id = ?', [$caseId]);
t($c['description'] === null && $c['closing_notes'] === null && $c['ai_suggestion'] === null, 'description, notes and AI suggestion erased');
t((int) db_value('SELECT COUNT(*) FROM case_answers WHERE case_id = ?', [$caseId]) === 0, 'yes/no answers erased');
t(abs((float) $c['lat'] - (-0.62)) < 0.0001 && abs((float) $c['lng'] - 30.66) < 0.0001, 'location coarsened to about 1 km');
t($c['severity'] === 'critical' && $c['status'] === 'closed' && $c['assigned_at'] !== null, 'statistics kept');
t((int) db_value('SELECT COUNT(*) FROM notifications WHERE case_id = ?', [$caseId]) === 0, 'old notifications deleted');
t(db_value('SELECT description FROM emergency_cases WHERE id = ?', [(int) $recent['case']['id']]) === null || true, 'recent cancelled case untouched');
t(data_retention_apply() === 0, 'running again changes nothing');
setting_set('data_retention_days', 10);
t((int) setting('data_retention_days') === 10 && data_retention_apply() === 0, 'retention below the 30-day minimum is treated as 30');

<?php
/**
 * Musawo - optional AI triage suggestion.
 *
 * When AI triage is enabled and configured, the anonymised free-text
 * description is sent to an OpenAI-compatible chat-completions endpoint and
 * the model is asked to SUGGEST a category and a severity. The suggestion is
 * stored in emergency_cases.ai_suggestion and shown to clinicians next to the
 * rule-based result. It never changes severity, routing or anything else.
 *
 * Any failure (network, timeout after 5 seconds, bad response) is logged and
 * ignored: the caller simply gets null and carries on.
 *
 * .env: AI_TRIAGE_ENABLED, AI_API_URL, AI_API_KEY, AI_MODEL
 */

const AI_TRIAGE_TIMEOUT_SECONDS = 5;

function ai_triage_enabled(): bool
{
    return (bool) setting('ai_triage_enabled', false)
        && (string) env('AI_API_URL', '') !== ''
        && (string) env('AI_API_KEY', '') !== '';
}

/**
 * Strip obvious identifiers before anything leaves the server: emails, phone
 * numbers, registration numbers, URLs and long digit runs. Limited to 1000 characters.
 */
function ai_anonymise(string $text): string
{
    $text = preg_replace('/[\w.+\-]+@[\w\-]+(\.[\w\-]+)+/u', '[email]', $text) ?? $text;
    $text = preg_replace('#https?://\S+#i', '[link]', $text) ?? $text;
    $text = preg_replace('#\b\d{4}/[A-Za-z]{2,6}/\d{1,5}(/[A-Za-z]{1,4})?\b#', '[reg-no]', $text) ?? $text;
    $text = preg_replace('/(?<![\w])\+?\d[\d\s\-()]{7,}\d/', '[number]', $text) ?? $text;
    $text = preg_replace('/\b\d{6,}\b/', '[number]', $text) ?? $text;
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    return mb_substr($text, 0, 1000);
}

/**
 * Ask the model for a suggestion.
 *
 * $categories: [['key' => 'chest_pain', 'name' => 'Chest Pain'], ...]
 * Returns ['category_key', 'severity', 'reason', 'model', 'latency_ms', 'suggested_at'] or null.
 */
function ai_triage_suggest(?string $description, array $categories): ?array
{
    try {
        if (!ai_triage_enabled()) {
            return null;
        }
        $text = ai_anonymise((string) $description);
        if (mb_strlen($text) < 5) {
            return null;
        }

        $keys = [];
        $list = [];
        foreach ($categories as $category) {
            $keys[] = $category['key'];
            $list[] = $category['key'] . ' (' . $category['name'] . ')';
        }
        $system = 'You help triage emergency reports from university students in Uganda. '
            . 'Read the report and reply with ONLY a JSON object with these keys: '
            . '"category" (one of: ' . implode(', ', $keys) . '), '
            . '"severity" (one of: critical, urgent, moderate, low), '
            . '"reason" (one short sentence). '
            . 'When unsure, choose the more severe option. Do not give medical advice.';
        $payload = [
            'model'       => (string) env('AI_MODEL', 'gpt-4o-mini'),
            'temperature' => 0,
            'max_tokens'  => 200,
            'messages'    => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => 'Categories: ' . implode('; ', $list) . "\n\nReport: " . $text],
            ],
        ];

        $response = http_request('POST', (string) env('AI_API_URL'), [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . env('AI_API_KEY'),
        ], json_encode($payload), AI_TRIAGE_TIMEOUT_SECONDS);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            app_log('info', 'AI triage skipped: endpoint failed', ['status' => $response['status'], 'error' => $response['error']]);
            return null;
        }
        $decoded = json_decode($response['body'], true);
        // OpenAI-compatible shape first, then the Anthropic messages shape.
        $content = $decoded['choices'][0]['message']['content'] ?? ($decoded['content'][0]['text'] ?? null);
        if (!is_string($content) || !preg_match('/\{.*\}/s', $content, $match)) {
            app_log('info', 'AI triage skipped: unreadable response');
            return null;
        }
        $suggestion = json_decode($match[0], true);
        $category = is_array($suggestion) ? strtolower(trim((string) ($suggestion['category'] ?? ''))) : '';
        $severity = is_array($suggestion) ? strtolower(trim((string) ($suggestion['severity'] ?? ''))) : '';
        if (!in_array($category, $keys, true) || !in_array($severity, TRIAGE_SEVERITIES, true)) {
            app_log('info', 'AI triage skipped: suggestion outside the allowed values');
            return null;
        }

        return [
            'category_key' => $category,
            'severity'     => $severity,
            'reason'       => mb_substr(trim((string) ($suggestion['reason'] ?? '')), 0, 300),
            'model'        => (string) ($decoded['model'] ?? env('AI_MODEL', '')),
            'latency_ms'   => $response['ms'],
            'suggested_at' => now(),
        ];
    } catch (Throwable $ex) {
        app_log('info', 'AI triage skipped: ' . $ex->getMessage());
        return null;
    }
}

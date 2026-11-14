<?php
/**
 * Musawo - rate limiting with fixed windows stored in MySQL (`rate_limits`).
 * Works on shared hosting: no Redis, APCu or file locks needed.
 *
 * Limits required by the specification:
 *   login           5 per minute per IP + email      (rate_limit_login)
 *   case creation   3 per 10 minutes per student     (rate_limit_case_create)
 *   API, global     120 per minute per token         (rate_limit_api_token)
 */

/**
 * Count one hit against $key. Atomic (single upsert).
 * Returns ['allowed' => bool, 'hits' => int, 'remaining' => int, 'retry_after' => seconds].
 */
function rate_limit_hit(string $key, int $max, int $windowSeconds): array
{
    $bucket = strlen($key) > 190 ? substr($key, 0, 140) . ':' . sha1($key) : $key;
    $now = time();
    $cutoff = $now - $windowSeconds; // a window that started at or before this has expired

    // Assignments run left to right: hits is decided from the old window_start,
    // then window_start is moved, then expires_at is derived from the new value.
    db_run(
        'INSERT INTO rate_limits (bucket_key, hits, window_start, expires_at)
         VALUES (?, 1, ?, ?)
         ON DUPLICATE KEY UPDATE
            hits = IF(window_start <= ?, 1, hits + 1),
            window_start = IF(window_start <= ?, ?, window_start),
            expires_at = window_start + ?',
        [$bucket, $now, $now + $windowSeconds, $cutoff, $cutoff, $now, $windowSeconds]
    );
    $row = db_one('SELECT hits, window_start FROM rate_limits WHERE bucket_key = ?', [$bucket]);
    $hits = (int) ($row['hits'] ?? 1);
    $windowStart = (int) ($row['window_start'] ?? $now);

    return [
        'allowed'     => $hits <= $max,
        'hits'        => $hits,
        'remaining'   => max(0, $max - $hits),
        'retry_after' => max(1, $windowStart + $windowSeconds - $now),
    ];
}

/** Forget a bucket (e.g. after a successful login). */
function rate_limit_clear(string $key): void
{
    $bucket = strlen($key) > 190 ? substr($key, 0, 140) . ':' . sha1($key) : $key;
    db_run('DELETE FROM rate_limits WHERE bucket_key = ?', [$bucket]);
}

/** API guard: count a hit and answer 429 when the limit is exceeded. */
function enforce_rate_limit(string $key, int $max, int $windowSeconds, string $message = 'Too many requests. Please wait and try again.'): void
{
    $result = rate_limit_hit($key, $max, $windowSeconds);
    if (!headers_sent()) {
        header('X-RateLimit-Limit: ' . $max);
        header('X-RateLimit-Remaining: ' . $result['remaining']);
    }
    if (!$result['allowed']) {
        if (!headers_sent()) {
            header('Retry-After: ' . $result['retry_after']);
        }
        json_error('rate_limited', $message, 429);
    }
}

function rate_limit_login_key(string $email): string
{
    return 'login:' . sha1(client_ip() . '|' . strtolower(trim($email)));
}

/** Login: 5 attempts per minute per IP + email. Returns the rate_limit_hit() result. */
function rate_limit_login(string $email): array
{
    return rate_limit_hit(rate_limit_login_key($email), 5, 60);
}

/** Case creation: 3 per 10 minutes per student (API). */
function rate_limit_case_create(int $studentId): void
{
    enforce_rate_limit(
        'case_create:' . $studentId,
        3,
        600,
        'You have reported several emergencies in a short time. If this is life-threatening, call the emergency number now.'
    );
}

/** Global API limit: 120 requests per minute per access token. */
function rate_limit_api_token(string $tokenId): void
{
    enforce_rate_limit('api:' . $tokenId, 120, 60);
}

/** Delete expired buckets. Called from cron. Returns the number of rows removed. */
function rate_limit_purge(): int
{
    return db_exec('DELETE FROM rate_limits WHERE expires_at < ?', [time()]);
}

<?php
/**
 * Musawo - Firebase Cloud Messaging through the HTTP v1 API.
 *
 * Authentication uses a service-account JSON file: a JWT is signed with the
 * account's private key (RS256, firebase/php-jwt), exchanged for an OAuth2
 * access token, and the token is cached in storage/cache/ until shortly
 * before it expires.
 *
 * .env: FCM_PROJECT_ID, FCM_SERVICE_ACCOUNT_PATH
 * Optional: FCM_API_BASE (default https://fcm.googleapis.com), used by the tests.
 */

use Firebase\JWT\JWT;

const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
/** Android notification channels created by the Flutter app. */
const FCM_CHANNEL_CASE_ALERTS = 'case_alerts';
const FCM_CHANNEL_GENERAL = 'musawo_general';

function fcm_configured(): bool
{
    $path = (string) env('FCM_SERVICE_ACCOUNT_PATH', '');
    return (string) env('FCM_PROJECT_ID', '') !== '' && $path !== '' && is_readable($path);
}

function fcm_cache_file(): string
{
    return storage_path('cache/fcm_access_token.json');
}

/** Forget the cached access token (after a 401 from FCM). */
function fcm_forget_token(): void
{
    @unlink(fcm_cache_file());
}

/**
 * OAuth2 access token for FCM, from the cache or freshly requested.
 * Returns null (and logs why) when a token cannot be obtained.
 */
function fcm_access_token(): ?string
{
    $cacheFile = fcm_cache_file();
    if (is_readable($cacheFile)) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['access_token']) && (int) ($cached['expires_at'] ?? 0) - 60 > time()) {
            return $cached['access_token'];
        }
    }

    $account = json_decode((string) @file_get_contents((string) env('FCM_SERVICE_ACCOUNT_PATH', '')), true);
    if (!is_array($account) || empty($account['client_email']) || empty($account['private_key'])) {
        app_log('error', 'FCM: the service-account file is missing or invalid');
        return null;
    }
    $tokenUri = (string) ($account['token_uri'] ?? 'https://oauth2.googleapis.com/token');
    $now = time();
    try {
        $assertion = JWT::encode([
            'iss'   => $account['client_email'],
            'scope' => FCM_SCOPE,
            'aud'   => $tokenUri,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ], $account['private_key'], 'RS256');
    } catch (Throwable $ex) {
        app_log('error', 'FCM: could not sign the service-account JWT: ' . $ex->getMessage());
        return null;
    }

    $response = http_request('POST', $tokenUri, ['Content-Type: application/x-www-form-urlencoded'], [
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion'  => $assertion,
    ], 10);
    $data = json_decode($response['body'], true);
    if ($response['status'] !== 200 || empty($data['access_token'])) {
        app_log('error', 'FCM: token request failed', ['status' => $response['status'], 'error' => $response['error'], 'body' => mb_substr($response['body'], 0, 300)]);
        return null;
    }

    $payload = json_encode(['access_token' => $data['access_token'], 'expires_at' => $now + (int) ($data['expires_in'] ?? 3600)]);
    $tmp = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $payload, LOCK_EX) !== false) {
        @chmod($tmp, 0600);
        @rename($tmp, $cacheFile);
    }
    return $data['access_token'];
}

/**
 * Build the FCM v1 message for one device.
 *
 * case_new is sent as a high-priority DATA-ONLY message with a short lifetime,
 * so the Flutter app itself builds the full-screen alert with Accept / Decline
 * buttons, even from the background. Other types also carry a notification
 * block so Android shows them when the app is not running.
 */
function fcm_build_message(string $deviceToken, string $platform, string $type, string $title, string $body, array $data): array
{
    $stringData = ['type' => $type, 'title' => $title, 'body' => $body];
    foreach ($data as $key => $value) {
        if ($value === null) {
            continue;
        }
        $stringData[(string) $key] = is_scalar($value) ? (string) $value : (string) json_encode($value);
    }

    $urgent = in_array($type, ['case_new', 'case_escalated', 'case_assigned', 'unassigned_alert'], true);
    $message = [
        'token' => $deviceToken,
        'data'  => $stringData,
        'android' => [
            'priority' => $urgent ? 'HIGH' : 'NORMAL',
            'ttl'      => $type === 'case_new' ? '120s' : '3600s',
        ],
        'apns' => [
            'headers' => ['apns-priority' => $urgent ? '10' : '5'],
            'payload' => ['aps' => [
                'alert' => ['title' => $title, 'body' => $body],
                'sound' => $type === 'case_new' ? 'case_alert.caf' : 'default',
                'content-available' => 1,
            ]],
        ],
    ];
    if ($type !== 'case_new') {
        $message['notification'] = ['title' => $title, 'body' => $body];
        $message['android']['notification'] = ['channel_id' => FCM_CHANNEL_GENERAL];
    }
    return ['message' => $message];
}

/**
 * Send one push message.
 *
 * Returns ['ok' => bool, 'status' => int, 'message_id' => ?string, 'error_code' => ?string,
 *          'invalid_token' => bool (remove the device token), 'retryable' => bool, 'response' => string].
 */
function fcm_send(string $deviceToken, string $platform, string $type, string $title, string $body, array $data = []): array
{
    $result = ['ok' => false, 'status' => 0, 'message_id' => null, 'error_code' => null, 'invalid_token' => false, 'retryable' => false, 'response' => ''];

    if (!fcm_configured()) {
        $result['error_code'] = 'not_configured';
        $result['response'] = 'FCM is not configured (FCM_PROJECT_ID / FCM_SERVICE_ACCOUNT_PATH).';
        return $result;
    }

    $url = rtrim((string) env('FCM_API_BASE', 'https://fcm.googleapis.com'), '/')
        . '/v1/projects/' . rawurlencode((string) env('FCM_PROJECT_ID')) . '/messages:send';
    $payload = json_encode(fcm_build_message($deviceToken, $platform, $type, $title, $body, $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $accessToken = fcm_access_token();
        if ($accessToken === null) {
            $result['error_code'] = 'auth_failed';
            $result['response'] = 'Could not obtain an FCM access token.';
            $result['retryable'] = true;
            return $result;
        }
        $response = http_request('POST', $url, [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json; charset=utf-8',
        ], $payload, 10);
        if ($response['status'] === 401 && $attempt === 1) {
            fcm_forget_token(); // expired or revoked token: get a new one and try once more
            continue;
        }
        break;
    }

    $result['status'] = $response['status'];
    $result['response'] = mb_substr($response['body'] !== '' ? $response['body'] : (string) $response['error'], 0, 1000);
    $decoded = json_decode($response['body'], true);

    if ($response['status'] === 200 && is_array($decoded) && !empty($decoded['name'])) {
        $result['ok'] = true;
        $result['message_id'] = (string) $decoded['name'];
        return $result;
    }

    $errorCode = null;
    foreach ((array) ($decoded['error']['details'] ?? []) as $detail) {
        if (!empty($detail['errorCode'])) {
            $errorCode = (string) $detail['errorCode'];
            break;
        }
    }
    $errorCode = $errorCode ?? (string) ($decoded['error']['status'] ?? ($response['status'] === 0 ? 'network_error' : 'http_' . $response['status']));
    $errorMessage = strtolower((string) ($decoded['error']['message'] ?? ''));
    $result['error_code'] = $errorCode;

    // The token is dead: the app was uninstalled or the token was replaced.
    $result['invalid_token'] = $errorCode === 'UNREGISTERED'
        || $response['status'] === 404
        || ($errorCode === 'INVALID_ARGUMENT' && strpos($errorMessage, 'registration token') !== false);
    // Temporary problems worth another attempt.
    $result['retryable'] = !$result['invalid_token']
        && ($response['status'] === 0 || $response['status'] === 429 || $response['status'] >= 500 || $response['status'] === 401);

    return $result;
}

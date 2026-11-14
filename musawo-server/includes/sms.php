<?php
/**
 * Musawo - SMS through the Africa's Talking messaging API.
 *
 * .env: AT_USERNAME ("sandbox" selects the sandbox host), AT_API_KEY, AT_SENDER_ID, SMS_ENABLED
 * Optional: AT_API_URL to override the endpoint (used by the tests).
 *
 * SMS is the fallback channel when a push cannot be delivered or a doctor
 * does not open a new-case alert in time.
 */

function sms_configured(): bool
{
    return (string) env('AT_USERNAME', '') !== '' && (string) env('AT_API_KEY', '') !== '';
}

/** SMS is sent only when it is switched on (Settings or SMS_ENABLED) and configured. */
function sms_enabled(): bool
{
    return (bool) setting('sms_enabled', false) && sms_configured();
}

function sms_endpoint(): string
{
    $override = (string) env('AT_API_URL', '');
    if ($override !== '') {
        return $override;
    }
    return strtolower((string) env('AT_USERNAME', '')) === 'sandbox'
        ? 'https://api.sandbox.africastalking.com/version1/messaging'
        : 'https://api.africastalking.com/version1/messaging';
}

/**
 * Send one SMS.
 *
 * Returns ['ok' => bool, 'skipped' => bool, 'status' => int, 'message_id' => ?string,
 *          'error_code' => ?string, 'retryable' => bool, 'response' => string].
 * 'skipped' is true when SMS is switched off or not configured (nothing was sent).
 */
function sms_send(string $toPhone, string $message): array
{
    $result = ['ok' => false, 'skipped' => false, 'status' => 0, 'message_id' => null, 'error_code' => null, 'retryable' => false, 'response' => ''];

    if (!sms_enabled()) {
        $result['skipped'] = true;
        $result['error_code'] = 'sms_disabled';
        $result['response'] = 'SMS is switched off or Africa\'s Talking is not configured.';
        return $result;
    }
    $to = normalize_phone($toPhone);
    if ($to === null) {
        $result['error_code'] = 'invalid_phone';
        $result['response'] = 'The phone number is not valid.';
        return $result;
    }

    $fields = [
        'username' => (string) env('AT_USERNAME'),
        'to'       => $to,
        'message'  => mb_substr($message, 0, 459), // at most three concatenated SMS parts
    ];
    $sender = (string) env('AT_SENDER_ID', '');
    if ($sender !== '') {
        $fields['from'] = $sender;
    }

    $response = http_request('POST', sms_endpoint(), [
        'apiKey: ' . env('AT_API_KEY'),
        'Accept: application/json',
        'Content-Type: application/x-www-form-urlencoded',
    ], $fields, 10);

    $result['status'] = $response['status'];
    $result['response'] = mb_substr($response['body'] !== '' ? $response['body'] : (string) $response['error'], 0, 1000);

    $decoded = json_decode($response['body'], true);
    $recipient = $decoded['SMSMessageData']['Recipients'][0] ?? null;
    if ($response['status'] >= 200 && $response['status'] < 300 && is_array($recipient)) {
        // 100 Processed, 101 Sent, 102 Queued are the success codes.
        $code = (int) ($recipient['statusCode'] ?? 0);
        if (in_array($code, [100, 101, 102], true)) {
            $result['ok'] = true;
            $result['message_id'] = isset($recipient['messageId']) ? (string) $recipient['messageId'] : null;
            return $result;
        }
        $result['error_code'] = 'at_' . $code;
        // 500 Internal server error, 501 Gateway error, 502 Rejected by gateway
        $result['retryable'] = in_array($code, [500, 501, 502], true);
        return $result;
    }

    $result['error_code'] = $response['status'] === 0 ? 'network_error' : 'http_' . $response['status'];
    $result['retryable'] = $response['status'] === 0 || $response['status'] === 429 || $response['status'] >= 500;
    return $result;
}

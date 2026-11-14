<?php
/**
 * Musawo - JSON API responses and request parsing.
 *
 * Envelope: { "success": bool, "data": ..., "error": { "code", "message", "fields" } }
 */

function json_response(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

/** Success response. */
function json_ok($data = null, int $status = 200): void
{
    json_response(['success' => true, 'data' => $data, 'error' => null], $status);
}

/** Error response. $fields maps field name => message for validation errors. */
function json_error(string $code, string $message, int $status = 400, ?array $fields = null): void
{
    $error = ['code' => $code, 'message' => $message];
    if ($fields) {
        $error['fields'] = $fields;
    }
    json_response(['success' => false, 'data' => null, 'error' => $error], $status);
}

/** 422 with field errors. */
function json_validation_error(array $fields, string $message = 'Please correct the highlighted fields.'): void
{
    json_error('validation_failed', $message, 422, $fields);
}

/** Success response for list endpoints: data = { items, pagination }. */
function json_paginated(array $items, int $total, int $page, int $perPage): void
{
    json_ok(['items' => $items, 'pagination' => pagination_meta($total, $page, $perPage)]);
}

/**
 * Request body as an array. JSON bodies are decoded; form and multipart bodies
 * come from $_POST. Invalid JSON ends the request with 400.
 */
function request_data(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
    if (strpos($contentType, 'application/json') !== false) {
        $raw = (string) file_get_contents('php://input');
        if (trim($raw) === '') {
            return $data = [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            json_error('invalid_json', 'The request body is not valid JSON.', 400);
        }
        return $data = $decoded;
    }
    if (in_array(request_method(), ['PUT', 'PATCH', 'DELETE'], true) && strpos($contentType, 'application/x-www-form-urlencoded') !== false) {
        parse_str((string) file_get_contents('php://input'), $parsed);
        return $data = $parsed;
    }
    return $data = $_POST;
}

/**
 * CORS for the API. Only origins listed in CORS_ORIGINS (comma-separated) are
 * allowed. Native mobile apps send no Origin header and are not affected.
 * Answers preflight (OPTIONS) requests and exits.
 */
function cors_headers(): void
{
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $allowed = array_filter(array_map('trim', explode(',', (string) env('CORS_ORIGINS', ''))));
    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');
        header('Access-Control-Max-Age: 600');
    }
    if (request_method() === 'OPTIONS') {
        http_response_code($origin !== '' && !in_array($origin, $allowed, true) ? 403 : 204);
        exit;
    }
}

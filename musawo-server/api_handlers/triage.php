<?php
/**
 * API handlers: triage configuration for the report-emergency form.
 */

/** GET /triage/categories (each category with its yes/no questions) */
function api_triage_categories(array $params): void
{
    json_ok([
        'categories'        => triage_categories_with_questions(),
        'emergency_numbers' => emergency_numbers(),
        'sms_number'        => (string) setting('musawo_sms_number', ''),
    ]);
}

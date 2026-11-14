<?php
/**
 * Musawo - input validation.
 *
 * [$clean, $errors] = validate($input, [
 *     'email'    => 'required|email|max:190',
 *     'phone'    => 'required|phone',
 *     'type'     => 'required|in:hospital,clinic,health_centre',
 *     'lat'      => 'required|lat',
 *     'services' => 'array',
 * ]);
 *
 * Rules: required, nullable, string, email, phone, int, numeric, bool, min:n,
 * max:n, in:a,b,c, lat, lng, password, date, time, array, same:field.
 * $clean holds trimmed, normalised values (emails lower-cased, phones in E.164,
 * ints/bools cast). Optional fields that were left empty come back as null
 * (or [] for arrays). $errors maps field => message and is empty on success.
 */
function validate(array $input, array $rules, array $labels = []): array
{
    $clean = [];
    $errors = [];

    foreach ($rules as $field => $ruleSet) {
        $ruleList = is_array($ruleSet) ? $ruleSet : explode('|', (string) $ruleSet);
        $label = $labels[$field] ?? humanize($field);
        $value = $input[$field] ?? null;
        if (is_string($value)) {
            $value = trim($value);
        }
        $isArrayRule = in_array('array', $ruleList, true);
        $isBoolRule = in_array('bool', $ruleList, true);

        $isEmpty = $value === null || $value === '' || $value === [];
        if ($isEmpty) {
            if (in_array('required', $ruleList, true)) {
                $errors[$field] = $label . ' is required.';
            } else {
                $clean[$field] = $isArrayRule ? [] : ($isBoolRule ? false : null);
            }
            continue;
        }

        foreach ($ruleList as $rule) {
            $param = null;
            if (strpos($rule, ':') !== false) {
                [$rule, $param] = explode(':', $rule, 2);
            }
            $error = validate_rule($rule, $param, $value, $label, $input);
            if ($error !== null) {
                $errors[$field] = $error;
                break;
            }
        }
        if (!isset($errors[$field])) {
            $clean[$field] = $value;
        }
    }

    return [$clean, $errors];
}

/**
 * Apply one rule. Returns an error message or null. $value is passed by
 * reference so a rule can normalise it (cast, lower-case, E.164...).
 */
function validate_rule(string $rule, ?string $param, &$value, string $label, array $input): ?string
{
    switch ($rule) {
        case 'required':
        case 'nullable':
            return null;

        case 'string':
            if (!is_scalar($value)) {
                return $label . ' must be text.';
            }
            $value = (string) $value;
            return null;

        case 'email':
            if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                return 'Enter a valid email address.';
            }
            $value = strtolower($value);
            return null;

        case 'phone':
            $phone = is_scalar($value) ? normalize_phone((string) $value) : null;
            if ($phone === null) {
                return 'Enter a valid phone number, for example +256772123456.';
            }
            $value = $phone;
            return null;

        case 'int':
            if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                return $label . ' must be a whole number.';
            }
            $value = (int) $value;
            return null;

        case 'numeric':
            if (!is_numeric($value)) {
                return $label . ' must be a number.';
            }
            $value = $value + 0;
            return null;

        case 'bool':
            $bool = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($bool === null) {
                return $label . ' must be yes or no.';
            }
            $value = $bool;
            return null;

        case 'min':
            $min = (float) $param;
            if (is_array($value)) {
                return count($value) < $min ? $label . ' needs at least ' . (int) $min . ' item(s).' : null;
            }
            if (is_int($value) || is_float($value)) {
                return $value < $min ? $label . ' must be at least ' . $param . '.' : null;
            }
            return mb_strlen((string) $value) < $min ? $label . ' must be at least ' . (int) $min . ' characters.' : null;

        case 'max':
            $max = (float) $param;
            if (is_array($value)) {
                return count($value) > $max ? $label . ' allows at most ' . (int) $max . ' item(s).' : null;
            }
            if (is_int($value) || is_float($value)) {
                return $value > $max ? $label . ' must be at most ' . $param . '.' : null;
            }
            return mb_strlen((string) $value) > $max ? $label . ' must be at most ' . (int) $max . ' characters.' : null;

        case 'in':
            $allowed = explode(',', (string) $param);
            if (!is_scalar($value) || !in_array((string) $value, $allowed, true)) {
                return $label . ' is not a valid choice.';
            }
            $value = (string) $value;
            return null;

        case 'lat':
            if (!is_numeric($value) || $value < -90 || $value > 90) {
                return 'Latitude must be between -90 and 90.';
            }
            $value = round((float) $value, 7);
            return null;

        case 'lng':
            if (!is_numeric($value) || $value < -180 || $value > 180) {
                return 'Longitude must be between -180 and 180.';
            }
            $value = round((float) $value, 7);
            return null;

        case 'password':
            if (!is_string($value) || mb_strlen($value) < 8) {
                return 'Password must be at least 8 characters.';
            }
            if (strlen($value) > 128) {
                return 'Password must be at most 128 characters.';
            }
            if (!preg_match('/[A-Za-z]/', $value) || !preg_match('/\d/', $value)) {
                return 'Password must contain at least one letter and one number.';
            }
            return null;

        case 'date':
            $d = is_string($value) ? DateTime::createFromFormat('Y-m-d', $value) : false;
            if ($d === false || $d->format('Y-m-d') !== $value) {
                return $label . ' must be a date in the format YYYY-MM-DD.';
            }
            return null;

        case 'time':
            if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $value)) {
                return $label . ' must be a time in the format HH:MM.';
            }
            $value = strlen($value) === 5 ? $value . ':00' : $value;
            return null;

        case 'array':
            return is_array($value) ? null : $label . ' must be a list.';

        case 'same':
            $other = $input[(string) $param] ?? null;
            return (string) $value === (string) (is_string($other) ? trim($other) : $other) ? null : $label . ' does not match.';
    }

    throw new InvalidArgumentException('Unknown validation rule: ' . $rule);
}

/** Keep only positive integer ids from a submitted list (e.g. service ids). */
function clean_id_list($values): array
{
    if (!is_array($values)) {
        return [];
    }
    $ids = [];
    foreach ($values as $v) {
        if (filter_var($v, FILTER_VALIDATE_INT) !== false && (int) $v > 0) {
            $ids[(int) $v] = (int) $v;
        }
    }
    return array_values($ids);
}

<?php

declare(strict_types=1);

namespace BillMaster\Validation;

final class Validator
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $ruleList) {
            $ruleParts = is_array($ruleList) ? $ruleList : explode('|', (string) $ruleList);
            $value = $data[$field] ?? null;
            $isRequired = in_array('required', $ruleParts, true);

            if ($value === null || $value === '') {
                if ($isRequired) {
                    $errors[$field][] = "{$field} is required.";
                }
                continue;
            }

            foreach ($ruleParts as $rule) {
                if ($rule === 'required') {
                    continue;
                }
                if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field][] = "{$field} must be a valid email address.";
                } elseif ($rule === 'numeric' && !is_numeric($value)) {
                    $errors[$field][] = "{$field} must be numeric.";
                } elseif ($rule === 'integer' && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $errors[$field][] = "{$field} must be an integer.";
                } elseif ($rule === 'array' && !is_array($value)) {
                    $errors[$field][] = "{$field} must be an array.";
                } elseif (str_starts_with($rule, 'min:')) {
                    $min = (int) substr($rule, 4);
                    if (is_string($value) && mb_strlen($value) < $min) {
                        $errors[$field][] = "{$field} must be at least {$min} characters.";
                    } elseif (is_numeric($value) && (float) $value < $min && !is_string($value)) {
                        $errors[$field][] = "{$field} must be at least {$min}.";
                    }
                } elseif (str_starts_with($rule, 'max:')) {
                    $max = (int) substr($rule, 4);
                    if (is_string($value) && mb_strlen($value) > $max) {
                        $errors[$field][] = "{$field} must not exceed {$max} characters.";
                    }
                } elseif (str_starts_with($rule, 'in:')) {
                    $allowed = explode(',', substr($rule, 3));
                    if (!in_array((string) $value, $allowed, true)) {
                        $errors[$field][] = "{$field} must be one of: " . implode(', ', $allowed) . '.';
                    }
                } elseif ($rule === 'gstin') {
                    $gstin = strtoupper(trim((string) $value));
                    if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
                        $errors[$field][] = "{$field} must be a valid 15-character GSTIN.";
                    }
                } elseif ($rule === 'date') {
                    $dt = \DateTimeImmutable::createFromFormat('Y-m-d', (string) $value);
                    if (!$dt || $dt->format('Y-m-d') !== (string) $value) {
                        $errors[$field][] = "{$field} must be a valid date (YYYY-MM-DD).";
                    }
                }
            }
        }

        return $errors;
    }

    public static function sanitizeString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        return trim(strip_tags($value));
    }
}

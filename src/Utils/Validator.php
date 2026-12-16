<?php

declare(strict_types=1);

namespace App\Utils;

use MongoDB\BSON\ObjectId;
use Throwable;

/**
 * Utilidades de validacion y sanitizacion de datos de entrada.
 */
final class Validator
{
    public static function required(array $data, array $fields): array
    {
        $missing = [];
        foreach ($fields as $field) {
            if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    public static function cleanString(?string $value, int $maxLength = 500): string
    {
        $clean = trim((string)$value);
        if (mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }
        return $clean;
    }

    public static function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function isValidObjectId(string $id): bool
    {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return false;
        }
        try {
            new ObjectId($id);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function toObjectId(string $id): ObjectId
    {
        return new ObjectId($id);
    }
}

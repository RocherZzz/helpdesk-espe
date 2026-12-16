<?php

declare(strict_types=1);

namespace App\Utils;

/**
 * Estandariza las respuestas JSON de la API RESTful.
 */
final class Response
{
    public static function json(mixed $data, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }

        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function success(mixed $data = null, string $message = 'Operacion exitosa', int $status = 200): never
    {
        self::json([
            'ok' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error(string $message, int $status = 400, array $details = []): never
    {
        $payload = [
            'ok' => false,
            'error' => $message,
        ];
        if ($details !== []) {
            $payload['details'] = $details;
        }
        self::json($payload, $status);
    }

    public static function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            self::error('Cuerpo JSON invalido', 400);
        }

        return $decoded;
    }
}

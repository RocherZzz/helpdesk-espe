<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Config\Env;
use App\Models\UserModel;
use App\Utils\Response;

/**
 * Gestiona sesiones seguras PHP, autenticacion y control de permisos por rol.
 */
final class AuthMiddleware
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $sessionDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'sessions';
        if (!is_dir($sessionDir)) {
            @mkdir($sessionDir, 0775, true);
        }
        if (is_dir($sessionDir) && is_writable($sessionDir)) {
            session_save_path($sessionDir);
        }

        $name = (string)Env::get('SESSION_NAME', 'HELPDESK_ESPE_SESS');
        $lifetime = Env::int('SESSION_LIFETIME', 7200);
        $secure = Env::bool('SESSION_SECURE', false);

        session_name($name);
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path'     => '/',
            'httponly' => true,
            'secure'   => $secure,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public static function currentUser(): ?array
    {
        self::startSession();
        $user = $_SESSION['user'] ?? null;
        return is_array($user) ? $user : null;
    }

    public static function requireAuth(): array
    {
        $user = self::currentUser();
        if ($user === null) {
            Response::error('No autenticado. Inicie sesión para continuar.', 401);
        }
        return $user;
    }

    public static function requireRole(string ...$roles): array
    {
        $user = self::requireAuth();
        if (!in_array($user['rol'] ?? '', $roles, true)) {
            Response::error('Acceso denegado. No tiene permisos para esta acción.', 403);
        }
        return $user;
    }

    public static function requireAdminTecnico(): array
    {
        return self::requireRole(UserModel::ROL_ADMIN_TECNICO);
    }

    public static function loginUser(array $user): void
    {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION['user'] = UserModel::sanitizeForSession($user);
    }

    public static function logoutUser(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'] ?? '',
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }
        session_destroy();
    }
}

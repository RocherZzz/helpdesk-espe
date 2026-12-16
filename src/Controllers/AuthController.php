<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\UserModel;
use App\Utils\Response;
use App\Utils\Validator;

/**
 * Controlador de autenticacion (login, logout, sesion actual).
 */
final class AuthController
{
    public static function login(): never
    {
        $body = Response::readJsonBody();
        $missing = Validator::required($body, ['email', 'password']);
        if ($missing !== []) {
            Response::error('Debe ingresar correo y contraseña.', 400, ['campos_faltantes' => $missing]);
        }

        $email = (string)$body['email'];
        $password = (string)$body['password'];

        if (!Validator::isValidEmail($email)) {
            Response::error('Formato de correo inválido.', 400);
        }

        $user = UserModel::findByEmail($email);
        if ($user === null || !password_verify($password, (string)($user['password_hash'] ?? ''))) {
            Response::error('Credenciales incorrectas.', 401);
        }

        if (empty($user['activo'])) {
            Response::error('Su cuenta se encuentra desactivada. Contacte al administrador.', 403);
        }

        AuthMiddleware::loginUser($user);
        Response::success(AuthMiddleware::currentUser(), 'Inicio de sesión exitoso.', 200);
    }

    public static function logout(): never
    {
        AuthMiddleware::logoutUser();
        Response::success(null, 'Sesión cerrada correctamente.', 200);
    }

    public static function me(): never
    {
        $user = AuthMiddleware::requireAuth();
        Response::success($user, 'Sesión activa.', 200);
    }
}

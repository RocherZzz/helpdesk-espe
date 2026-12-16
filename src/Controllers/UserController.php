<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\UserModel;
use App\Utils\Response;
use App\Utils\Validator;

/**
 * Controlador de usuarios y administracion de tecnicos (solo rol admin_tecnico).
 */
final class UserController
{
    public static function index(): never
    {
        AuthMiddleware::requireAdminTecnico();
        $rol = $_GET['rol'] ?? null;
        $soloActivos = isset($_GET['activo']) ? filter_var($_GET['activo'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;

        $users = UserModel::listAll($rol, $soloActivos);
        Response::success($users, 'Listado de usuarios obtenido.', 200);
    }

    public static function store(): never
    {
        AuthMiddleware::requireAdminTecnico();
        $body = Response::readJsonBody();

        $missing = Validator::required($body, ['nombre', 'email', 'password', 'rol']);
        if ($missing !== []) {
            Response::error('Faltan campos obligatorios.', 400, ['campos_faltantes' => $missing]);
        }

        $email = (string)$body['email'];
        if (!Validator::isValidEmail($email)) {
            Response::error('Correo electrónico inválido.', 400);
        }

        $rol = (string)$body['rol'];
        if (!in_array($rol, UserModel::ROLES_VALIDOS, true)) {
            Response::error('Rol no permitido. Solo se permiten admin_tecnico o usuario_final.', 400);
        }

        if (mb_strlen((string)$body['password']) < 6) {
            Response::error('La contraseña debe tener al menos 6 caracteres.', 400);
        }

        if (UserModel::findByEmail($email) !== null) {
            Response::error('Ya existe un usuario registrado con ese correo.', 409);
        }

        $user = UserModel::create($body);
        Response::success($user, 'Usuario registrado correctamente.', 201);
    }

    public static function update(string $id): never
    {
        AuthMiddleware::requireAdminTecnico();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de usuario inválido.', 400);
        }

        $existing = UserModel::findById($id);
        if ($existing === null) {
            Response::error('Usuario no encontrado.', 404);
        }

        $body = Response::readJsonBody();
        if (isset($body['rol']) && !in_array($body['rol'], UserModel::ROLES_VALIDOS, true)) {
            Response::error('Rol inválido.', 400);
        }

        if (!empty($body['password']) && mb_strlen((string)$body['password']) < 6) {
            Response::error('La contraseña debe tener al menos 6 caracteres.', 400);
        }

        $updated = UserModel::update($id, $body);
        Response::success($updated, 'Usuario actualizado.', 200);
    }

    public static function toggleActive(string $id): never
    {
        $actor = AuthMiddleware::requireAdminTecnico();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de usuario inválido.', 400);
        }

        if (($actor['id'] ?? '') === $id) {
            Response::error('No puede desactivar su propia cuenta en sesión.', 400);
        }

        $existing = UserModel::findById($id);
        if ($existing === null) {
            Response::error('Usuario no encontrado.', 404);
        }

        $body = Response::readJsonBody();
        $nuevoEstado = array_key_exists('activo', $body)
            ? (bool)$body['activo']
            : !((bool)($existing['activo'] ?? true));

        $updated = UserModel::update($id, ['activo' => $nuevoEstado]);
        Response::success($updated, $nuevoEstado ? 'Usuario activado.' : 'Usuario desactivado.', 200);
    }
}

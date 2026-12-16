<?php

declare(strict_types=1);

namespace App\Models;

use App\Config\Database;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;

/**
 * Modelo de usuarios (roles permitidos: admin_tecnico y usuario_final).
 */
final class UserModel extends BaseModel
{
    public const ROL_ADMIN_TECNICO = 'admin_tecnico';
    public const ROL_USUARIO_FINAL = 'usuario_final';
    public const ROLES_VALIDOS = [self::ROL_ADMIN_TECNICO, self::ROL_USUARIO_FINAL];

    private static function collection(): Collection
    {
        return Database::collection('usuarios');
    }

    public static function ensureIndexes(): void
    {
        self::collection()->createIndex(['email' => 1], ['unique' => true]);
        self::collection()->createIndex(['rol' => 1, 'activo' => 1]);
    }

    public static function findByEmail(string $email): ?array
    {
        $doc = self::collection()->findOne(['email' => mb_strtolower(trim($email))]);
        return $doc ? self::normalize($doc) : null;
    }

    public static function findById(string $id): ?array
    {
        $doc = self::collection()->findOne(['_id' => new ObjectId($id)]);
        return $doc ? self::normalize($doc) : null;
    }

    public static function listAll(?string $rol = null, ?bool $soloActivos = null): array
    {
        $filter = [];
        if ($rol !== null && $rol !== '') {
            $filter['rol'] = $rol;
        }
        if ($soloActivos !== null) {
            $filter['activo'] = $soloActivos;
        }

        $cursor = self::collection()->find($filter, [
            'projection' => ['password_hash' => 0],
            'sort' => ['nombre' => 1],
        ]);

        $items = [];
        foreach ($cursor as $doc) {
            $items[] = self::normalize($doc);
        }
        return $items;
    }

    public static function create(array $data): array
    {
        $now = new UTCDateTime();
        $doc = [
            'nombre'         => trim($data['nombre']),
            'email'          => mb_strtolower(trim($data['email'])),
            'password_hash'  => password_hash($data['password'], PASSWORD_BCRYPT),
            'rol'            => $data['rol'],
            'departamento'   => trim($data['departamento'] ?? 'General'),
            'activo'         => (bool)($data['activo'] ?? true),
            'creado_en'      => $now,
            'actualizado_en' => $now,
        ];

        $result = self::collection()->insertOne($doc);
        $created = self::findById((string)$result->getInsertedId());
        if ($created !== null) {
            unset($created['password_hash']);
        }
        return $created ?? [];
    }

    public static function update(string $id, array $fields): ?array
    {
        $update = ['$set' => ['actualizado_en' => new UTCDateTime()]];
        foreach (['nombre', 'departamento', 'rol', 'activo'] as $key) {
            if (array_key_exists($key, $fields)) {
                $update['$set'][$key] = $fields[$key];
            }
        }
        if (!empty($fields['password'])) {
            $update['$set']['password_hash'] = password_hash($fields['password'], PASSWORD_BCRYPT);
        }

        self::collection()->updateOne(['_id' => new ObjectId($id)], $update);
        $updated = self::findById($id);
        if ($updated !== null) {
            unset($updated['password_hash']);
        }
        return $updated;
    }

    public static function sanitizeForSession(array $user): array
    {
        unset($user['password_hash']);
        return $user;
    }
}

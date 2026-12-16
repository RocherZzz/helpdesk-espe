<?php

declare(strict_types=1);

namespace App\Models;

use App\Config\Database;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;

/**
 * Modelo de activos tecnologicos en MongoDB.
 */
final class AssetModel extends BaseModel
{
    public const CATEGORIAS = ['Laptop', 'Impresora', 'Proyector', 'Switch', 'Otro'];
    public const ESTADOS = ['Operativo', 'En Mantenimiento', 'De Baja'];

    private static function collection(): Collection
    {
        return Database::collection('activos');
    }

    public static function ensureIndexes(): void
    {
        self::collection()->createIndex(['codigo' => 1], ['unique' => true]);
        self::collection()->createIndex(['numero_serie' => 1], ['unique' => true]);
        self::collection()->createIndex(['categoria' => 1, 'estado' => 1]);
    }

    public static function listAll(array $filters = []): array
    {
        $query = [];
        if (!empty($filters['categoria'])) {
            $query['categoria'] = $filters['categoria'];
        }
        if (!empty($filters['estado'])) {
            $query['estado'] = $filters['estado'];
        }
        if (!empty($filters['q'])) {
            $regex = ['$regex' => preg_quote(trim($filters['q']), '/'), '$options' => 'i'];
            $query['$or'] = [
                ['codigo' => $regex],
                ['nombre' => $regex],
                ['marca' => $regex],
                ['modelo' => $regex],
                ['numero_serie' => $regex],
                ['ubicacion' => $regex],
            ];
        }

        $cursor = self::collection()->find($query, ['sort' => ['fecha_registro' => -1]]);
        $items = [];
        foreach ($cursor as $doc) {
            $items[] = self::normalize($doc);
        }
        return $items;
    }

    public static function findById(string $id): ?array
    {
        $doc = self::collection()->findOne(['_id' => new ObjectId($id)]);
        return $doc ? self::normalize($doc) : null;
    }

    public static function findByCodigo(string $codigo): ?array
    {
        $doc = self::collection()->findOne(['codigo' => mb_strtoupper(trim($codigo))]);
        return $doc ? self::normalize($doc) : null;
    }

    public static function findByNumeroSerie(string $serie): ?array
    {
        $doc = self::collection()->findOne(['numero_serie' => trim($serie)]);
        return $doc ? self::normalize($doc) : null;
    }

    public static function create(array $data): array
    {
        $now = new UTCDateTime();
        $doc = [
            'codigo'         => mb_strtoupper(trim($data['codigo'])),
            'nombre'         => trim($data['nombre']),
            'categoria'      => $data['categoria'],
            'marca'          => trim($data['marca']),
            'modelo'         => trim($data['modelo']),
            'numero_serie'   => trim($data['numero_serie']),
            'ubicacion'      => trim($data['ubicacion']),
            'estado'         => $data['estado'] ?? 'Operativo',
            'qr_path'        => $data['qr_path'] ?? '',
            'fecha_registro' => $now,
            'actualizado_en' => $now,
        ];

        $result = self::collection()->insertOne($doc);
        return self::findById((string)$result->getInsertedId()) ?? [];
    }

    public static function update(string $id, array $fields): ?array
    {
        $set = ['actualizado_en' => new UTCDateTime()];
        foreach (['nombre', 'categoria', 'marca', 'modelo', 'numero_serie', 'ubicacion', 'estado', 'qr_path'] as $key) {
            if (array_key_exists($key, $fields)) {
                $set[$key] = is_string($fields[$key]) ? trim($fields[$key]) : $fields[$key];
            }
        }
        if (array_key_exists('codigo', $fields)) {
            $set['codigo'] = mb_strtoupper(trim((string)$fields['codigo']));
        }

        self::collection()->updateOne(['_id' => new ObjectId($id)], ['$set' => $set]);
        return self::findById($id);
    }

    public static function delete(string $id): bool
    {
        $res = self::collection()->deleteOne(['_id' => new ObjectId($id)]);
        return $res->getDeletedCount() > 0;
    }

    public static function generateNextCodigo(string $categoria): string
    {
        $prefijo = match ($categoria) {
            'Laptop'    => 'LAP',
            'Impresora' => 'IMP',
            'Proyector' => 'PRO',
            'Switch'    => 'SWT',
            default     => 'OTR',
        };
        $count = self::collection()->countDocuments(['categoria' => $categoria]);
        do {
            $count++;
            $codigo = sprintf('ACT-%s-%03d', $prefijo, $count);
        } while (self::findByCodigo($codigo) !== null);

        return $codigo;
    }
}

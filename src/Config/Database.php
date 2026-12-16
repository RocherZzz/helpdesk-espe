<?php

declare(strict_types=1);

namespace App\Config;

use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Database as MongoDatabase;
use RuntimeException;
use Throwable;

/**
 * Gestiona la conexion singleton a MongoDB.
 */
final class Database
{
    private static ?Client $client = null;
    private static ?MongoDatabase $database = null;

    public static function getDatabase(): MongoDatabase
    {
        if (self::$database !== null) {
            return self::$database;
        }

        if (!extension_loaded('mongodb')) {
            throw new RuntimeException(
                'La extension PHP "mongodb" no esta habilitada en el servidor. '
                . 'Instala y habilita php_mongodb.dll en php.ini.'
            );
        }

        $uri = (string)Env::get('MONGODB_URI', 'mongodb://127.0.0.1:27017');
        $dbName = (string)Env::get('MONGODB_DB', 'helpdesk_espe');

        try {
            self::$client = new Client($uri, [
                'serverSelectionTimeoutMS' => 4000,
                'connectTimeoutMS' => 4000,
            ]);
            self::$database = self::$client->selectDatabase($dbName);
            return self::$database;
        } catch (Throwable $e) {
            throw new RuntimeException('No se pudo conectar con MongoDB: ' . $e->getMessage(), 0, $e);
        }
    }

    public static function collection(string $name): Collection
    {
        return self::getDatabase()->selectCollection($name);
    }

    public static function ping(): bool
    {
        try {
            $result = self::getDatabase()->command(['ping' => 1])->toArray();
            return isset($result[0]['ok']) && (float)$result[0]['ok'] === 1.0;
        } catch (Throwable) {
            return false;
        }
    }
}

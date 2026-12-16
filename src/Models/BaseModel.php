<?php

declare(strict_types=1);

namespace App\Models;

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Model\BSONArray;
use MongoDB\Model\BSONDocument;

/**
 * Utilidades base para normalizar documentos BSON de MongoDB a arreglos PHP/JSON.
 */
abstract class BaseModel
{
    public static function normalize(mixed $value): mixed
    {
        if ($value instanceof BSONDocument || $value instanceof BSONArray) {
            $value = $value->getArrayCopy();
        }

        if ($value instanceof ObjectId) {
            return (string)$value;
        }

        if ($value instanceof UTCDateTime) {
            $dt = $value->toDateTime();
            $dt->setTimezone(new \DateTimeZone(date_default_timezone_get()));
            return $dt->format('c');
        }

        if (is_array($value)) {
            $result = [];
            foreach ($value as $k => $v) {
                $key = $k === '_id' ? 'id' : $k;
                $result[$key] = self::normalize($v);
            }
            return $result;
        }

        return $value;
    }
}

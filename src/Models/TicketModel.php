<?php

declare(strict_types=1);

namespace App\Models;

use App\Config\Database;
use App\Services\SlaService;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;

/**
 * Modelo de tickets con documentos anidados (comentarios, historial, SLA) y Aggregation Pipelines.
 */
final class TicketModel extends BaseModel
{
    public const ESTADOS = ['Abierto', 'En Proceso', 'Resuelto', 'Cerrado'];
    public const PRIORIDADES = ['Crítica', 'Alta', 'Media', 'Baja'];

    private static function collection(): Collection
    {
        return Database::collection('tickets');
    }

    public static function ensureIndexes(): void
    {
        self::collection()->createIndex(['codigo' => 1], ['unique' => true]);
        self::collection()->createIndex(['estado' => 1, 'prioridad' => 1]);
        self::collection()->createIndex(['solicitante.usuario_id' => 1]);
        self::collection()->createIndex(['tecnico_asignado.usuario_id' => 1]);
        self::collection()->createIndex(['activo.activo_id' => 1]);
        self::collection()->createIndex(['fecha_creacion' => -1]);
    }

    public static function listAll(array $filters = []): array
    {
        $query = [];
        if (!empty($filters['estado'])) {
            $query['estado'] = $filters['estado'];
        }
        if (!empty($filters['prioridad'])) {
            $query['prioridad'] = $filters['prioridad'];
        }
        if (!empty($filters['solicitante_id'])) {
            $query['solicitante.usuario_id'] = new ObjectId($filters['solicitante_id']);
        }
        if (!empty($filters['tecnico_id'])) {
            $query['tecnico_asignado.usuario_id'] = new ObjectId($filters['tecnico_id']);
        }
        if (!empty($filters['activo_id'])) {
            $query['activo.activo_id'] = new ObjectId($filters['activo_id']);
        }
        if (!empty($filters['activo_codigo'])) {
            $query['activo.codigo'] = mb_strtoupper(trim($filters['activo_codigo']));
        }
        if (!empty($filters['q'])) {
            $regex = ['$regex' => preg_quote(trim($filters['q']), '/'), '$options' => 'i'];
            $query['$or'] = [
                ['codigo' => $regex],
                ['titulo' => $regex],
                ['activo.codigo' => $regex],
                ['activo.nombre' => $regex],
            ];
        }

        $cursor = self::collection()->find($query, ['sort' => ['fecha_creacion' => -1]]);
        $tickets = [];
        foreach ($cursor as $doc) {
            $tickets[] = self::enrichWithSla($doc);
        }
        return $tickets;
    }

    public static function findById(string $id): ?array
    {
        $doc = self::collection()->findOne(['_id' => new ObjectId($id)]);
        return $doc ? self::enrichWithSla($doc) : null;
    }

    public static function findByAssetId(string $activoId): array
    {
        return self::listAll(['activo_id' => $activoId]);
    }

    public static function create(array $data, array $activo, array $solicitante): array
    {
        $now = new UTCDateTime();
        $prioridad = $data['prioridad'] ?? 'Media';
        $sla = SlaService::crearEstructuraSla($prioridad);
        $codigo = self::generateNextCodigo();

        $doc = [
            'codigo'      => $codigo,
            'titulo'      => trim($data['titulo']),
            'descripcion' => trim($data['descripcion']),
            'prioridad'   => $prioridad,
            'estado'      => 'Abierto',
            'activo'      => [
                'activo_id' => new ObjectId($activo['id']),
                'codigo'    => $activo['codigo'],
                'nombre'    => $activo['nombre'],
                'categoria' => $activo['categoria'],
                'ubicacion' => $activo['ubicacion'],
            ],
            'solicitante' => [
                'usuario_id' => new ObjectId($solicitante['id']),
                'nombre'     => $solicitante['nombre'],
                'email'      => $solicitante['email'],
            ],
            'tecnico_asignado' => null,
            'sla'              => $sla,
            'comentarios'      => [],
            'historial'        => [
                [
                    'fecha'          => $now,
                    'usuario_id'     => new ObjectId($solicitante['id']),
                    'usuario_nombre' => $solicitante['nombre'],
                    'accion'         => 'Ticket creado',
                    'detalle'        => "Incidencia registrada con prioridad {$prioridad} (SLA {$sla['horas_limite']}h).",
                ],
            ],
            'fecha_creacion'      => $now,
            'fecha_actualizacion' => $now,
        ];

        $result = self::collection()->insertOne($doc);
        return self::findById((string)$result->getInsertedId()) ?? [];
    }

    public static function assignTechnician(string $ticketId, array $tecnico, array $actor): ?array
    {
        $now = new UTCDateTime();
        $ticketRaw = self::collection()->findOne(['_id' => new ObjectId($ticketId)]);
        if (!$ticketRaw) {
            return null;
        }

        $set = [
            'tecnico_asignado' => [
                'usuario_id' => new ObjectId($tecnico['id']),
                'nombre'     => $tecnico['nombre'],
                'email'      => $tecnico['email'],
            ],
            'fecha_actualizacion' => $now,
        ];

        // Si el ticket esta Abierto, al asignar tecnico pasa automaticamente a En Proceso
        if (($ticketRaw['estado'] ?? '') === 'Abierto') {
            $set['estado'] = 'En Proceso';
        }

        self::collection()->updateOne(
            ['_id' => new ObjectId($ticketId)],
            [
                '$set'  => $set,
                '$push' => [
                    'historial' => [
                        'fecha'          => $now,
                        'usuario_id'     => new ObjectId($actor['id']),
                        'usuario_nombre' => $actor['nombre'],
                        'accion'         => 'Asignación de técnico',
                        'detalle'        => "Asignado a {$tecnico['nombre']}.",
                    ],
                ],
            ]
        );

        return self::findById($ticketId);
    }

    public static function changeStatus(string $ticketId, string $nuevoEstado, array $actor): ?array
    {
        $ticketRaw = self::collection()->findOne(['_id' => new ObjectId($ticketId)]);
        if (!$ticketRaw) {
            return null;
        }

        $estadoAnterior = (string)($ticketRaw['estado'] ?? 'Abierto');
        $now = new UTCDateTime();
        $nowTs = $now->toDateTime()->getTimestamp();

        $set = [
            'estado'              => $nuevoEstado,
            'fecha_actualizacion' => $now,
        ];

        $esFinalizado = in_array($nuevoEstado, ['Resuelto', 'Cerrado'], true);
        if ($esFinalizado) {
            $fechaResolucionActual = $ticketRaw['sla']['fecha_resolucion'] ?? null;
            $resolucionUtc = $fechaResolucionActual instanceof UTCDateTime ? $fechaResolucionActual : $now;
            $resolucionTs = $resolucionUtc->toDateTime()->getTimestamp();
            $limiteTs = $ticketRaw['sla']['fecha_limite']->toDateTime()->getTimestamp();

            $set['sla.fecha_resolucion'] = $resolucionUtc;
            $set['sla.cumplido'] = ($resolucionTs <= $limiteTs);
        } else {
            // Si se reabre el ticket, se limpia la fecha de resolucion para seguir midiendo el SLA
            $set['sla.fecha_resolucion'] = null;
            $set['sla.cumplido'] = null;
        }

        self::collection()->updateOne(
            ['_id' => new ObjectId($ticketId)],
            [
                '$set'  => $set,
                '$push' => [
                    'historial' => [
                        'fecha'          => $now,
                        'usuario_id'     => new ObjectId($actor['id']),
                        'usuario_nombre' => $actor['nombre'],
                        'accion'         => 'Cambio de estado',
                        'detalle'        => "Estado cambiado de '{$estadoAnterior}' a '{$nuevoEstado}'.",
                    ],
                ],
            ]
        );

        return self::findById($ticketId);
    }

    public static function addComment(string $ticketId, string $mensaje, array $autor): ?array
    {
        $now = new UTCDateTime();
        $comentario = [
            'id'           => bin2hex(random_bytes(8)),
            'autor_id'     => new ObjectId($autor['id']),
            'autor_nombre' => $autor['nombre'],
            'autor_rol'    => $autor['rol'],
            'mensaje'      => trim($mensaje),
            'fecha'        => $now,
        ];

        $res = self::collection()->updateOne(
            ['_id' => new ObjectId($ticketId)],
            [
                '$set'  => ['fecha_actualizacion' => $now],
                '$push' => [
                    'comentarios' => $comentario,
                    'historial'   => [
                        'fecha'          => $now,
                        'usuario_id'     => new ObjectId($autor['id']),
                        'usuario_nombre' => $autor['nombre'],
                        'accion'         => 'Nuevo comentario',
                        'detalle'        => mb_substr(trim($mensaje), 0, 100),
                    ],
                ],
            ]
        );

        if ($res->getMatchedCount() === 0) {
            return null;
        }

        return self::findById($ticketId);
    }

    public static function resumenGeneral(): array
    {
        $pipeline = [
            [
                '$group' => [
                    '_id' => null,
                    'total' => ['$sum' => 1],
                    'abiertos' => ['$sum' => ['$cond' => [['$eq' => ['$estado', 'Abierto']], 1, 0]]],
                    'en_proceso' => ['$sum' => ['$cond' => [['$eq' => ['$estado', 'En Proceso']], 1, 0]]],
                    'resueltos' => ['$sum' => ['$cond' => [['$eq' => ['$estado', 'Resuelto']], 1, 0]]],
                    'cerrados' => ['$sum' => ['$cond' => [['$eq' => ['$estado', 'Cerrado']], 1, 0]]],
                    'sla_incumplidos' => [
                        '$sum' => [
                            '$cond' => [
                                [
                                    '$or' => [
                                        ['$eq' => ['$sla.cumplido', false]],
                                        [
                                            '$and' => [
                                                ['$in' => ['$estado', ['Abierto', 'En Proceso']]],
                                                ['$lt' => ['$sla.fecha_limite', '$$NOW']],
                                            ],
                                        ],
                                    ],
                                ],
                                1,
                                0,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $rows = self::collection()->aggregate($pipeline)->toArray();
        if (empty($rows)) {
            return [
                'total' => 0,
                'abiertos' => 0,
                'en_proceso' => 0,
                'resueltos' => 0,
                'cerrados' => 0,
                'sla_incumplidos' => 0,
            ];
        }

        $row = self::normalize($rows[0]);
        unset($row['id']);
        return $row;
    }

    public static function agregacionPorEstado(): array
    {
        $pipeline = [
            ['$group' => ['_id' => '$estado', 'total' => ['$sum' => 1]]],
            ['$sort' => ['total' => -1]],
        ];

        $map = ['Abierto' => 0, 'En Proceso' => 0, 'Resuelto' => 0, 'Cerrado' => 0];
        foreach (self::collection()->aggregate($pipeline) as $doc) {
            $estado = (string)($doc['_id'] ?? '');
            if (array_key_exists($estado, $map)) {
                $map[$estado] = (int)$doc['total'];
            }
        }

        $result = [];
        foreach ($map as $estado => $total) {
            $result[] = ['estado' => $estado, 'total' => $total];
        }
        return $result;
    }

    public static function agregacionPorTecnico(): array
    {
        $pipeline = [
            ['$match' => ['tecnico_asignado' => ['$ne' => null]]],
            [
                '$group' => [
                    '_id' => '$tecnico_asignado.usuario_id',
                    'nombre' => ['$first' => '$tecnico_asignado.nombre'],
                    'total' => ['$sum' => 1],
                    'resueltos' => [
                        '$sum' => ['$cond' => [['$in' => ['$estado', ['Resuelto', 'Cerrado']]], 1, 0]],
                    ],
                    'activos' => [
                        '$sum' => ['$cond' => [['$in' => ['$estado', ['Abierto', 'En Proceso']]], 1, 0]],
                    ],
                ],
            ],
            ['$sort' => ['total' => -1]],
        ];

        $result = [];
        foreach (self::collection()->aggregate($pipeline) as $doc) {
            $norm = self::normalize($doc);
            $result[] = [
                'tecnico_id' => $norm['id'] ?? '',
                'nombre'     => $norm['nombre'] ?? 'Sin nombre',
                'total'      => (int)($norm['total'] ?? 0),
                'resueltos'  => (int)($norm['resueltos'] ?? 0),
                'activos'    => (int)($norm['activos'] ?? 0),
            ];
        }
        return $result;
    }

    public static function agregacionSlaPorSemana(): array
    {
        $pipeline = [
            [
                '$addFields' => [
                    'sla_violado' => [
                        '$or' => [
                            ['$eq' => ['$sla.cumplido', false]],
                            [
                                '$and' => [
                                    ['$in' => ['$estado', ['Abierto', 'En Proceso']]],
                                    ['$lt' => ['$sla.fecha_limite', '$$NOW']],
                                ],
                            ],
                        ],
                    ],
                    'semana' => [
                        '$dateToString' => [
                            'format' => '%Y-S%V',
                            'date'   => '$fecha_creacion',
                        ],
                    ],
                ],
            ],
            [
                '$group' => [
                    '_id' => '$semana',
                    'cumplidos' => ['$sum' => ['$cond' => [['$eq' => ['$sla_violado', false]], 1, 0]]],
                    'incumplidos' => ['$sum' => ['$cond' => [['$eq' => ['$sla_violado', true]], 1, 0]]],
                    'total' => ['$sum' => 1],
                ],
            ],
            ['$sort' => ['_id' => 1]],
        ];

        $result = [];
        foreach (self::collection()->aggregate($pipeline) as $doc) {
            $result[] = [
                'periodo'     => (string)$doc['_id'],
                'cumplidos'   => (int)$doc['cumplidos'],
                'incumplidos' => (int)$doc['incumplidos'],
                'total'       => (int)$doc['total'],
            ];
        }
        return $result;
    }

    private static function enrichWithSla(mixed $rawDoc): array
    {
        $rawArray = $rawDoc instanceof \MongoDB\Model\BSONDocument ? $rawDoc->getArrayCopy() : (array)$rawDoc;
        $slaEvaluado = SlaService::evaluar($rawArray);
        $normalized = self::normalize($rawDoc);
        $normalized['sla'] = $slaEvaluado;
        return $normalized;
    }

    private static function generateNextCodigo(): string
    {
        $year = date('Y');
        $count = self::collection()->countDocuments();
        do {
            $count++;
            $codigo = sprintf('TCK-%s-%04d', $year, $count);
        } while (self::collection()->findOne(['codigo' => $codigo]) !== null);

        return $codigo;
    }
}

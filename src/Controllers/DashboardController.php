<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\TicketModel;
use App\Utils\Response;

/**
 * Controlador del Dashboard Analitico con Aggregation Pipelines de MongoDB.
 */
final class DashboardController
{
    public static function index(): never
    {
        AuthMiddleware::requireAdminTecnico();

        $data = [
            'resumen'        => TicketModel::resumenGeneral(),
            'por_estado'     => TicketModel::agregacionPorEstado(),
            'por_tecnico'    => TicketModel::agregacionPorTecnico(),
            'sla_por_semana' => TicketModel::agregacionSlaPorSemana(),
        ];

        Response::success($data, 'Métricas del dashboard obtenidas.', 200);
    }
}

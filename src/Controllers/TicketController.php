<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AssetModel;
use App\Models\TicketModel;
use App\Models\UserModel;
use App\Services\PdfService;
use App\Utils\Response;
use App\Utils\Validator;

/**
 * Controlador de tickets, comentarios anidados, asignacion de tecnicos, SLA y PDF.
 */
final class TicketController
{
    public static function index(): never
    {
        $user = AuthMiddleware::requireAuth();
        $filters = [
            'estado'    => $_GET['estado'] ?? null,
            'prioridad' => $_GET['prioridad'] ?? null,
            'activo_id' => $_GET['activo_id'] ?? null,
            'q'         => $_GET['q'] ?? null,
        ];

        if (($user['rol'] ?? '') === UserModel::ROL_USUARIO_FINAL) {
            $filters['solicitante_id'] = $user['id'];
        } elseif (!empty($_GET['tecnico_id'])) {
            if (!Validator::isValidObjectId((string)$_GET['tecnico_id'])) {
                Response::error('ID de técnico inválido.', 400);
            }
            $filters['tecnico_id'] = $_GET['tecnico_id'];
        }

        $tickets = TicketModel::listAll($filters);
        Response::success($tickets, 'Listado de tickets obtenido.', 200);
    }

    public static function show(string $id): never
    {
        $user = AuthMiddleware::requireAuth();
        $ticket = self::findAndAuthorizeTicket($id, $user);
        Response::success($ticket, 'Detalle del ticket obtenido.', 200);
    }

    public static function store(): never
    {
        $user = AuthMiddleware::requireAuth();
        $body = Response::readJsonBody();

        $missing = Validator::required($body, ['titulo', 'descripcion', 'prioridad']);
        if ($missing !== []) {
            Response::error('Faltan campos obligatorios del ticket.', 400, ['campos_faltantes' => $missing]);
        }

        if (!in_array($body['prioridad'], TicketModel::PRIORIDADES, true)) {
            Response::error('Prioridad inválida.', 400, ['prioridades_permitidas' => TicketModel::PRIORIDADES]);
        }

        $activo = null;
        if (!empty($body['activo_id'])) {
            if (!Validator::isValidObjectId((string)$body['activo_id'])) {
                Response::error('ID de activo inválido.', 400);
            }
            $activo = AssetModel::findById((string)$body['activo_id']);
        } elseif (!empty($body['activo_codigo'])) {
            $activo = AssetModel::findByCodigo((string)$body['activo_codigo']);
        } else {
            Response::error('Debe especificar el activo asociado (activo_id o activo_codigo).', 400);
        }

        if ($activo === null) {
            Response::error('El activo tecnológico especificado no existe.', 404);
        }

        $created = TicketModel::create($body, $activo, $user);
        Response::success($created, 'Ticket registrado correctamente.', 201);
    }

    public static function assign(string $id): never
    {
        $actor = AuthMiddleware::requireAdminTecnico();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de ticket inválido.', 400);
        }

        $body = Response::readJsonBody();
        if (empty($body['tecnico_id']) || !Validator::isValidObjectId((string)$body['tecnico_id'])) {
            Response::error('Debe proporcionar un tecnico_id válido.', 400);
        }

        $tecnico = UserModel::findById((string)$body['tecnico_id']);
        if ($tecnico === null || ($tecnico['rol'] ?? '') !== UserModel::ROL_ADMIN_TECNICO) {
            Response::error('El usuario seleccionado no es un técnico válido.', 404);
        }

        if (empty($tecnico['activo'])) {
            Response::error('El técnico seleccionado se encuentra desactivado.', 400);
        }

        $updated = TicketModel::assignTechnician($id, $tecnico, $actor);
        if ($updated === null) {
            Response::error('Ticket no encontrado.', 404);
        }

        Response::success($updated, 'Técnico asignado correctamente.', 200);
    }

    public static function changeStatus(string $id): never
    {
        $actor = AuthMiddleware::requireAdminTecnico();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de ticket inválido.', 400);
        }

        $body = Response::readJsonBody();
        $estado = (string)($body['estado'] ?? '');
        if (!in_array($estado, TicketModel::ESTADOS, true)) {
            Response::error('Estado inválido.', 400, ['estados_permitidos' => TicketModel::ESTADOS]);
        }

        $updated = TicketModel::changeStatus($id, $estado, $actor);
        if ($updated === null) {
            Response::error('Ticket no encontrado.', 404);
        }

        Response::success($updated, 'Estado del ticket actualizado.', 200);
    }

    public static function addComment(string $id): never
    {
        $user = AuthMiddleware::requireAuth();
        self::findAndAuthorizeTicket($id, $user);

        $body = Response::readJsonBody();
        $mensaje = trim((string)($body['mensaje'] ?? ''));
        if ($mensaje === '') {
            Response::error('El comentario no puede estar vacío.', 400);
        }

        $updated = TicketModel::addComment($id, $mensaje, $user);
        Response::success($updated, 'Comentario agregado.', 201);
    }

    public static function downloadPdf(string $id, string $baseDir): never
    {
        $user = AuthMiddleware::requireAuth();
        $ticket = self::findAndAuthorizeTicket($id, $user);

        $activoId = $ticket['activo']['activo_id'] ?? '';
        $activo = $activoId !== '' && Validator::isValidObjectId($activoId)
            ? AssetModel::findById($activoId)
            : null;

        $pdfBytes = PdfService::generarActaCierre($ticket, $activo, $baseDir);
        $filename = 'Acta-Cierre-' . ($ticket['codigo'] ?? $id) . '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }

    private static function findAndAuthorizeTicket(string $id, array $user): array
    {
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de ticket inválido.', 400);
        }

        $ticket = TicketModel::findById($id);
        if ($ticket === null) {
            Response::error('Ticket no encontrado.', 404);
        }

        if (($user['rol'] ?? '') === UserModel::ROL_USUARIO_FINAL) {
            $solicitanteId = $ticket['solicitante']['usuario_id'] ?? '';
            if ($solicitanteId !== ($user['id'] ?? '')) {
                Response::error('Acceso denegado. Solo puede consultar sus propios tickets.', 403);
            }
        }

        return $ticket;
    }
}

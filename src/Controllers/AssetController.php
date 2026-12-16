<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AssetModel;
use App\Models\TicketModel;
use App\Services\QrService;
use App\Utils\Response;
use App\Utils\Validator;

/**
 * Controlador CRUD de activos tecnologicos y generacion/consulta de codigos QR.
 */
final class AssetController
{
    public static function index(string $baseDir): never
    {
        AuthMiddleware::requireAuth();

        // Si viene ?codigo=ACT-... retorna el activo especifico + historial de incidencias (para lector QR)
        if (!empty($_GET['codigo'])) {
            $codigo = (string)$_GET['codigo'];
            $activo = AssetModel::findByCodigo($codigo);
            if ($activo === null) {
                Response::error('Activo no encontrado para el código QR escaneado.', 404);
            }

            if (empty($activo['qr_path']) || !file_exists($baseDir . '/' . $activo['qr_path'])) {
                $qrPath = QrService::generarParaActivo($activo['codigo'], $baseDir);
                $activo = AssetModel::update($activo['id'], ['qr_path' => $qrPath]) ?? $activo;
            }

            $historialTickets = TicketModel::findByAssetId($activo['id']);
            Response::success([
                'activo'  => $activo,
                'tickets' => $historialTickets,
            ], 'Activo consultado por código QR.', 200);
        }

        $activos = AssetModel::listAll([
            'categoria' => $_GET['categoria'] ?? null,
            'estado'    => $_GET['estado'] ?? null,
            'q'         => $_GET['q'] ?? null,
        ]);

        Response::success($activos, 'Listado de activos obtenido.', 200);
    }

    public static function show(string $id): never
    {
        AuthMiddleware::requireAuth();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de activo inválido.', 400);
        }

        $activo = AssetModel::findById($id);
        if ($activo === null) {
            Response::error('Activo no encontrado.', 404);
        }

        $tickets = TicketModel::findByAssetId($id);
        Response::success([
            'activo'  => $activo,
            'tickets' => $tickets,
        ], 'Detalle de activo obtenido.', 200);
    }

    public static function store(string $baseDir): never
    {
        AuthMiddleware::requireAdminTecnico();
        $body = Response::readJsonBody();

        $missing = Validator::required($body, ['nombre', 'categoria', 'marca', 'modelo', 'numero_serie', 'ubicacion']);
        if ($missing !== []) {
            Response::error('Faltan campos obligatorios del activo.', 400, ['campos_faltantes' => $missing]);
        }

        if (!in_array($body['categoria'], AssetModel::CATEGORIAS, true)) {
            Response::error('Categoría inválida.', 400, ['categorias_permitidas' => AssetModel::CATEGORIAS]);
        }

        $estado = $body['estado'] ?? 'Operativo';
        if (!in_array($estado, AssetModel::ESTADOS, true)) {
            Response::error('Estado de activo inválido.', 400, ['estados_permitidos' => AssetModel::ESTADOS]);
        }

        $codigo = !empty($body['codigo'])
            ? mb_strtoupper(trim((string)$body['codigo']))
            : AssetModel::generateNextCodigo((string)$body['categoria']);

        if (AssetModel::findByCodigo($codigo) !== null) {
            Response::error('Ya existe un activo con el código especificado.', 409);
        }

        if (AssetModel::findByNumeroSerie((string)$body['numero_serie']) !== null) {
            Response::error('Ya existe un activo con el número de serie especificado.', 409);
        }

        $qrPath = QrService::generarParaActivo($codigo, $baseDir);
        $body['codigo'] = $codigo;
        $body['estado'] = $estado;
        $body['qr_path'] = $qrPath;

        $created = AssetModel::create($body);
        Response::success($created, 'Activo registrado y código QR generado.', 201);
    }

    public static function update(string $id, string $baseDir): never
    {
        AuthMiddleware::requireAdminTecnico();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de activo inválido.', 400);
        }

        $existing = AssetModel::findById($id);
        if ($existing === null) {
            Response::error('Activo no encontrado.', 404);
        }

        $body = Response::readJsonBody();
        if (isset($body['categoria']) && !in_array($body['categoria'], AssetModel::CATEGORIAS, true)) {
            Response::error('Categoría inválida.', 400);
        }
        if (isset($body['estado']) && !in_array($body['estado'], AssetModel::ESTADOS, true)) {
            Response::error('Estado de activo inválido.', 400);
        }

        if (!empty($body['codigo'])) {
            $nuevoCodigo = mb_strtoupper(trim((string)$body['codigo']));
            if ($nuevoCodigo !== $existing['codigo'] && AssetModel::findByCodigo($nuevoCodigo) !== null) {
                Response::error('Ya existe otro activo con ese código.', 409);
            }
            $body['qr_path'] = QrService::generarParaActivo($nuevoCodigo, $baseDir);
        }

        if (!empty($body['numero_serie'])) {
            $serie = trim((string)$body['numero_serie']);
            $dup = AssetModel::findByNumeroSerie($serie);
            if ($dup !== null && $dup['id'] !== $id) {
                Response::error('Ya existe otro activo con ese número de serie.', 409);
            }
        }

        $updated = AssetModel::update($id, $body);
        Response::success($updated, 'Activo actualizado correctamente.', 200);
    }

    public static function destroy(string $id, string $baseDir): never
    {
        AuthMiddleware::requireAdminTecnico();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de activo inválido.', 400);
        }

        $existing = AssetModel::findById($id);
        if ($existing === null) {
            Response::error('Activo no encontrado.', 404);
        }

        AssetModel::delete($id);
        if (!empty($existing['qr_path'])) {
            $full = $baseDir . '/' . $existing['qr_path'];
            if (file_exists($full)) {
                @unlink($full);
            }
        }

        Response::success(null, 'Activo eliminado correctamente.', 200);
    }

    public static function downloadQr(string $id, string $baseDir): never
    {
        AuthMiddleware::requireAuth();
        if (!Validator::isValidObjectId($id)) {
            Response::error('ID de activo inválido.', 400);
        }

        $activo = AssetModel::findById($id);
        if ($activo === null) {
            Response::error('Activo no encontrado.', 404);
        }

        $qrPath = QrService::generarParaActivo($activo['codigo'], $baseDir);
        $fullPath = $baseDir . '/' . $qrPath;
        if (!file_exists($fullPath)) {
            Response::error('No se pudo generar la imagen QR.', 500);
        }

        $download = isset($_GET['download']) && $_GET['download'] === '1';
        header('Content-Type: image/png');
        if ($download) {
            header('Content-Disposition: attachment; filename="QR-' . $activo['codigo'] . '.png"');
        }
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
        exit;
    }
}

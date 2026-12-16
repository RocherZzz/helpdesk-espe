<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Genera el Acta de Cierre de Ticket en formato PDF usando Dompdf.
 */
final class PdfService
{
    public static function generarActaCierre(array $ticket, ?array $activo, string $baseDir): string
    {
        $codigoActivo = $ticket['activo']['codigo'] ?? ($activo['codigo'] ?? 'SIN-CODIGO');
        $qrBase64 = QrService::obtenerBase64($codigoActivo, $baseDir);

        $html = self::renderHtml($ticket, $activo, $codigoActivo, $qrBase64);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private static function renderHtml(array $ticket, ?array $activo, string $codigoActivo, ?string $qrBase64): string
    {
        $e = static fn(mixed $v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');

        $sla = $ticket['sla'] ?? [];
        $cumplido = $sla['cumplido'] ?? null;
        $slaTexto = $cumplido === true
            ? 'CUMPLIDO'
            : ($cumplido === false ? 'INCUMPLIDO' : ($sla['etiqueta'] ?? 'EN CURSO'));
        $slaColor = $cumplido === false ? '#dc3545' : ($cumplido === true ? '#198754' : '#0d6efd');

        $tecnicoNombre = $ticket['tecnico_asignado']['nombre'] ?? 'Sin asignar';
        $solicitanteNombre = $ticket['solicitante']['nombre'] ?? 'N/A';
        $solicitanteEmail = $ticket['solicitante']['email'] ?? '';

        $fechaCreacion = self::fmtFecha($ticket['fecha_creacion'] ?? '');
        $fechaResolucion = !empty($sla['fecha_resolucion']) ? self::fmtFecha($sla['fecha_resolucion']) : 'Pendiente';
        $fechaLimite = self::fmtFecha($sla['fecha_limite'] ?? '');

        $comentariosHtml = '';
        $comentarios = $ticket['comentarios'] ?? [];
        if (empty($comentarios)) {
            $comentariosHtml = '<tr><td colspan="3" style="text-align:center;color:#6c757d;">Sin comentarios registrados.</td></tr>';
        } else {
            foreach ($comentarios as $c) {
                $comentariosHtml .= sprintf(
                    '<tr><td>%s</td><td><strong>%s</strong><br><small>%s</small></td><td>%s</td></tr>',
                    $e(self::fmtFecha($c['fecha'] ?? '')),
                    $e($c['autor_nombre'] ?? ''),
                    $e(($c['autor_rol'] ?? '') === 'admin_tecnico' ? 'Técnico / Admin' : 'Usuario Final'),
                    nl2br($e($c['mensaje'] ?? ''))
                );
            }
        }

        $qrImg = $qrBase64
            ? '<img src="' . $qrBase64 . '" style="width:110px;height:110px;border:1px solid #dee2e6;padding:4px;" alt="QR">'
            : '<div style="width:110px;height:110px;border:1px solid #ccc;text-align:center;line-height:110px;font-size:10px;">Sin QR</div>';

        $marcaModelo = trim(($activo['marca'] ?? '') . ' ' . ($activo['modelo'] ?? ''));
        if ($marcaModelo === '') {
            $marcaModelo = 'No especificado';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #212529; margin: 20px; }
  .header { border-bottom: 3px solid #0b4f3f; padding-bottom: 10px; margin-bottom: 16px; }
  .header-table { width: 100%; border-collapse: collapse; }
  .title { font-size: 18px; font-weight: bold; color: #0b4f3f; margin: 0; }
  .subtitle { font-size: 11px; color: #555; margin-top: 3px; }
  .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; color: #fff; font-weight: bold; font-size: 10px; }
  .section-title { background: #f1f5f4; border-left: 4px solid #0b4f3f; padding: 6px 10px; font-weight: bold; margin: 14px 0 8px 0; font-size: 12px; }
  table.grid { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
  table.grid th, table.grid td { border: 1px solid #dee2e6; padding: 6px 8px; text-align: left; vertical-align: top; }
  table.grid th { background: #f8f9fa; width: 22%; color: #495057; }
  .desc-box { border: 1px solid #dee2e6; padding: 8px 10px; background: #fcfcfc; margin-bottom: 10px; }
  .firmas { width: 100%; margin-top: 36px; border-collapse: collapse; }
  .firmas td { width: 50%; text-align: center; padding: 10px 20px; vertical-align: bottom; }
  .linea-firma { border-top: 1px solid #333; margin-top: 48px; padding-top: 5px; font-size: 10px; }
  .footer { margin-top: 24px; font-size: 9px; color: #6c757d; text-align: center; border-top: 1px solid #dee2e6; padding-top: 6px; }
</style>
</head>
<body>
  <div class="header">
    <table class="header-table">
      <tr>
        <td>
          <div class="title">ACTA DE CIERRE DE TICKET DE SOPORTE TI</div>
          <div class="subtitle">Departamento de Soporte Técnico — ESPEU | Mesa de Ayuda HelpDesk</div>
          <div style="margin-top:6px;">
            <strong>Código Ticket:</strong> {$e($ticket['codigo'] ?? '')} &nbsp;|&nbsp;
            <strong>Estado:</strong> {$e($ticket['estado'] ?? '')} &nbsp;|&nbsp;
            <strong>Prioridad:</strong> {$e($ticket['prioridad'] ?? '')}
          </div>
        </td>
        <td style="text-align:right;width:130px;">
          {$qrImg}
          <div style="font-size:9px;text-align:center;margin-top:2px;">{$e($codigoActivo)}</div>
        </td>
      </tr>
    </table>
  </div>

  <div class="section-title">1. Información de la Incidencia y SLA</div>
  <table class="grid">
    <tr>
      <th>Título</th><td colspan="3"><strong>{$e($ticket['titulo'] ?? '')}</strong></td>
    </tr>
    <tr>
      <th>Solicitante</th><td>{$e($solicitanteNombre)}<br><small>{$e($solicitanteEmail)}</small></td>
      <th>Técnico Responsable</th><td>{$e($tecnicoNombre)}</td>
    </tr>
    <tr>
      <th>Fecha de Registro</th><td>{$e($fechaCreacion)}</td>
      <th>Fecha de Resolución</th><td>{$e($fechaResolucion)}</td>
    </tr>
    <tr>
      <th>Límite SLA ({$e($sla['horas_limite'] ?? '')}h)</th><td>{$e($fechaLimite)}</td>
      <th>Tiempo de Atención</th><td>{$e($sla['tiempo_transcurrido'] ?? 'N/A')}</td>
    </tr>
    <tr>
      <th>Cumplimiento SLA</th>
      <td colspan="3"><span class="badge" style="background:{$slaColor};">{$e($slaTexto)}</span></td>
    </tr>
  </table>

  <div class="desc-box">
    <strong>Descripción de la incidencia:</strong><br>
    {$e($ticket['descripcion'] ?? '')}
  </div>

  <div class="section-title">2. Datos del Activo Tecnológico</div>
  <table class="grid">
    <tr>
      <th>Código Único</th><td>{$e($codigoActivo)}</td>
      <th>Nombre del Equipo</th><td>{$e($ticket['activo']['nombre'] ?? ($activo['nombre'] ?? 'N/A'))}</td>
    </tr>
    <tr>
      <th>Categoría</th><td>{$e($ticket['activo']['categoria'] ?? ($activo['categoria'] ?? 'N/A'))}</td>
      <th>Marca / Modelo</th><td>{$e($marcaModelo)}</td>
    </tr>
    <tr>
      <th>N° de Serie</th><td>{$e($activo['numero_serie'] ?? 'N/A')}</td>
      <th>Ubicación</th><td>{$e($ticket['activo']['ubicacion'] ?? ($activo['ubicacion'] ?? 'N/A'))}</td>
    </tr>
  </table>

  <div class="section-title">3. Historial de Comentarios y Seguimiento</div>
  <table class="grid">
    <thead>
      <tr>
        <th style="width:20%;">Fecha / Hora</th>
        <th style="width:25%;">Autor</th>
        <th style="width:55%;">Comentario</th>
      </tr>
    </thead>
    <tbody>
      {$comentariosHtml}
    </tbody>
  </table>

  <table class="firmas">
    <tr>
      <td>
        <div class="linea-firma">
          <strong>{$e($tecnicoNombre)}</strong><br>
          Técnico de Soporte TI — ESPEU
        </div>
      </td>
      <td>
        <div class="linea-firma">
          <strong>{$e($solicitanteNombre)}</strong><br>
          Firma de Conformidad del Usuario
        </div>
      </td>
    </tr>
  </table>

  <div class="footer">
    Documento generado automáticamente el {$e(date('d/m/Y H:i:s'))} por el Sistema HelpDesk ESPEU.
  </div>
</body>
</html>
HTML;
    }

    private static function fmtFecha(string $iso): string
    {
        if ($iso === '') {
            return 'N/A';
        }
        $ts = strtotime($iso);
        return $ts !== false ? date('d/m/Y H:i', $ts) : $iso;
    }
}

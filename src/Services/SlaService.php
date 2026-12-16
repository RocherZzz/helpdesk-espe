<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use DateTimeImmutable;
use DateTimeZone;
use MongoDB\BSON\UTCDateTime;

/**
 * Calcula fechas limite, tiempos transcurridos/restantes y semaforo SLA.
 */
final class SlaService
{
    public const PRIORIDADES = ['Crítica', 'Alta', 'Media', 'Baja'];

    public static function horasPorPrioridad(string $prioridad): int
    {
        return match ($prioridad) {
            'Crítica' => Env::int('SLA_CRITICA_HORAS', 2),
            'Alta'    => Env::int('SLA_ALTA_HORAS', 4),
            'Media'   => Env::int('SLA_MEDIA_HORAS', 12),
            'Baja'    => Env::int('SLA_BAJA_HORAS', 24),
            default   => 12,
        };
    }

    public static function crearEstructuraSla(string $prioridad, ?DateTimeImmutable $fechaInicio = null): array
    {
        $inicio = $fechaInicio ?? new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
        $horas = self::horasPorPrioridad($prioridad);
        $limite = $inicio->modify("+{$horas} hours");

        return [
            'horas_limite'     => $horas,
            'fecha_limite'     => new UTCDateTime($limite->getTimestamp() * 1000),
            'fecha_resolucion' => null,
            'cumplido'         => null,
        ];
    }

    /**
     * Evalua el estado en tiempo real del SLA de un ticket.
     */
    public static function evaluar(array $ticket): array
    {
        $sla = $ticket['sla'] ?? [];
        $estado = $ticket['estado'] ?? 'Abierto';

        $creacionTs = self::toTimestamp($ticket['fecha_creacion'] ?? null) ?? time();
        $limiteTs = self::toTimestamp($sla['fecha_limite'] ?? null) ?? ($creacionTs + 43200);
        $resolucionTs = self::toTimestamp($sla['fecha_resolucion'] ?? null);

        $esFinalizado = in_array($estado, ['Resuelto', 'Cerrado'], true);
        $referenciaTs = ($esFinalizado && $resolucionTs !== null) ? $resolucionTs : time();

        $transcurridoSeg = max(0, $referenciaTs - $creacionTs);
        $restanteSeg = $limiteTs - $referenciaTs;
        $totalVentanaSeg = max(1, $limiteTs - $creacionTs);

        $umbralAmarilloPct = Env::int('SLA_UMBRAL_AMARILLO_PORCENTAJE', 25);
        $porcentajeRestante = ($restanteSeg / $totalVentanaSeg) * 100;

        if ($esFinalizado) {
            $cumplido = $resolucionTs !== null ? ($resolucionTs <= $limiteTs) : ($sla['cumplido'] ?? true);
            $semaforo = $cumplido ? 'verde' : 'rojo';
            $etiqueta = $cumplido ? 'Cumplido' : 'SLA Incumplido';
        } else {
            if ($restanteSeg <= 0) {
                $cumplido = false;
                $semaforo = 'rojo';
                $etiqueta = 'SLA Incumplido';
            } elseif ($porcentajeRestante <= $umbralAmarilloPct) {
                $cumplido = null;
                $semaforo = 'amarillo';
                $etiqueta = 'Próximo a vencer';
            } else {
                $cumplido = null;
                $semaforo = 'verde';
                $etiqueta = 'Dentro del tiempo';
            }
        }

        return [
            'horas_limite'           => (int)($sla['horas_limite'] ?? 12),
            'fecha_limite'           => self::formatIso($limiteTs),
            'fecha_resolucion'       => $resolucionTs !== null ? self::formatIso($resolucionTs) : null,
            'cumplido'               => $cumplido,
            'semaforo'               => $semaforo,
            'etiqueta'               => $etiqueta,
            'tiempo_transcurrido'    => self::formatearDuracion($transcurridoSeg),
            'tiempo_restante'        => $restanteSeg >= 0
                ? self::formatearDuracion($restanteSeg)
                : '-' . self::formatearDuracion(abs($restanteSeg)),
            'segundos_transcurridos' => $transcurridoSeg,
            'segundos_restantes'     => $restanteSeg,
        ];
    }

    public static function formatearDuracion(int $segundos): string
    {
        $segundos = max(0, $segundos);
        $dias = intdiv($segundos, 86400);
        $horas = intdiv($segundos % 86400, 3600);
        $minutos = intdiv($segundos % 3600, 60);

        $partes = [];
        if ($dias > 0) {
            $partes[] = "{$dias}d";
        }
        if ($horas > 0 || $dias > 0) {
            $partes[] = "{$horas}h";
        }
        $partes[] = "{$minutos}m";

        return implode(' ', $partes);
    }

    private static function toTimestamp(mixed $value): ?int
    {
        if ($value instanceof UTCDateTime) {
            return $value->toDateTime()->getTimestamp();
        }
        if (is_string($value) && $value !== '') {
            $ts = strtotime($value);
            return $ts !== false ? $ts : null;
        }
        return null;
    }

    private static function formatIso(int $ts): string
    {
        return date('c', $ts);
    }
}

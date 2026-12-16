<?php

declare(strict_types=1);

namespace App\Services;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

/**
 * Genera codigos QR PNG unicos para los activos tecnologicos usando endroid/qr-code.
 */
final class QrService
{
    public static function generarParaActivo(string $codigoActivo, string $baseDir): string
    {
        $codigoLimpio = preg_replace('/[^A-Z0-9\-_]/i', '', $codigoActivo) ?: 'ACTIVO';
        $relativePath = 'storage/qr/' . $codigoLimpio . '.png';
        $fullPath = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        // El contenido del QR es el identificador unico del activo (ej. ACT-LAP-001)
        $qrCode = QrCode::create($codigoLimpio)
            ->setEncoding(new Encoding('UTF-8'))
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::High)
            ->setSize(320)
            ->setMargin(12)
            ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);

        $writer = new PngWriter();
        $result = $writer->write($qrCode);
        $result->saveToFile($fullPath);

        return $relativePath;
    }

    public static function obtenerBase64(string $codigoActivo, string $baseDir): ?string
    {
        $codigoLimpio = preg_replace('/[^A-Z0-9\-_]/i', '', $codigoActivo) ?: 'ACTIVO';
        $fullPath = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'qr' . DIRECTORY_SEPARATOR . $codigoLimpio . '.png';

        if (!file_exists($fullPath)) {
            self::generarParaActivo($codigoLimpio, $baseDir);
        }

        if (!file_exists($fullPath)) {
            return null;
        }

        $bin = file_get_contents($fullPath);
        return $bin !== false ? 'data:image/png;base64,' . base64_encode($bin) : null;
    }
}

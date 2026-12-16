<?php

declare(strict_types=1);

/**
 * Genera archivos JSON de respaldo en database/ para importacion directa en MongoDB Compass / mongoimport.
 * Si MongoDB esta conectado, exporta las 3 colecciones reales; caso contrario, genera los JSON
 * estructurados desde los datos semilla oficiales.
 *
 * Uso: php scripts/export_json_seed.php
 */

use App\Config\Database;
use App\Config\Env;
use App\Services\SlaService;

$baseDir = dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';
Env::load($baseDir);

$outDir = $baseDir . '/database';
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}

/**
 * Convierte valores BSON/MongoDB a Extended JSON limpio.
 */
function toExportArray(mixed $value): mixed
{
    if ($value instanceof \MongoDB\BSON\ObjectId) {
        return ['$oid' => (string)$value];
    }
    if ($value instanceof \MongoDB\BSON\UTCDateTime) {
        $dt = $value->toDateTime()->setTimezone(new DateTimeZone('UTC'));
        return ['$date' => $dt->format('Y-m-d\TH:i:s\Z')];
    }
    if ($value instanceof \MongoDB\Model\BSONDocument || $value instanceof \MongoDB\Model\BSONArray) {
        $value = $value->getArrayCopy();
    }
    if (is_array($value)) {
        $res = [];
        foreach ($value as $k => $v) {
            $res[$k] = toExportArray($v);
        }
        return $res;
    }
    return $value;
}

$exportedFromDb = false;

if (extension_loaded('mongodb') && Database::ping()) {
    try {
        $db = Database::getDatabase();
        $usuarios = array_map('toExportArray', $db->selectCollection('usuarios')->find()->toArray());
        $activos = array_map('toExportArray', $db->selectCollection('activos')->find()->toArray());
        $tickets = array_map('toExportArray', $db->selectCollection('tickets')->find()->toArray());

        if (count($usuarios) > 0 && count($activos) > 0 && count($tickets) > 0) {
            $exportedFromDb = true;
        }
    } catch (Throwable) {
        $exportedFromDb = false;
    }
}

if (!$exportedFromDb) {
    $nowTs = time();
    $iso = static fn(int $ts): array => ['$date' => gmdate('Y-m-d\TH:i:s\Z', $ts)];
    $oid = static fn(string $prefix, int $num): array => ['$oid' => sprintf('%s%020d', $prefix, $num)];

    $usuariosRaw = [
        ['nombre' => 'Ing. Carlos Mendoza', 'email' => 'admin@espe.edu.ec', 'password' => 'AdminEspe2026!', 'rol' => 'admin_tecnico', 'departamento' => 'Soporte Técnico TI'],
        ['nombre' => 'Tnlga. Sofía Paredes', 'email' => 'sofia.tecnico@espe.edu.ec', 'password' => 'TecnicoEspe2026!', 'rol' => 'admin_tecnico', 'departamento' => 'Infraestructura y Redes'],
        ['nombre' => 'Ing. Diego Villavicencio', 'email' => 'diego.tecnico@espe.edu.ec', 'password' => 'TecnicoEspe2026!', 'rol' => 'admin_tecnico', 'departamento' => 'Mantenimiento Hardware'],
        ['nombre' => 'Dra. Valeria Morales', 'email' => 'valeria.docente@espe.edu.ec', 'password' => 'UsuarioEspe2026!', 'rol' => 'usuario_final', 'departamento' => 'Ciencias de la Computación'],
        ['nombre' => 'Lic. Andrés Quintero', 'email' => 'andres.usuario@espe.edu.ec', 'password' => 'UsuarioEspe2026!', 'rol' => 'usuario_final', 'departamento' => 'Secretaría Académica'],
        ['nombre' => 'Est. Camila Zambrano', 'email' => 'camila.lab@espe.edu.ec', 'password' => 'UsuarioEspe2026!', 'rol' => 'usuario_final', 'departamento' => 'Laboratorio B-204'],
    ];

    $usuarios = [];
    foreach ($usuariosRaw as $idx => $u) {
        $usuarios[] = [
            '_id'           => $oid('65a0', $idx + 1),
            'nombre'        => $u['nombre'],
            'email'         => $u['email'],
            'password_hash' => password_hash($u['password'], PASSWORD_BCRYPT),
            'rol'           => $u['rol'],
            'departamento'  => $u['departamento'],
            'activo'        => true,
            'creado_en'     => $iso($nowTs),
            'actualizado_en'=> $iso($nowTs),
        ];
    }

    $tecnicos = array_values(array_filter($usuarios, static fn(array $u): bool => $u['rol'] === 'admin_tecnico'));
    $finales = array_values(array_filter($usuarios, static fn(array $u): bool => $u['rol'] === 'usuario_final'));

    $activosRaw = [
        ['codigo' => 'ACT-LAP-001', 'nombre' => 'Laptop Dell Latitude 5430', 'categoria' => 'Laptop', 'marca' => 'Dell', 'modelo' => 'Latitude 5430', 'numero_serie' => 'DL-5430-9901', 'ubicacion' => 'Laboratorio B-204', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-LAP-002', 'nombre' => 'Laptop HP ProBook 450 G9', 'categoria' => 'Laptop', 'marca' => 'HP', 'modelo' => 'ProBook 450 G9', 'numero_serie' => 'HP-450-8812', 'ubicacion' => 'Sala de Docentes A-102', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-LAP-003', 'nombre' => 'Laptop Lenovo ThinkPad E14', 'categoria' => 'Laptop', 'marca' => 'Lenovo', 'modelo' => 'ThinkPad E14 Gen 4', 'numero_serie' => 'LN-E14-7723', 'ubicacion' => 'Secretaría Académica', 'estado' => 'En Mantenimiento'],
        ['codigo' => 'ACT-IMP-001', 'nombre' => 'Impresora Epson EcoTank L6270', 'categoria' => 'Impresora', 'marca' => 'Epson', 'modelo' => 'EcoTank L6270', 'numero_serie' => 'EP-6270-4410', 'ubicacion' => 'Secretaría Académica', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-IMP-002', 'nombre' => 'Impresora HP LaserJet Pro M404dn', 'categoria' => 'Impresora', 'marca' => 'HP', 'modelo' => 'LaserJet Pro M404dn', 'numero_serie' => 'HP-M404-3319', 'ubicacion' => 'Dirección de Carrera', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-PRO-001', 'nombre' => 'Proyector Epson PowerLite X49', 'categoria' => 'Proyector', 'marca' => 'Epson', 'modelo' => 'PowerLite X49', 'numero_serie' => 'EP-X49-5501', 'ubicacion' => 'Aula Magna C-301', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-PRO-002', 'nombre' => 'Proyector BenQ MH560', 'categoria' => 'Proyector', 'marca' => 'BenQ', 'modelo' => 'MH560', 'numero_serie' => 'BQ-560-2214', 'ubicacion' => 'Aula B-105', 'estado' => 'En Mantenimiento'],
        ['codigo' => 'ACT-SWT-001', 'nombre' => 'Switch Cisco Catalyst 2960-X', 'categoria' => 'Switch', 'marca' => 'Cisco', 'modelo' => 'Catalyst 2960-X 24P', 'numero_serie' => 'CS-2960-1102', 'ubicacion' => 'Rack Principal Bloque B', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-SWT-002', 'nombre' => 'Switch Aruba Instant On 1930', 'categoria' => 'Switch', 'marca' => 'HPE Aruba', 'modelo' => '1930 48G', 'numero_serie' => 'AR-1930-6640', 'ubicacion' => 'Rack Bloque A Piso 2', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-OTR-001', 'nombre' => 'UPS APC Smart-UPS 1500VA', 'categoria' => 'Otro', 'marca' => 'APC', 'modelo' => 'SMT1500IC', 'numero_serie' => 'AP-1500-9012', 'ubicacion' => 'Centro de Datos', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-OTR-002', 'nombre' => 'Access Point Ubiquiti UniFi U6', 'categoria' => 'Otro', 'marca' => 'Ubiquiti', 'modelo' => 'U6-Pro', 'numero_serie' => 'UB-U6P-3498', 'ubicacion' => 'Biblioteca Central', 'estado' => 'Operativo'],
        ['codigo' => 'ACT-LAP-004', 'nombre' => 'Laptop Asus VivoBook 15', 'categoria' => 'Laptop', 'marca' => 'Asus', 'modelo' => 'X1502ZA', 'numero_serie' => 'AS-1502-7105', 'ubicacion' => 'Laboratorio Redes B-208', 'estado' => 'Operativo'],
    ];

    $activos = [];
    foreach ($activosRaw as $idx => $a) {
        $activos[] = [
            '_id'            => $oid('65b0', $idx + 1),
            'codigo'         => $a['codigo'],
            'nombre'         => $a['nombre'],
            'categoria'      => $a['categoria'],
            'marca'          => $a['marca'],
            'modelo'         => $a['modelo'],
            'numero_serie'   => $a['numero_serie'],
            'ubicacion'      => $a['ubicacion'],
            'estado'         => $a['estado'],
            'qr_path'        => 'storage/qr/' . $a['codigo'] . '.png',
            'creado_en'      => $iso($nowTs),
            'actualizado_en' => $iso($nowTs),
        ];
    }

    $ticketsDef = [
        ['titulo' => 'Switch principal sin enlace en VLAN 20', 'desc' => 'Los puertos 12 al 24 no entregan direccionamiento IP en el laboratorio.', 'prio' => 'Crítica', 'estado' => 'Resuelto', 'dias_atras' => 18, 'horas_res' => 1.5, 'tec' => 1, 'usr' => 0, 'act' => 7],
        ['titulo' => 'Proyector de Aula Magna no enciende', 'desc' => 'Al presionar encendido parpadea el LED rojo de lámpara.', 'prio' => 'Alta', 'estado' => 'Cerrado', 'dias_atras' => 17, 'horas_res' => 3.2, 'tec' => 2, 'usr' => 0, 'act' => 5],
        ['titulo' => 'Impresora atasca papel constantemente', 'desc' => 'Cada vez que se imprime a doble cara se traba en el rodillo posterior.', 'prio' => 'Media', 'estado' => 'Cerrado', 'dias_atras' => 16, 'horas_res' => 14.5, 'tec' => 2, 'usr' => 1, 'act' => 3],
        ['titulo' => 'Laptop no reconoce red Wi-Fi institucional', 'desc' => 'El adaptador inalámbrico desaparece tras suspender el equipo.', 'prio' => 'Media', 'estado' => 'Resuelto', 'dias_atras' => 14, 'horas_res' => 6.0, 'tec' => 0, 'usr' => 2, 'act' => 0],
        ['titulo' => 'UPS emite alarma sonora continua', 'desc' => 'Indica sobrecarga o batería degradada en el rack del centro de datos.', 'prio' => 'Crítica', 'estado' => 'Cerrado', 'dias_atras' => 12, 'horas_res' => 3.1, 'tec' => 1, 'usr' => 0, 'act' => 9],
        ['titulo' => 'Actualización de BIOS y controladores', 'desc' => 'Solicito actualización preventiva antes del inicio de exámenes.', 'prio' => 'Baja', 'estado' => 'Cerrado', 'dias_atras' => 11, 'horas_res' => 10.0, 'tec' => 0, 'usr' => 1, 'act' => 1],
        ['titulo' => 'Access Point sin cobertura en sala de lectura', 'desc' => 'Usuarios pierden conexión cada 10 minutos en Biblioteca Central.', 'prio' => 'Alta', 'estado' => 'Resuelto', 'dias_atras' => 9, 'horas_res' => 3.5, 'tec' => 1, 'usr' => 2, 'act' => 10],
        ['titulo' => 'Teclado de laptop con teclas trabadas', 'desc' => 'Las teclas Enter y Backspace no responden adecuadamente.', 'prio' => 'Baja', 'estado' => 'Resuelto', 'dias_atras' => 8, 'horas_res' => 28.0, 'tec' => 2, 'usr' => 1, 'act' => 2],
        ['titulo' => 'Error de tóner en impresora LaserJet', 'desc' => 'Muestra mensaje de cartucho no reconocido después del reemplazo.', 'prio' => 'Media', 'estado' => 'Resuelto', 'dias_atras' => 7, 'horas_res' => 8.0, 'tec' => 2, 'usr' => 1, 'act' => 4],
        ['titulo' => 'Puerto Gigabit intermitente en Switch Aruba', 'desc' => 'Caídas de paquetes hacia el laboratorio B-208.', 'prio' => 'Alta', 'estado' => 'Cerrado', 'dias_atras' => 6, 'horas_res' => 2.5, 'tec' => 1, 'usr' => 2, 'act' => 8],
        ['titulo' => 'Proyector con imagen amarillenta', 'desc' => 'El cable HDMI o el chip DLP presenta distorsión de color.', 'prio' => 'Media', 'estado' => 'En Proceso', 'dias_atras' => 4, 'horas_res' => null, 'tec' => 2, 'usr' => 0, 'act' => 6],
        ['titulo' => 'Pantalla azul al abrir simulador de redes', 'desc' => 'Ocurre BSOD MEMORY_MANAGEMENT en sesiones de práctica.', 'prio' => 'Alta', 'estado' => 'En Proceso', 'dias_atras' => 3, 'horas_res' => null, 'tec' => 0, 'usr' => 2, 'act' => 11],
        ['titulo' => 'Batería de laptop no carga del 0%', 'desc' => 'Solo funciona conectada al cargador original.', 'prio' => 'Media', 'estado' => 'En Proceso', 'dias_atras' => 0.42, 'horas_res' => null, 'tec' => 2, 'usr' => 1, 'act' => 2],
        ['titulo' => 'Solicitud de instalación de software estadístico', 'desc' => 'Requiero RStudio y Python configurados para clase de mañana.', 'prio' => 'Baja', 'estado' => 'En Proceso', 'dias_atras' => 0.1, 'horas_res' => null, 'tec' => 0, 'usr' => 0, 'act' => 0],
        ['titulo' => 'Pérdida de conectividad total en Bloque B', 'desc' => 'El enlace troncal del switch muestra luz ámbar intermitente.', 'prio' => 'Crítica', 'estado' => 'Abierto', 'dias_atras' => 0.12, 'horas_res' => null, 'tec' => null, 'usr' => 2, 'act' => 7],
        ['titulo' => 'Impresora sin conexión en red de Secretaría', 'desc' => 'No responde al ping en su IP estática asignada.', 'prio' => 'Alta', 'estado' => 'Abierto', 'dias_atras' => 0.14, 'horas_res' => null, 'tec' => null, 'usr' => 1, 'act' => 3],
        ['titulo' => 'Configuración de proyector inalámbrico', 'desc' => 'Necesito conectar tablet institucional por Wi-Fi Direct.', 'prio' => 'Baja', 'estado' => 'Abierto', 'dias_atras' => 0.02, 'horas_res' => null, 'tec' => null, 'usr' => 0, 'act' => 5],
        ['titulo' => 'Ventilador de laptop hace ruido excesivo', 'desc' => 'Posible acumulación de polvo o falla en el cooler.', 'prio' => 'Media', 'estado' => 'Abierto', 'dias_atras' => 0.01, 'horas_res' => null, 'tec' => null, 'usr' => 2, 'act' => 11],
    ];

    $tickets = [];
    foreach ($ticketsDef as $idx => $def) {
        $creacionTs = (int)($nowTs - ($def['dias_atras'] * 86400));
        $horasLimite = SlaService::horasPorPrioridad($def['prio']);
        $limiteTs = $creacionTs + ($horasLimite * 3600);
        $resTs = $def['horas_res'] !== null ? (int)($creacionTs + ($def['horas_res'] * 3600)) : null;

        $activo = $activos[$def['act']];
        $usr = $finales[$def['usr']];
        $tec = $def['tec'] !== null ? $tecnicos[$def['tec']] : null;

        $sla = [
            'horas_limite'     => $horasLimite,
            'fecha_limite'     => $iso($limiteTs),
            'fecha_resolucion' => $resTs !== null ? $iso($resTs) : null,
            'cumplido'         => $resTs !== null ? ($resTs <= $limiteTs) : null,
        ];

        $historial = [
            [
                'fecha'          => $iso($creacionTs),
                'usuario_id'     => $usr['_id'],
                'usuario_nombre' => $usr['nombre'],
                'accion'         => 'Ticket creado',
                'detalle'        => "Incidencia registrada con prioridad {$def['prio']} (SLA {$horasLimite}h).",
            ],
        ];
        $comentarios = [];

        if ($tec !== null) {
            $asigTs = $creacionTs + 900;
            $historial[] = [
                'fecha'          => $iso($asigTs),
                'usuario_id'     => $tecnicos[0]['_id'],
                'usuario_nombre' => $tecnicos[0]['nombre'],
                'accion'         => 'Asignación de técnico',
                'detalle'        => "Asignado a {$tec['nombre']}.",
            ];
            $comentarios[] = [
                'id'           => sprintf('cmt-%04d-1', $idx + 1),
                'autor_id'     => $tec['_id'],
                'autor_nombre' => $tec['nombre'],
                'autor_rol'    => $tec['rol'],
                'mensaje'      => 'Se inicia revisión técnica del equipo en sitio.',
                'fecha'        => $iso($asigTs + 600),
            ];
        }

        if (in_array($def['estado'], ['Resuelto', 'Cerrado'], true) && $resTs !== null) {
            $actor = $tec ?? $tecnicos[0];
            $comentarios[] = [
                'id'           => sprintf('cmt-%04d-2', $idx + 1),
                'autor_id'     => $actor['_id'],
                'autor_nombre' => $actor['nombre'],
                'autor_rol'    => 'admin_tecnico',
                'mensaje'      => 'Incidencia solventada y pruebas de funcionamiento completadas.',
                'fecha'        => $iso($resTs),
            ];
            $historial[] = [
                'fecha'          => $iso($resTs),
                'usuario_id'     => $actor['_id'],
                'usuario_nombre' => $actor['nombre'],
                'accion'         => 'Cambio de estado',
                'detalle'        => "Estado cambiado a '{$def['estado']}'.",
            ];
        }

        $tickets[] = [
            '_id'         => $oid('65c0', $idx + 1),
            'codigo'      => sprintf('TCK-%s-%04d', date('Y'), $idx + 1),
            'titulo'      => $def['titulo'],
            'descripcion' => $def['desc'],
            'prioridad'   => $def['prio'],
            'estado'      => $def['estado'],
            'activo'      => [
                'activo_id' => $activo['_id'],
                'codigo'    => $activo['codigo'],
                'nombre'    => $activo['nombre'],
                'categoria' => $activo['categoria'],
                'ubicacion' => $activo['ubicacion'],
            ],
            'solicitante' => [
                'usuario_id' => $usr['_id'],
                'nombre'     => $usr['nombre'],
                'email'      => $usr['email'],
            ],
            'tecnico_asignado' => $tec ? [
                'usuario_id' => $tec['_id'],
                'nombre'     => $tec['nombre'],
                'email'      => $tec['email'],
            ] : null,
            'sla'                 => $sla,
            'comentarios'         => $comentarios,
            'historial'           => $historial,
            'fecha_creacion'      => $iso($creacionTs),
            'fecha_actualizacion' => $iso($resTs ?? $creacionTs),
        ];
    }
}

$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
file_put_contents($outDir . '/usuarios.json', json_encode($usuarios, $flags));
file_put_contents($outDir . '/activos.json', json_encode($activos, $flags));
file_put_contents($outDir . '/tickets.json', json_encode($tickets, $flags));

$origen = $exportedFromDb ? 'MongoDB' : 'datos semilla estructurados';
echo "[OK] Exportados desde {$origen}:" . PHP_EOL;
echo " - database/usuarios.json (" . count($usuarios) . " registros)" . PHP_EOL;
echo " - database/activos.json (" . count($activos) . " registros)" . PHP_EOL;
echo " - database/tickets.json (" . count($tickets) . " registros)" . PHP_EOL;

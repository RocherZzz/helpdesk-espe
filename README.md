# Sistema HelpDesk ESPEU — Gestión de Tickets TI con SLA y Códigos QR

Aplicación web de Mesa de Ayuda (HelpDesk) desarrollada para el Departamento de Soporte Técnico de la ESPEU. Implementa arquitectura cliente-servidor con **API REST en PHP 8.x**, base de datos **MongoDB** con documentos anidados y *Aggregation Pipelines*, gestión de dependencias con **Composer**, generación y lectura real de **códigos QR**, control automático de **SLA**, dashboard analítico con **Chart.js** y actas de cierre en **PDF** con **Dompdf**.

---

## 1. Requisitos del Entorno

- **PHP 8.1+** con extensiones: `mongodb`, `gd`, `mbstring`, `openssl`, `curl`.
- **Composer** 2.x.
- **MongoDB** (local en `127.0.0.1:27017` o **MongoDB Atlas**).
- Navegador moderno (Chrome/Edge/Safari) con acceso a cámara para el módulo QR.

### Habilitar extensión `php_mongodb.dll` en Windows (XAMPP)
1. Descargar `php_mongodb.dll` compatible con su versión de PHP (ej. PHP 8.2 TS x64) desde PECL.
2. Copiar `php_mongodb.dll` en `C:\xampp\php\ext\`.
3. Agregar `extension=mongodb` en `C:\xampp\php\php.ini`.
4. Verificar con `php -m | findstr mongodb`.

---

## 2. Instalación y Puesta en Marcha

```bash
# 1. Ingresar al proyecto
cd helpdesk-espe

# 2. Instalar dependencias PHP
composer install

# 3. Configurar variables de entorno
cp .env.example .env
# Editar .env con su MONGODB_URI (local o Atlas) y MONGODB_DB=helpdesk_espe

# 4. Inicializar índices y cargar datos semilla (6 usuarios, 12 activos con QR, 18 tickets)
php scripts/seed_data.php

# (Opcional) Exportar las 3 colecciones (usuarios, activos, tickets) a JSON en database/
php scripts/export_json_seed.php

# 5. Iniciar servidor local accesible desde la red Wi-Fi
php -S 0.0.0.0:8000 -t public public/router.php
```

Abrir en el navegador: `http://localhost:8000`

---

## 3. Usuarios de Prueba (Datos Semilla)

| Rol | Nombre | Correo | Contraseña |
|---|---|---|---|
| `admin_tecnico` | Ing. Carlos Mendoza | `admin@espe.edu.ec` | `AdminEspe2026!` |
| `admin_tecnico` | Tnlga. Sofía Paredes | `sofia.tecnico@espe.edu.ec` | `TecnicoEspe2026!` |
| `admin_tecnico` | Ing. Diego Villavicencio | `diego.tecnico@espe.edu.ec` | `TecnicoEspe2026!` |
| `usuario_final` | Dra. Valeria Morales | `valeria.docente@espe.edu.ec` | `UsuarioEspe2026!` |
| `usuario_final` | Lic. Andrés Quintero | `andres.usuario@espe.edu.ec` | `UsuarioEspe2026!` |
| `usuario_final` | Est. Camila Zambrano | `camila.lab@espe.edu.ec` | `UsuarioEspe2026!` |

---

## 4. Pruebas de Lectura QR (Escáner HID y Cámara Móvil)

El módulo **Lector QR (Cámara)** soporta dos modalidades:

1. **Modalidad 1 — Escáner Óptico USB/Bluetooth (Teclado HID):**
   - Al abrir la pestaña **Lector QR (Cámara)**, el campo de lectura rápida recibe el foco automáticamente.
   - Al escanear la etiqueta QR física con un lector óptico (o escribir `ACT-LAP-001` y presionar `Enter`), se consulta `GET /api/activos?codigo=...`, se muestra la ficha técnica e historial del equipo, y los técnicos (`admin_tecnico`) pueden usar **"Atender en sitio (Pasar a En Proceso)"** o abrir **Nuevo Ticket** con el equipo precargado.

2. **Modalidad 2 — Cámara desde Teléfono Celular (Misma Red Local):**
   - Los navegadores móviles bloquean el acceso a la cámara (`navigator.mediaDevices.getUserMedia`) en orígenes HTTP que no sean `localhost` por política de contexto seguro. Para probar desde un celular en la misma red Wi-Fi:
   - **Opción recomendada (túnel HTTPS):** Usar `ngrok http 8000` o `cloudflared tunnel --url http://localhost:8000` para obtener una URL `https://...` válida en el teléfono.
   - **Opción Chrome Android en LAN:** Abrir `chrome://flags/#unsafely-treat-insecure-origin-as-secure` en el teléfono, agregar `http://TU_IP_LOCAL:8000` (ej. `http://192.168.1.50:8000`), activar el flag y reiniciar Chrome.
   - Iniciar sesión en la app desde el celular, ir a **Lector QR (Cámara)**, presionar **Iniciar Cámara** y apuntar al código QR impreso o mostrado en pantalla.

---

## 5. Reglas de SLA y Semáforo Visual

- **Crítica:** 2 horas | **Alta:** 4 horas | **Media:** 12 horas | **Baja:** 24 horas.
- **Verde:** Dentro del tiempo (> 25% de ventana restante o resuelto dentro del límite).
- **Amarillo:** Próximo a vencer (<= 25% de ventana restante en ticket activo).
- **Rojo:** SLA incumplido (tiempo vencido o resuelto después de `fecha_limite`).
- Al pasar un ticket a `Resuelto` o `Cerrado`, se fija `fecha_resolucion` y `cumplido`. Si se reabre a `Abierto` o `En Proceso`, se limpia `fecha_resolucion` y continúa el conteo.

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>HelpDesk ESPEU — Gestión de Tickets TI, SLA y QR</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/styles.css" rel="stylesheet">
</head>
<body class="bg-light">

  <!-- PANTALLA DE LOGIN -->
  <div id="login-view" class="min-vh-100 d-flex align-items-center justify-content-center p-3 d-none">
    <div class="card shadow-sm border-0 login-card">
      <div class="card-body p-4 p-md-5">
        <div class="text-center mb-4">
          <div class="brand-badge mx-auto mb-3"><i class="bi bi-headset"></i></div>
          <h4 class="fw-bold mb-1">HelpDesk ESPEU</h4>
          <p class="text-muted small mb-0">Mesa de Ayuda TI • SLA &amp; Trazabilidad QR</p>
        </div>
        <div id="login-alert" class="alert alert-danger d-none py-2 small"></div>
        <form id="login-form">
          <div class="mb-3">
            <label for="login-email" class="form-label small fw-semibold">Correo institucional</label>
            <input type="email" id="login-email" class="form-control" placeholder="usuario@espe.edu.ec" required>
          </div>
          <div class="mb-3">
            <label for="login-password" class="form-label small fw-semibold">Contraseña</label>
            <input type="password" id="login-password" class="form-control" placeholder="••••••••" required>
          </div>
          <button type="submit" class="btn btn-espe w-100 py-2 fw-semibold">
            <i class="bi bi-box-arrow-in-right me-1"></i> Iniciar Sesión
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- APLICACIÓN PRINCIPAL -->
  <div id="app-view" class="d-none">
    <div class="d-flex" id="wrapper">
      <!-- SIDEBAR -->
      <aside id="sidebar" class="sidebar text-white d-flex flex-column">
        <div class="sidebar-header p-3 border-bottom border-light border-opacity-10 d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-shield-check fs-4 text-warning"></i>
            <div>
              <div class="fw-bold lh-1">HelpDesk ESPEU</div>
              <small class="text-white-50" style="font-size: 0.72rem;">Soporte Técnico TI</small>
            </div>
          </div>
          <button class="btn btn-sm btn-outline-light d-lg-none" id="btn-close-sidebar"><i class="bi bi-x-lg"></i></button>
        </div>

        <nav class="nav flex-column p-2 gap-1 flex-grow-1" id="sidebar-nav">
          <a href="#" class="nav-link active" data-section="dashboard" data-role="admin_tecnico">
            <i class="bi bi-speedometer2 me-2"></i> Dashboard Analítico
          </a>
          <a href="#" class="nav-link" data-section="tickets">
            <i class="bi bi-ticket-detailed me-2"></i> Gestión de Tickets
          </a>
          <a href="#" class="nav-link" data-section="qr-scanner">
            <i class="bi bi-qr-code-scan me-2"></i> Lector QR (Cámara)
          </a>
          <a href="#" class="nav-link" data-section="activos" data-role="admin_tecnico">
            <i class="bi bi-pc-display me-2"></i> Activos y Códigos QR
          </a>
          <a href="#" class="nav-link" data-section="tecnicos" data-role="admin_tecnico">
            <i class="bi bi-people me-2"></i> Técnicos y Usuarios
          </a>
        </nav>

        <div class="p-3 border-top border-light border-opacity-10 small">
          <div class="fw-semibold text-truncate" id="sidebar-user-name">-</div>
          <div class="text-white-50 text-truncate" id="sidebar-user-role">-</div>
        </div>
      </aside>

      <!-- CONTENIDO PRINCIPAL -->
      <div class="flex-grow-1 d-flex flex-column min-vh-100 main-content">
        <!-- BARRA SUPERIOR -->
        <header class="navbar navbar-light bg-white border-bottom px-3 px-md-4 py-2 sticky-top">
          <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-secondary btn-sm d-lg-none" id="btn-open-sidebar">
              <i class="bi bi-list fs-5"></i>
            </button>
            <h5 class="mb-0 fw-bold text-dark" id="page-title">Panel Principal</h5>
          </div>
          <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-outline-success" id="btn-quick-qr">
              <i class="bi bi-qr-code-scan me-1"></i><span class="d-none d-sm-inline">Escanear QR</span>
            </button>
            <button class="btn btn-sm btn-outline-danger" id="btn-logout">
              <i class="bi bi-box-arrow-right me-1"></i><span class="d-none d-sm-inline">Salir</span>
            </button>
          </div>
        </header>

        <!-- TOAST / ALERTAS GLOBALES -->
        <div class="container-fluid px-3 px-md-4 pt-3">
          <div id="global-alert" class="alert d-none alert-dismissible fade show" role="alert">
            <span id="global-alert-text"></span>
            <button type="button" class="btn-close" onclick="document.getElementById('global-alert').classList.add('d-none')"></button>
          </div>
        </div>

        <!-- SECCIONES -->
        <main class="container-fluid px-3 px-md-4 pb-4 flex-grow-1">

          <!-- 1. DASHBOARD ANALÍTICO (Solo admin_tecnico) -->
          <section id="section-dashboard" class="app-section">
            <div class="row g-3 mb-4" id="kpi-cards">
              <div class="col-6 col-md-4 col-xl">
                <div class="card border-0 shadow-sm h-100"><div class="card-body">
                  <div class="text-muted small">Total Tickets</div>
                  <div class="fs-3 fw-bold text-dark" id="kpi-total">0</div>
                </div></div>
              </div>
              <div class="col-6 col-md-4 col-xl">
                <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary"><div class="card-body">
                  <div class="text-muted small">Abiertos</div>
                  <div class="fs-3 fw-bold text-primary" id="kpi-abiertos">0</div>
                </div></div>
              </div>
              <div class="col-6 col-md-4 col-xl">
                <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning"><div class="card-body">
                  <div class="text-muted small">En Proceso</div>
                  <div class="fs-3 fw-bold text-warning" id="kpi-proceso">0</div>
                </div></div>
              </div>
              <div class="col-6 col-md-6 col-xl">
                <div class="card border-0 shadow-sm h-100 border-start border-4 border-success"><div class="card-body">
                  <div class="text-muted small">Resueltos / Cerrados</div>
                  <div class="fs-3 fw-bold text-success" id="kpi-resueltos">0</div>
                </div></div>
              </div>
              <div class="col-12 col-md-6 col-xl">
                <div class="card border-0 shadow-sm h-100 border-start border-4 border-danger"><div class="card-body">
                  <div class="text-muted small">SLA Incumplido</div>
                  <div class="fs-3 fw-bold text-danger" id="kpi-sla-incumplido">0</div>
                </div></div>
              </div>
            </div>

            <div class="row g-3">
              <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                  <div class="card-header bg-white fw-semibold">Tickets por Estado</div>
                  <div class="card-body"><canvas id="chart-estados" height="240"></canvas></div>
                </div>
              </div>
              <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm h-100">
                  <div class="card-header bg-white fw-semibold">Tickets Atendidos por Técnico</div>
                  <div class="card-body"><canvas id="chart-tecnicos" height="240"></canvas></div>
                </div>
              </div>
              <div class="col-12">
                <div class="card border-0 shadow-sm">
                  <div class="card-header bg-white fw-semibold">Cumplimiento vs Incumplimiento SLA por Semana</div>
                  <div class="card-body"><canvas id="chart-sla" height="110"></canvas></div>
                </div>
              </div>
            </div>
          </section>

          <!-- 2. GESTIÓN DE TICKETS -->
          <section id="section-tickets" class="app-section d-none">
            <div class="card border-0 shadow-sm mb-3">
              <div class="card-body d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <div class="d-flex flex-wrap gap-2">
                  <input type="text" id="filter-ticket-q" class="form-control form-control-sm" style="width:210px" placeholder="Buscar código, título o activo...">
                  <select id="filter-ticket-estado" class="form-select form-select-sm" style="width:150px">
                    <option value="">Todos los estados</option>
                    <option value="Abierto">Abierto</option>
                    <option value="En Proceso">En Proceso</option>
                    <option value="Resuelto">Resuelto</option>
                    <option value="Cerrado">Cerrado</option>
                  </select>
                  <select id="filter-ticket-prioridad" class="form-select form-select-sm" style="width:140px">
                    <option value="">Todas prioridades</option>
                    <option value="Crítica">Crítica (2h)</option>
                    <option value="Alta">Alta (4h)</option>
                    <option value="Media">Media (12h)</option>
                    <option value="Baja">Baja (24h)</option>
                  </select>
                </div>
                <button class="btn btn-espe btn-sm" id="btn-new-ticket">
                  <i class="bi bi-plus-circle me-1"></i> Nuevo Ticket
                </button>
              </div>
            </div>

            <div class="card border-0 shadow-sm">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                  <thead class="table-light">
                    <tr>
                      <th>Código</th>
                      <th>Incidencia / Activo</th>
                      <th>Prioridad</th>
                      <th>Estado</th>
                      <th>Técnico</th>
                      <th>Semáforo SLA</th>
                      <th class="text-end">Acciones</th>
                    </tr>
                  </thead>
                  <tbody id="tickets-tbody"></tbody>
                </table>
              </div>
            </div>
          </section>

          <!-- 3. LECTOR QR REAL CON CÁMARA Y ESCÁNER HID -->
          <section id="section-qr-scanner" class="app-section d-none">
            <div class="row g-3">
              <div class="col-12 col-lg-5">
                <div class="card border-0 shadow-sm mb-3">
                  <div class="card-header bg-white fw-semibold">
                    <i class="bi bi-upc-scan me-1"></i> Escáner Óptico USB / Bluetooth (Teclado HID)
                  </div>
                  <div class="card-body">
                    <label for="qr-hid-input" class="form-label small fw-semibold mb-1">Lectura rápida por código</label>
                    <div class="input-group input-group-sm">
                      <input type="text" id="qr-hid-input" class="form-control" placeholder="Escanee QR con lector USB o escriba (ej. ACT-LAP-001)" autocomplete="off">
                      <button class="btn btn-espe" type="button" id="btn-qr-hid-search">
                        <i class="bi bi-search me-1"></i> Consultar
                      </button>
                    </div>
                    <div class="form-text">El lector USB/Bluetooth envía el código y presiona <strong>Enter</strong> automáticamente.</div>
                  </div>
                </div>
                <div class="card border-0 shadow-sm">
                  <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-camera-video me-1"></i> Escáner QR en Vivo (Cámara)</span>
                    <div class="d-flex gap-1">
                      <button class="btn btn-sm btn-espe" id="btn-start-qr">Iniciar Cámara</button>
                      <button class="btn btn-sm btn-outline-secondary d-none" id="btn-stop-qr">Detener</button>
                    </div>
                  </div>
                  <div class="card-body">
                    <div id="qr-reader" class="w-100 rounded overflow-hidden bg-dark" style="min-height: 260px;"></div>
                    <div id="qr-status" class="small text-muted mt-2">
                      Presione <strong>Iniciar Cámara</strong> y apunte al código QR físico del equipo.
                    </div>
                  </div>
                </div>
              </div>
              <div class="col-12 col-lg-7">
                <div class="card border-0 shadow-sm h-100">
                  <div class="card-header bg-white fw-semibold">Resultado del Escaneo</div>
                  <div class="card-body" id="qr-result-panel">
                    <div class="text-center text-muted py-5">
                      <i class="bi bi-qr-code fs-1 d-block mb-2"></i>
                      Escanee un código QR para consultar la ficha del equipo y su historial de fallas.
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </section>

          <!-- 4. ACTIVOS Y CÓDIGOS QR (Solo admin_tecnico) -->
          <section id="section-activos" class="app-section d-none">
            <div class="card border-0 shadow-sm mb-3">
              <div class="card-body d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <div class="d-flex flex-wrap gap-2">
                  <input type="text" id="filter-asset-q" class="form-control form-control-sm" style="width:220px" placeholder="Buscar código, serie, ubicación...">
                  <select id="filter-asset-cat" class="form-select form-select-sm" style="width:150px">
                    <option value="">Todas categorías</option>
                    <option value="Laptop">Laptop</option>
                    <option value="Impresora">Impresora</option>
                    <option value="Proyector">Proyector</option>
                    <option value="Switch">Switch</option>
                    <option value="Otro">Otro</option>
                  </select>
                </div>
                <button class="btn btn-espe btn-sm" id="btn-new-asset">
                  <i class="bi bi-plus-circle me-1"></i> Registrar Activo
                </button>
              </div>
            </div>

            <div class="card border-0 shadow-sm">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                  <thead class="table-light">
                    <tr>
                      <th>Código</th>
                      <th>Equipo</th>
                      <th>Categoría</th>
                      <th>N° Serie</th>
                      <th>Ubicación</th>
                      <th>Estado</th>
                      <th class="text-end">QR / Acciones</th>
                    </tr>
                  </thead>
                  <tbody id="activos-tbody"></tbody>
                </table>
              </div>
            </div>
          </section>

          <!-- 5. TÉCNICOS Y USUARIOS (Solo admin_tecnico) -->
          <section id="section-tecnicos" class="app-section d-none">
            <div class="card border-0 shadow-sm mb-3">
              <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                  <h6 class="mb-0 fw-bold">Directorio de Técnicos y Usuarios</h6>
                  <small class="text-muted">Roles permitidos: Administrador/Técnico y Usuario Final</small>
                </div>
                <button class="btn btn-espe btn-sm" id="btn-new-user">
                  <i class="bi bi-person-plus me-1"></i> Registrar Usuario / Técnico
                </button>
              </div>
            </div>

            <div class="card border-0 shadow-sm">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                  <thead class="table-light">
                    <tr>
                      <th>Nombre</th>
                      <th>Correo</th>
                      <th>Rol</th>
                      <th>Departamento</th>
                      <th>Estado</th>
                      <th class="text-end">Acción</th>
                    </tr>
                  </thead>
                  <tbody id="usuarios-tbody"></tbody>
                </table>
              </div>
            </div>
          </section>

        </main>
      </div>
    </div>
  </div>

  <!-- MODAL DETALLE TICKET -->
  <div class="modal fade" id="modal-ticket-detail" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="modal-ticket-title">Detalle de Ticket</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="modal-ticket-body"></div>
      </div>
    </div>
  </div>

  <!-- MODAL NUEVO TICKET -->
  <div class="modal fade" id="modal-ticket-form" tabindex="-1">
    <div class="modal-dialog">
      <form class="modal-content" id="form-new-ticket">
        <div class="modal-header">
          <h5 class="modal-title fw-bold">Registrar Incidencia</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Activo Tecnológico</label>
            <select id="ticket-activo-id" class="form-select" required></select>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Título de la falla</label>
            <input type="text" id="ticket-titulo" class="form-control" required maxlength="150">
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Prioridad (SLA)</label>
            <select id="ticket-prioridad" class="form-select" required>
              <option value="Crítica">Crítica (2 horas)</option>
              <option value="Alta">Alta (4 horas)</option>
              <option value="Media" selected>Media (12 horas)</option>
              <option value="Baja">Baja (24 horas)</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Descripción detallada</label>
            <textarea id="ticket-descripcion" class="form-control" rows="3" required></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-espe btn-sm">Crear Ticket</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL ACTIVO (CREAR / EDITAR) -->
  <div class="modal fade" id="modal-asset-form" tabindex="-1">
    <div class="modal-dialog">
      <form class="modal-content" id="form-asset">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="modal-asset-title">Registrar Activo</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="asset-id">
          <div class="row g-2">
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Código (opcional auto)</label>
              <input type="text" id="asset-codigo" class="form-control form-control-sm" placeholder="ACT-LAP-001">
            </div>
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Categoría</label>
              <select id="asset-categoria" class="form-select form-select-sm" required>
                <option value="Laptop">Laptop</option>
                <option value="Impresora">Impresora</option>
                <option value="Proyector">Proyector</option>
                <option value="Switch">Switch</option>
                <option value="Otro">Otro</option>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Nombre del equipo</label>
            <input type="text" id="asset-nombre" class="form-control form-control-sm" required>
          </div>
          <div class="row g-2">
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Marca</label>
              <input type="text" id="asset-marca" class="form-control form-control-sm" required>
            </div>
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Modelo</label>
              <input type="text" id="asset-modelo" class="form-control form-control-sm" required>
            </div>
          </div>
          <div class="row g-2">
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Número de serie</label>
              <input type="text" id="asset-serie" class="form-control form-control-sm" required>
            </div>
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Estado</label>
              <select id="asset-estado" class="form-select form-select-sm" required>
                <option value="Operativo">Operativo</option>
                <option value="En Mantenimiento">En Mantenimiento</option>
                <option value="De Baja">De Baja</option>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Ubicación física</label>
            <input type="text" id="asset-ubicacion" class="form-control form-control-sm" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-espe btn-sm">Guardar Activo</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL VER / IMPRIMIR QR -->
  <div class="modal fade" id="modal-qr-view" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
      <div class="modal-content text-center">
        <div class="modal-header">
          <h6 class="modal-title fw-bold" id="qr-modal-title">Código QR</h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <img id="qr-modal-img" src="" alt="QR Activo" class="img-fluid border p-2 rounded mb-2" style="max-width:220px;">
          <div class="fw-bold" id="qr-modal-code"></div>
          <div class="small text-muted" id="qr-modal-name"></div>
        </div>
        <div class="modal-footer justify-content-center">
          <a id="qr-modal-download" href="#" class="btn btn-espe btn-sm">
            <i class="bi bi-download me-1"></i> Descargar PNG
          </a>
        </div>
      </div>
    </div>
  </div>

  <!-- MODAL NUEVO USUARIO / TÉCNICO -->
  <div class="modal fade" id="modal-user-form" tabindex="-1">
    <div class="modal-dialog">
      <form class="modal-content" id="form-user">
        <div class="modal-header">
          <h5 class="modal-title fw-bold">Registrar Usuario / Técnico</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-2">
            <label class="form-label small fw-semibold">Nombre completo</label>
            <input type="text" id="user-nombre" class="form-control form-control-sm" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Correo institucional</label>
            <input type="email" id="user-email" class="form-control form-control-sm" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Contraseña (mín. 6 caracteres)</label>
            <input type="password" id="user-password" class="form-control form-control-sm" minlength="6" required>
          </div>
          <div class="row g-2">
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Rol</label>
              <select id="user-rol" class="form-select form-select-sm" required>
                <option value="admin_tecnico">Administrador / Técnico</option>
                <option value="usuario_final">Usuario Final</option>
              </select>
            </div>
            <div class="col-6 mb-2">
              <label class="form-label small fw-semibold">Departamento</label>
              <input type="text" id="user-depto" class="form-control form-control-sm" value="Soporte Técnico TI" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-espe btn-sm">Registrar</button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
  <script src="assets/js/api.js"></script>
  <script src="assets/js/app.js"></script>
</body>
</html>

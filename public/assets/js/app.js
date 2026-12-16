/**
 * Logica principal del frontend HelpDesk ESPEU.
 */
const State = {
  user: null,
  activos: [],
  tecnicos: [],
  charts: {},
  qrScanner: null,
  qrRunning: false,
};

const el = (id) => document.getElementById(id);

function showAlert(msg, type = 'success') {
  const box = el('global-alert');
  box.className = `alert alert-${type} alert-dismissible fade show`;
  el('global-alert-text').textContent = msg;
  box.classList.remove('d-none');
  setTimeout(() => box.classList.add('d-none'), 5000);
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function fmtDate(iso) {
  if (!iso) return '—';
  const d = new Date(iso);
  return isNaN(d.getTime()) ? iso : d.toLocaleString('es-EC', { dateStyle: 'short', timeStyle: 'short' });
}

function badgeEstado(estado) {
  const map = {
    'Abierto': 'bg-primary',
    'En Proceso': 'bg-warning text-dark',
    'Resuelto': 'bg-success',
    'Cerrado': 'bg-secondary',
  };
  return `<span class="badge ${map[estado] || 'bg-dark'}">${escapeHtml(estado)}</span>`;
}

function badgePrioridad(prio) {
  const map = {
    'Crítica': 'bg-danger',
    'Alta': 'bg-warning text-dark',
    'Media': 'bg-info text-dark',
    'Baja': 'bg-secondary',
  };
  return `<span class="badge ${map[prio] || 'bg-secondary'}">${escapeHtml(prio)}</span>`;
}

function renderSlaCell(sla) {
  if (!sla) return '—';
  const dotClass = `sla-${sla.semaforo || 'verde'}`;
  return `
    <div>
      <span class="sla-dot ${dotClass}"></span>
      <strong class="small">${escapeHtml(sla.etiqueta)}</strong>
    </div>
    <div class="text-muted" style="font-size:0.75rem;">
      Transc: ${escapeHtml(sla.tiempo_transcurrido)} | Rest: ${escapeHtml(sla.tiempo_restante)}
    </div>
  `;
}

// ---------------- AUTENTICACIÓN ----------------
async function initAuth() {
  try {
    const res = await Api.get('/auth/me');
    onAuthenticated(res.data);
  } catch {
    el('login-view').classList.remove('d-none');
    el('app-view').classList.add('d-none');
  }
}

function onAuthenticated(user) {
  State.user = user;
  el('login-view').classList.add('d-none');
  el('app-view').classList.remove('d-none');

  const isAdmin = user.rol === 'admin_tecnico';
  el('sidebar-user-name').textContent = user.nombre;
  el('sidebar-user-role').textContent = isAdmin ? 'Administrador / Técnico' : 'Usuario Final';

  document.querySelectorAll('[data-role]').forEach((node) => {
    node.classList.toggle('d-none', node.getAttribute('data-role') !== user.rol);
  });

  switchSection(isAdmin ? 'dashboard' : 'tickets');
}

el('login-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = el('login-alert');
  alertBox.classList.add('d-none');
  try {
    const res = await Api.post('/auth/login', {
      email: el('login-email').value.trim(),
      password: el('login-password').value,
    });
    onAuthenticated(res.data);
  } catch (err) {
    alertBox.textContent = err.message;
    alertBox.classList.remove('d-none');
  }
});

el('btn-logout').addEventListener('click', async () => {
  await stopQrScanner();
  await Api.post('/auth/logout');
  State.user = null;
  el('app-view').classList.add('d-none');
  el('login-view').classList.remove('d-none');
});

// ---------------- NAVEGACIÓN ----------------
const SECTION_TITLES = {
  dashboard: 'Dashboard Analítico',
  tickets: 'Gestión de Tickets TI',
  'qr-scanner': 'Lector de Códigos QR',
  activos: 'Inventario de Activos y QR',
  tecnicos: 'Administración de Técnicos y Usuarios',
};

function switchSection(section) {
  if (section !== 'qr-scanner') {
    stopQrScanner();
  }

  document.querySelectorAll('.app-section').forEach((s) => s.classList.add('d-none'));
  const target = el(`section-${section}`);
  if (target) target.classList.remove('d-none');

  document.querySelectorAll('#sidebar-nav .nav-link').forEach((a) => {
    a.classList.toggle('active', a.getAttribute('data-section') === section);
  });

  el('page-title').textContent = SECTION_TITLES[section] || 'HelpDesk ESPEU';
  el('sidebar').classList.remove('show');

  if (section === 'dashboard') loadDashboard();
  if (section === 'tickets') loadTickets();
  if (section === 'qr-scanner') {
    setTimeout(() => el('qr-hid-input')?.focus(), 50);
  }
  if (section === 'activos') loadActivos();
  if (section === 'tecnicos') loadUsuarios();
}

document.querySelectorAll('#sidebar-nav .nav-link').forEach((link) => {
  link.addEventListener('click', (e) => {
    e.preventDefault();
    switchSection(link.getAttribute('data-section'));
  });
});

el('btn-open-sidebar').addEventListener('click', () => el('sidebar').classList.add('show'));
el('btn-close-sidebar').addEventListener('click', () => el('sidebar').classList.remove('show'));
el('btn-quick-qr').addEventListener('click', () => switchSection('qr-scanner'));

// ---------------- DASHBOARD (Chart.js + MongoDB Aggregation) ----------------
async function loadDashboard() {
  try {
    const res = await Api.get('/dashboard');
    const { resumen, por_estado, por_tecnico, sla_por_semana } = res.data;

    el('kpi-total').textContent = resumen.total ?? 0;
    el('kpi-abiertos').textContent = resumen.abiertos ?? 0;
    el('kpi-proceso').textContent = resumen.en_proceso ?? 0;
    el('kpi-resueltos').textContent = (resumen.resueltos ?? 0) + (resumen.cerrados ?? 0);
    el('kpi-sla-incumplido').textContent = resumen.sla_incumplidos ?? 0;

    renderChartEstados(por_estado);
    renderChartTecnicos(por_tecnico);
    renderChartSla(sla_por_semana);
  } catch (err) {
    showAlert(err.message, 'danger');
  }
}

function renderChartEstados(items) {
  if (State.charts.estados) State.charts.estados.destroy();
  State.charts.estados = new Chart(el('chart-estados'), {
    type: 'doughnut',
    data: {
      labels: items.map((i) => i.estado),
      datasets: [{
        data: items.map((i) => i.total),
        backgroundColor: ['#0d6efd', '#ffc107', '#198754', '#6c757d'],
      }],
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } },
  });
}

function renderChartTecnicos(items) {
  if (State.charts.tecnicos) State.charts.tecnicos.destroy();
  State.charts.tecnicos = new Chart(el('chart-tecnicos'), {
    type: 'bar',
    data: {
      labels: items.map((i) => i.nombre),
      datasets: [
        { label: 'Resueltos / Cerrados', data: items.map((i) => i.resueltos), backgroundColor: '#198754' },
        { label: 'Activos (Abierto / Proceso)', data: items.map((i) => i.activos), backgroundColor: '#0d6efd' },
      ],
    },
    options: {
      responsive: true,
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
    },
  });
}

function renderChartSla(items) {
  if (State.charts.sla) State.charts.sla.destroy();
  State.charts.sla = new Chart(el('chart-sla'), {
    type: 'bar',
    data: {
      labels: items.map((i) => i.periodo),
      datasets: [
        { label: 'SLA Cumplido', data: items.map((i) => i.cumplidos), backgroundColor: '#198754' },
        { label: 'SLA Incumplido', data: items.map((i) => i.incumplidos), backgroundColor: '#dc3545' },
      ],
    },
    options: {
      responsive: true,
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
    },
  });
}

// ---------------- TICKETS ----------------
async function loadTickets() {
  const params = new URLSearchParams();
  const q = el('filter-ticket-q').value.trim();
  const est = el('filter-ticket-estado').value;
  const prio = el('filter-ticket-prioridad').value;
  if (q) params.set('q', q);
  if (est) params.set('estado', est);
  if (prio) params.set('prioridad', prio);

  try {
    const res = await Api.get(`/tickets?${params.toString()}`);
    const tickets = res.data || [];
    const tbody = el('tickets-tbody');

    if (tickets.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No hay tickets registrados.</td></tr>';
      return;
    }

    tbody.innerHTML = tickets.map((t) => `
      <tr>
        <td class="fw-bold text-nowrap">${escapeHtml(t.codigo)}</td>
        <td>
          <div class="fw-semibold">${escapeHtml(t.titulo)}</div>
          <div class="text-muted" style="font-size:0.78rem;">
            <i class="bi bi-pc-display"></i> ${escapeHtml(t.activo?.codigo)} — ${escapeHtml(t.activo?.nombre)}
          </div>
        </td>
        <td>${badgePrioridad(t.prioridad)}</td>
        <td>${badgeEstado(t.estado)}</td>
        <td>${t.tecnico_asignado ? escapeHtml(t.tecnico_asignado.nombre) : '<span class="text-muted">Sin asignar</span>'}</td>
        <td>${renderSlaCell(t.sla)}</td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-outline-primary" onclick="openTicketDetail('${t.id}')">
            <i class="bi bi-eye"></i> Ver
          </button>
          <a class="btn btn-sm btn-outline-danger" href="api/tickets/${t.id}/pdf" target="_blank" title="Acta PDF">
            <i class="bi bi-file-earmark-pdf"></i>
          </a>
        </td>
      </tr>
    `).join('');
  } catch (err) {
    showAlert(err.message, 'danger');
  }
}

['filter-ticket-q', 'filter-ticket-estado', 'filter-ticket-prioridad'].forEach((id) => {
  el(id).addEventListener('input', loadTickets);
  el(id).addEventListener('change', loadTickets);
});

async function openNewTicketModal(preselectedActivoId = null) {
  try {
    const res = await Api.get('/activos');
    State.activos = res.data || [];
    const select = el('ticket-activo-id');
    select.innerHTML = State.activos.map((a) =>
      `<option value="${a.id}">${escapeHtml(a.codigo)} — ${escapeHtml(a.nombre)} (${escapeHtml(a.ubicacion)})</option>`
    ).join('');
    if (preselectedActivoId) {
      select.value = preselectedActivoId;
    }
    el('form-new-ticket').reset();
    if (preselectedActivoId) select.value = preselectedActivoId;
    new bootstrap.Modal(el('modal-ticket-form')).show();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
}

el('btn-new-ticket').addEventListener('click', () => openNewTicketModal());

el('form-new-ticket').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    await Api.post('/tickets', {
      activo_id: el('ticket-activo-id').value,
      titulo: el('ticket-titulo').value.trim(),
      prioridad: el('ticket-prioridad').value,
      descripcion: el('ticket-descripcion').value.trim(),
    });
    bootstrap.Modal.getInstance(el('modal-ticket-form')).hide();
    showAlert('Ticket creado correctamente.');
    switchSection('tickets');
  } catch (err) {
    showAlert(err.message, 'danger');
  }
});

window.openTicketDetail = async function (ticketId) {
  try {
    const res = await Api.get(`/tickets/${ticketId}`);
    const t = res.data;
    const isAdmin = State.user?.rol === 'admin_tecnico';

    if (isAdmin && State.tecnicos.length === 0) {
      const uRes = await Api.get('/usuarios?rol=admin_tecnico&activo=true');
      State.tecnicos = uRes.data || [];
    }

    const tecnicoOpts = State.tecnicos.map((tec) =>
      `<option value="${tec.id}" ${t.tecnico_asignado?.usuario_id === tec.id ? 'selected' : ''}>${escapeHtml(tec.nombre)} (${escapeHtml(tec.departamento)})</option>`
    ).join('');

    const adminControls = isAdmin ? `
      <div class="row g-2 bg-light p-3 rounded border mb-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Asignar Técnico</label>
          <div class="input-group input-group-sm">
            <select id="detail-assign-select" class="form-select">${tecnicoOpts}</select>
            <button class="btn btn-espe" onclick="assignTicket('${t.id}')">Asignar</button>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Cambiar Estado</label>
          <div class="input-group input-group-sm">
            <select id="detail-status-select" class="form-select">
              ${['Abierto', 'En Proceso', 'Resuelto', 'Cerrado'].map((est) =>
                `<option value="${est}" ${t.estado === est ? 'selected' : ''}>${est}</option>`
              ).join('')}
            </select>
            <button class="btn btn-primary" onclick="changeTicketStatus('${t.id}')">Actualizar</button>
          </div>
        </div>
      </div>
    ` : '';

    const comentariosHtml = (t.comentarios || []).length === 0
      ? '<p class="text-muted small">Sin comentarios aún.</p>'
      : t.comentarios.map((c) => `
          <div class="border rounded p-2 mb-2 bg-white">
            <div class="d-flex justify-content-between small">
              <strong>${escapeHtml(c.autor_nombre)}</strong>
              <span class="text-muted">${fmtDate(c.fecha)}</span>
            </div>
            <div class="small mt-1">${escapeHtml(c.mensaje)}</div>
          </div>
        `).join('');

    const historialHtml = (t.historial || []).map((h) => `
      <li class="list-group-item py-1 px-2 small">
        <span class="text-muted">${fmtDate(h.fecha)}</span> —
        <strong>${escapeHtml(h.accion)}</strong>: ${escapeHtml(h.detalle)}
        <em>(${escapeHtml(h.usuario_nombre)})</em>
      </li>
    `).join('');

    el('modal-ticket-title').textContent = `${t.codigo} — ${t.titulo}`;
    el('modal-ticket-body').innerHTML = `
      <div class="d-flex flex-wrap gap-2 mb-3 align-items-center justify-content-between">
        <div>${badgeEstado(t.estado)} ${badgePrioridad(t.prioridad)}</div>
        <a href="api/tickets/${t.id}/pdf" target="_blank" class="btn btn-sm btn-danger">
          <i class="bi bi-file-earmark-pdf me-1"></i> Descargar Acta PDF
        </a>
      </div>
      <div class="mb-3 small">
        <div><strong>Activo:</strong> ${escapeHtml(t.activo?.codigo)} — ${escapeHtml(t.activo?.nombre)} (${escapeHtml(t.activo?.ubicacion)})</div>
        <div><strong>Solicitante:</strong> ${escapeHtml(t.solicitante?.nombre)} (${escapeHtml(t.solicitante?.email)})</div>
        <div class="mt-2 p-2 bg-light rounded border">${escapeHtml(t.descripcion)}</div>
      </div>
      <div class="mb-3 p-2 border rounded">${renderSlaCell(t.sla)}</div>
      ${adminControls}
      <h6 class="fw-bold small">Comentarios</h6>
      <div class="mb-2">${comentariosHtml}</div>
      <div class="input-group input-group-sm mb-3">
        <input type="text" id="detail-comment-input" class="form-control" placeholder="Escribir comentario o seguimiento...">
        <button class="btn btn-espe" onclick="addTicketComment('${t.id}')">Enviar</button>
      </div>
      <h6 class="fw-bold small">Historial de Cambios (MongoDB Anidado)</h6>
      <ul class="list-group list-group-flush border rounded">${historialHtml}</ul>
    `;

    bootstrap.Modal.getOrCreateInstance(el('modal-ticket-detail')).show();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
};

window.assignTicket = async function (ticketId) {
  try {
    const tecnicoId = el('detail-assign-select').value;
    await Api.patch(`/tickets/${ticketId}/asignar`, { tecnico_id: tecnicoId });
    showAlert('Técnico asignado.');
    openTicketDetail(ticketId);
    loadTickets();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
};

window.changeTicketStatus = async function (ticketId) {
  try {
    const estado = el('detail-status-select').value;
    await Api.patch(`/tickets/${ticketId}/estado`, { estado });
    showAlert('Estado actualizado.');
    openTicketDetail(ticketId);
    loadTickets();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
};

window.addTicketComment = async function (ticketId) {
  const input = el('detail-comment-input');
  const mensaje = input.value.trim();
  if (!mensaje) return;
  try {
    await Api.post(`/tickets/${ticketId}/comentarios`, { mensaje });
    input.value = '';
    openTicketDetail(ticketId);
  } catch (err) {
    showAlert(err.message, 'danger');
  }
};

// ---------------- LECTOR QR REAL (html5-qrcode) ----------------
async function startQrScanner() {
  if (State.qrRunning) return;
  const statusEl = el('qr-status');
  try {
    State.qrScanner = new Html5Qrcode('qr-reader');
    await State.qrScanner.start(
      { facingMode: 'environment' },
      { fps: 10, qrbox: { width: 220, height: 220 } },
      async (decodedText) => {
        await stopQrScanner();
        statusEl.innerHTML = `<span class="text-success fw-semibold">Código detectado: ${escapeHtml(decodedText)}</span>`;
        await lookupAssetByQr(decodedText.trim());
      }
    );
    State.qrRunning = true;
    el('btn-start-qr').classList.add('d-none');
    el('btn-stop-qr').classList.remove('d-none');
    statusEl.textContent = 'Cámara activa. Apunte al código QR del equipo.';
  } catch (err) {
    statusEl.innerHTML = `<span class="text-danger">No se pudo iniciar la cámara: ${escapeHtml(err.message || err)}. Verifique permisos de cámara y conexión HTTPS/localhost.</span>`;
  }
}

async function stopQrScanner() {
  if (State.qrScanner && State.qrRunning) {
    try {
      await State.qrScanner.stop();
      await State.qrScanner.clear();
    } catch { /* ignore */ }
  }
  State.qrRunning = false;
  el('btn-start-qr').classList.remove('d-none');
  el('btn-stop-qr').classList.add('d-none');
}

async function lookupAssetByQr(codigo) {
  const panel = el('qr-result-panel');
  panel.innerHTML = '<div class="text-center py-4">Consultando equipo en MongoDB...</div>';
  try {
    const res = await Api.get(`/activos?codigo=${encodeURIComponent(codigo)}`);
    const { activo, tickets } = res.data;
    const isAdmin = State.user?.rol === 'admin_tecnico';
    const openTickets = (tickets || []).filter((t) => t.estado === 'Abierto');

    const quickAttendBtn = (isAdmin && openTickets.length > 0)
      ? `<button class="btn btn-warning btn-sm fw-semibold" onclick="atenderEnSitioDesdeQr('${openTickets[0].id}', '${escapeHtml(activo.codigo)}')">
           <i class="bi bi-wrench-adjustable me-1"></i> Atender en sitio (Pasar a En Proceso)
         </button>`
      : '';

    const ticketsHtml = (tickets || []).length === 0
      ? '<div class="text-muted small">Sin incidencias previas registradas.</div>'
      : tickets.map((t) => `
          <div class="border rounded p-2 mb-2 small d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <strong>${escapeHtml(t.codigo)}</strong> — ${escapeHtml(t.titulo)}
              <div class="text-muted">${fmtDate(t.fecha_creacion)} • Prioridad: ${escapeHtml(t.prioridad)}</div>
            </div>
            <div class="d-flex align-items-center gap-2">
              ${badgeEstado(t.estado)}
              ${(isAdmin && t.estado === 'Abierto')
                ? `<button class="btn btn-outline-warning btn-sm py-0 px-2" onclick="atenderEnSitioDesdeQr('${t.id}', '${escapeHtml(activo.codigo)}')" title="Pasar a En Proceso">Atender</button>`
                : ''}
            </div>
          </div>
        `).join('');

    panel.innerHTML = `
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
          <span class="badge bg-success mb-1">${escapeHtml(activo.codigo)}</span>
          <h5 class="fw-bold mb-0">${escapeHtml(activo.nombre)}</h5>
          <div class="small text-muted">${escapeHtml(activo.marca)} ${escapeHtml(activo.modelo)} • Serie: ${escapeHtml(activo.numero_serie)}</div>
          <div class="small text-muted">Ubicación: ${escapeHtml(activo.ubicacion)} • Estado: <strong>${escapeHtml(activo.estado)}</strong></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
          ${quickAttendBtn}
          <button class="btn btn-espe btn-sm" onclick="openNewTicketModal('${activo.id}')">
            <i class="bi bi-plus-circle me-1"></i> Nuevo Ticket
          </button>
        </div>
      </div>
      <h6 class="fw-bold small border-top pt-2">Historial de Incidencias del Equipo (${tickets.length})</h6>
      ${ticketsHtml}
    `;
  } catch (err) {
    panel.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(err.message)}</div>`;
  }
}

window.atenderEnSitioDesdeQr = async (ticketId, codigoActivo) => {
  try {
    await Api.patch(`/tickets/${ticketId}/estado`, { estado: 'En Proceso' });
    showAlert('Ticket actualizado a "En Proceso" para atención en sitio.');
    await lookupAssetByQr(codigoActivo);
  } catch (err) {
    showAlert(err.message, 'danger');
  }
};

function submitHidQr() {
  const input = el('qr-hid-input');
  const codigo = input.value.trim();
  if (!codigo) return;
  el('qr-status').innerHTML = `<span class="text-success fw-semibold">Código ingresado: ${escapeHtml(codigo)}</span>`;
  lookupAssetByQr(codigo);
  input.select();
}

el('qr-hid-input').addEventListener('keydown', (e) => {
  if (e.key === 'Enter') {
    e.preventDefault();
    submitHidQr();
  }
});
el('btn-qr-hid-search').addEventListener('click', submitHidQr);
el('btn-start-qr').addEventListener('click', startQrScanner);
el('btn-stop-qr').addEventListener('click', stopQrScanner);

// ---------------- ACTIVOS ----------------
async function loadActivos() {
  const params = new URLSearchParams();
  const q = el('filter-asset-q').value.trim();
  const cat = el('filter-asset-cat').value;
  if (q) params.set('q', q);
  if (cat) params.set('categoria', cat);

  try {
    const res = await Api.get(`/activos?${params.toString()}`);
    State.activos = res.data || [];
    const tbody = el('activos-tbody');
    if (State.activos.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No hay activos registrados.</td></tr>';
      return;
    }
    tbody.innerHTML = State.activos.map((a) => `
      <tr>
        <td class="fw-bold">${escapeHtml(a.codigo)}</td>
        <td>
          <div class="fw-semibold">${escapeHtml(a.nombre)}</div>
          <small class="text-muted">${escapeHtml(a.marca)} ${escapeHtml(a.modelo)}</small>
        </td>
        <td>${escapeHtml(a.categoria)}</td>
        <td>${escapeHtml(a.numero_serie)}</td>
        <td>${escapeHtml(a.ubicacion)}</td>
        <td><span class="badge ${a.estado === 'Operativo' ? 'bg-success' : 'bg-warning text-dark'}">${escapeHtml(a.estado)}</span></td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-outline-dark" onclick="viewAssetQr('${a.id}', '${escapeHtml(a.codigo)}', '${escapeHtml(a.nombre)}')" title="Ver QR">
            <i class="bi bi-qr-code"></i>
          </button>
          <button class="btn btn-sm btn-outline-primary" onclick="editAsset('${a.id}')" title="Editar">
            <i class="bi bi-pencil"></i>
          </button>
          <button class="btn btn-sm btn-outline-danger" onclick="deleteAsset('${a.id}', '${escapeHtml(a.codigo)}')" title="Eliminar">
            <i class="bi bi-trash"></i>
          </button>
        </td>
      </tr>
    `).join('');
  } catch (err) {
    showAlert(err.message, 'danger');
  }
}

['filter-asset-q', 'filter-asset-cat'].forEach((id) => {
  el(id).addEventListener('input', loadActivos);
  el(id).addEventListener('change', loadActivos);
});

el('btn-new-asset').addEventListener('click', () => {
  el('modal-asset-title').textContent = 'Registrar Activo';
  el('form-asset').reset();
  el('asset-id').value = '';
  new bootstrap.Modal(el('modal-asset-form')).show();
});

window.editAsset = function (id) {
  const a = State.activos.find((x) => x.id === id);
  if (!a) return;
  el('modal-asset-title').textContent = `Editar Activo ${a.codigo}`;
  el('asset-id').value = a.id;
  el('asset-codigo').value = a.codigo;
  el('asset-categoria').value = a.categoria;
  el('asset-nombre').value = a.nombre;
  el('asset-marca').value = a.marca;
  el('asset-modelo').value = a.modelo;
  el('asset-serie').value = a.numero_serie;
  el('asset-estado').value = a.estado;
  el('asset-ubicacion').value = a.ubicacion;
  new bootstrap.Modal(el('modal-asset-form')).show();
};

el('form-asset').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = el('asset-id').value;
  const payload = {
    codigo: el('asset-codigo').value.trim(),
    categoria: el('asset-categoria').value,
    nombre: el('asset-nombre').value.trim(),
    marca: el('asset-marca').value.trim(),
    modelo: el('asset-modelo').value.trim(),
    numero_serie: el('asset-serie').value.trim(),
    estado: el('asset-estado').value,
    ubicacion: el('asset-ubicacion').value.trim(),
  };

  try {
    if (id) {
      await Api.put(`/activos/${id}`, payload);
      showAlert('Activo actualizado correctamente.');
    } else {
      await Api.post('/activos', payload);
      showAlert('Activo registrado y código QR generado.');
    }
    bootstrap.Modal.getInstance(el('modal-asset-form')).hide();
    loadActivos();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
});

window.deleteAsset = async function (id, codigo) {
  if (!confirm(`¿Eliminar el activo ${codigo}?`)) return;
  try {
    await Api.delete(`/activos/${id}`);
    showAlert('Activo eliminado.');
    loadActivos();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
};

window.viewAssetQr = function (id, codigo, nombre) {
  el('qr-modal-title').textContent = `Código QR — ${codigo}`;
  el('qr-modal-img').src = `api/activos/${id}/qr?t=${Date.now()}`;
  el('qr-modal-code').textContent = codigo;
  el('qr-modal-name').textContent = nombre;
  el('qr-modal-download').href = `api/activos/${id}/qr?download=1`;
  new bootstrap.Modal(el('modal-qr-view')).show();
};

// ---------------- TÉCNICOS Y USUARIOS ----------------
async function loadUsuarios() {
  try {
    const res = await Api.get('/usuarios');
    const users = res.data || [];
    State.tecnicos = users.filter((u) => u.rol === 'admin_tecnico' && u.activo);
    const tbody = el('usuarios-tbody');
    tbody.innerHTML = users.map((u) => `
      <tr>
        <td class="fw-semibold">${escapeHtml(u.nombre)}</td>
        <td>${escapeHtml(u.email)}</td>
        <td><span class="badge ${u.rol === 'admin_tecnico' ? 'bg-dark' : 'bg-info text-dark'}">${u.rol === 'admin_tecnico' ? 'Administrador / Técnico' : 'Usuario Final'}</span></td>
        <td>${escapeHtml(u.departamento)}</td>
        <td><span class="badge ${u.activo ? 'bg-success' : 'bg-secondary'}">${u.activo ? 'Activo' : 'Inactivo'}</span></td>
        <td class="text-end">
          ${u.id !== State.user?.id ? `
            <button class="btn btn-sm ${u.activo ? 'btn-outline-warning' : 'btn-outline-success'}" onclick="toggleUserActive('${u.id}', ${!u.activo})">
              ${u.activo ? 'Desactivar' : 'Activar'}
            </button>` : '<span class="text-muted small">En sesión</span>'}
        </td>
      </tr>
    `).join('');
  } catch (err) {
    showAlert(err.message, 'danger');
  }
}

el('btn-new-user').addEventListener('click', () => {
  el('form-user').reset();
  new bootstrap.Modal(el('modal-user-form')).show();
});

el('form-user').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    await Api.post('/usuarios', {
      nombre: el('user-nombre').value.trim(),
      email: el('user-email').value.trim(),
      password: el('user-password').value,
      rol: el('user-rol').value,
      departamento: el('user-depto').value.trim(),
    });
    bootstrap.Modal.getInstance(el('modal-user-form')).hide();
    showAlert('Usuario registrado correctamente.');
    loadUsuarios();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
});

window.toggleUserActive = async function (id, nuevoEstado) {
  try {
    await Api.patch(`/usuarios/${id}/estado`, { activo: nuevoEstado });
    showAlert(nuevoEstado ? 'Usuario activado.' : 'Usuario desactivado.');
    loadUsuarios();
  } catch (err) {
    showAlert(err.message, 'danger');
  }
};

// Iniciar
initAuth();

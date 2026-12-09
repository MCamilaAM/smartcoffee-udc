@extends('layouts.app')

@section('titulo', 'SmartCoffee UDC — Consola Administrativa')
@section('header_titulo', 'SmartCoffee UDC — Administración')
@section('header_subtitulo', 'Menú Diario (Almuerzos Comunes + Patacones Especiales), Parámetros y Personal')

@section('contenido')
<div class="admin-shell">
  <!-- Barra lateral Ink con Logo Oficial -->
  <aside class="admin-sidebar">
    <div class="sidebar-logo-box">
      <img src="/img/logo_smartcoffee.png" alt="Logo SmartCoffee UDC" />
    </div>
    <button id="nav-menu" class="sidebar-btn active" onclick="mostrarSeccion('menu')">Menú Diario y Cupos</button>
    <button id="nav-parametros" class="sidebar-btn" onclick="mostrarSeccion('parametros')">Parámetros Operativos</button>
    <button id="nav-personal" class="sidebar-btn" onclick="mostrarSeccion('personal')">Personal de Cafetería</button>
    <button id="nav-auditoria" class="sidebar-btn" onclick="mostrarSeccion('auditoria')">Bitácora Auditoría</button>
    <hr style="border:none;border-top:1px dashed rgba(253,246,231,0.22);margin:10px 0;" />
    <a class="sidebar-btn" href="/cocina" target="_blank" style="text-decoration:none;">Panel Cocina ↗</a>
    <a class="sidebar-btn" href="/despacho" target="_blank" style="text-decoration:none;">Panel Despacho ↗</a>
  </aside>

  <section class="admin-content">
    <!-- KPIs superiores -->
    <div class="kpi-grid">
      <div class="kpi-card">
        <div class="kpi-label">Cupo Diario Total</div>
        <div id="kpi-cupo-total" class="kpi-value">--</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Cupos Disponibles</div>
        <div id="kpi-cupo-restante" class="kpi-value" style="color:var(--verde-txt);">--</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Hora de Corte (RNF-09)</div>
        <div id="kpi-hora-corte" class="kpi-value" style="font-size:23px;margin-top:6px;">--</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Estado Menú del Día</div>
        <div id="kpi-estado-menu" style="margin-top:10px;">--</div>
      </div>
    </div>

    <div id="alerta-admin" class="alert hidden"></div>

    <!-- SECCIÓN 1: CUS-11 Publicar Menú Diario (3 Opciones Comunes + Patacones Especiales) -->
    <div id="sec-menu">
      <div class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">Configuración del Menú Diario (CUS-11 / RF-02)</h2>
            <p class="text-muted">Seleccione las opciones de <strong>almuerzos comunes (Buffet)</strong> disponibles según el día (habitualmente 3), los patacones especiales y las franjas de entrega (11:30 a.m. – 1:30 p.m.).</p>
          </div>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <input id="menu-fecha" type="date" class="form-control" style="width:auto;" onchange="cargarConfiguracionMenu()" />
            <button id="btn-publicar-menu" class="btn btn-primary" onclick="publicarMenuDiario()">Publicar Menú del Día</button>
          </div>
        </div>

        <div id="aviso-reservas-existentes" class="alert alert-warning hidden"></div>

        <div class="form-row mb-2">
          <div class="form-group">
            <label class="form-label">Cupo Diario Total (raciones)</label>
            <input id="menu-cupo-total" type="number" min="1" class="form-control" oninput="recalcularCoherencia()" />
          </div>
          <div class="form-group">
            <label class="form-label">Hora de Corte de la Jornada</label>
            <input id="menu-hora-corte" type="time" class="form-control" />
          </div>
          <div class="form-group">
            <label class="form-label">Validación de Coherencia (RDA-04)</label>
            <div id="resumen-coherencia" style="padding:10px 12px;border-radius:12px;border:2px solid var(--tinta);font-size:12.5px;font-weight:700;">--</div>
          </div>
        </div>

        <!-- Selector rápido de opciones de Almuerzo Común desde el Catálogo -->
        <div style="background:var(--crema-card);border:2px dashed var(--borde-suave);border-radius:14px;padding:16px;margin-bottom:18px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
            <div>
              <strong class="font-display" style="font-size:16px;">Selector del Catálogo — Almuerzos Comunes (Buffet) de la Jornada</strong>
              <p class="text-muted" style="font-size:12px;">Activa o desactiva libremente las opciones del día según disponibilidad (lo usual son 3 opciones: Milanesa de Pollo, Filete de Pescado, Carne Asada, Lomo Salteado, etc.).</p>
            </div>
            <span id="badge-conteo-comunes" class="badge badge-green">3 comunes (usual: 3)</span>
          </div>
          <div id="selector-catalogo-comunes" class="catalog-picker" style="margin-bottom:0;"></div>
        </div>

        <!-- Tabla de Platos Seleccionados (3 Comunes + Especiales) -->
        <div style="display:flex;justify-content:space-between;align-items:center;margin:16px 0 10px;flex-wrap:wrap;gap:8px;">
          <h3 style="font-size:17px;">Platos del Día, Cupos y Tarifas Diferenciadas (COP)</h3>
          <button type="button" class="btn btn-outline btn-sm" onclick="agregarFilaPlato()">+ Nuevo Plato Personalizado</button>
        </div>

        <div class="table-wrap mb-2">
          <table>
            <thead>
              <tr>
                <th>Nombre / Guarniciones</th>
                <th>Categoría</th>
                <th>Cupo</th>
                <th>Estudiante</th>
                <th>Docente</th>
                <th>Admin.</th>
                <th>Visitante</th>
                <th></th>
              </tr>
            </thead>
            <tbody id="tbody-platos"></tbody>
          </table>
        </div>

        <!-- Franjas Horarias -->
        <div style="display:flex;justify-content:space-between;align-items:center;margin:20px 0 10px;">
          <h3 style="font-size:17px;">Franjas Horarias de Recogida (Formato a.m. / p.m.)</h3>
          <button type="button" class="btn btn-outline btn-sm" onclick="agregarFilaFranja()">+ Agregar Franja</button>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Hora Inicio</th>
                <th>Hora Fin</th>
                <th>Etiqueta Visible</th>
                <th>Cupo Máximo</th>
                <th>Disponible</th>
                <th></th>
              </tr>
            </thead>
            <tbody id="tbody-franjas"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- SECCIÓN 2: Parámetros Operativos (RNF-09 sin modificar código) -->
    <div id="sec-parametros" class="hidden">
      <div class="card" style="max-width:720px;">
        <div class="card-header">
          <div>
            <h2 class="card-title">Parámetros Operativos del Sistema (RNF-09)</h2>
            <p class="text-muted">Ajuste hora de corte, duración de franjas y tiempos de retención/tolerancia sin tocar código fuente.</p>
          </div>
        </div>

        <form onsubmit="guardarParametros(event)">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Hora de Corte Diaria</label>
              <input id="param-hora-corte" type="time" class="form-control" required />
              <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;">
                <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('param-hora-corte').value='11:00'">11:00 a.m. (Oficial)</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('param-hora-corte').value='13:00'">1:00 p.m. (Extendido)</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('param-hora-corte').value='23:55'">11:55 p.m. (Pruebas)</button>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Duración Estándar de Franja (min)</label>
              <input id="param-duracion" type="number" min="5" max="240" class="form-control" required />
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Retención de Pago (min — RF-05)</label>
              <input id="param-retencion" type="number" min="1" max="60" class="form-control" required />
            </div>
            <div class="form-group">
              <label class="form-label">Tolerancia Post-Franja (min — RF-10)</label>
              <input id="param-tolerancia" type="number" min="0" max="60" class="form-control" required />
            </div>
          </div>

          <button type="submit" class="btn btn-primary mt-1">Guardar Parámetros Operativos</button>
        </form>
      </div>
    </div>

    <!-- SECCIÓN 3: CUS-01 (Parte B) Gestión de Personal de Cafetería -->
    <div id="sec-personal" class="hidden">
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px;align-items:start;">
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">Personal de Cafetería (CUS-01 Parte B)</h2>
            <button class="btn btn-outline btn-sm" onclick="cargarPersonal()">Actualizar</button>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Nombre / Correo</th>
                  <th>Rol RBAC</th>
                  <th>Estación / Turno</th>
                  <th>Estado</th>
                  <th>Acción</th>
                </tr>
              </thead>
              <tbody id="tbody-personal"></tbody>
            </table>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h2 class="card-title">Aprovisionar Nuevo Personal</h2>
          </div>
          <p class="text-muted mb-2">El personal de cafetería nunca se autorregistra; el Administrador crea y entrega las credenciales aquí.</p>

          <form onsubmit="crearPersonal(event)">
            <div class="form-group">
              <label class="form-label">Nombre completo</label>
              <input id="per-nombre" type="text" class="form-control" required />
            </div>
            <div class="form-group">
              <label class="form-label">Correo electrónico</label>
              <input id="per-correo" type="email" class="form-control" required />
            </div>
            <div class="form-group">
              <label class="form-label">Contraseña inicial</label>
              <input id="per-clave" type="password" class="form-control" required minlength="6" />
            </div>
            <div class="form-group">
              <label class="form-label">Rol interno (RBAC)</label>
              <select id="per-rol" class="form-control">
                <option value="DESPACHADOR">Despachador</option>
                <option value="PERSONAL_COCINA">Personal de Cocina</option>
                <option value="CAJERO">Cajero</option>
                <option value="ADMINISTRADOR_GENERAL">Administrador General</option>
              </select>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label">Turno</label>
                <input id="per-turno" type="text" class="form-control" value="Almuerzo (11:00am - 2:30pm)" maxlength="30" />
              </div>
              <div class="form-group">
                <label class="form-label">Punto asignado</label>
                <input id="per-punto" type="text" class="form-control" placeholder="Ej. Punto de Entrega #2" maxlength="60" />
              </div>
            </div>
            <button type="submit" class="btn btn-dark btn-block">Crear Cuenta de Personal</button>
          </form>
        </div>
      </div>
    </div>

    <!-- SECCIÓN 4: Bitácora de Auditoría de No Repudio (RNF-08) -->
    <div id="sec-auditoria" class="hidden">
      <div class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">Bitácora de Auditoría de No Repudio (RNF-08)</h2>
            <p class="text-muted">Almacenamiento activo 6 meses y archivado lógico posterior en <code>smartcoffee_historico</code>.</p>
          </div>
          <button class="btn btn-outline btn-sm" onclick="cargarAuditoria()">Refrescar</button>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Fecha y Hora</th>
                <th>Tipo de Evento</th>
                <th>Usuario</th>
                <th>Detalle</th>
              </tr>
            </thead>
            <tbody id="tbody-auditoria"></tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>
  const usuarioAdmin = SmartCoffee.exigirRol(['ADMINISTRADOR_GENERAL']);
  let catalogoGlobal = [];
  let platosEdit = [];
  let franjasEdit = [];

  if (usuarioAdmin) {
    document.getElementById('ws-status-badge').classList.remove('hidden');
    document.getElementById('menu-fecha').value = new Date().toLocaleDateString('en-CA');
    cargarConfiguracionMenu();
    cargarPersonal();

    SmartCoffee.conectarWS(['cupos'], (evento) => {
      if (evento === 'cupos_actualizados' || evento === 'menu_publicado') {
        cargarConfiguracionMenu(true);
      }
    });
  }

  function mostrarAlertaAdmin(msg, tipo = 'success') {
    const el = document.getElementById('alerta-admin');
    el.className = `alert alert-${tipo}`;
    el.textContent = msg;
    el.classList.remove('hidden');
  }

  function mostrarSeccion(sec) {
    ['menu', 'parametros', 'personal', 'auditoria'].forEach((s) => {
      document.getElementById(`sec-${s}`).classList.toggle('hidden', s !== sec);
      document.getElementById(`nav-${s}`).classList.toggle('active', s === sec);
    });
    document.getElementById('alerta-admin').classList.add('hidden');
    if (sec === 'personal') cargarPersonal();
    if (sec === 'auditoria') cargarAuditoria();
  }

  async function cargarConfiguracionMenu(silencioso = false) {
    const fecha = document.getElementById('menu-fecha').value;
    try {
      const cfg = await SmartCoffee.api.get(`/admin/configuracion-menu?fecha=${encodeURIComponent(fecha)}`);
      catalogoGlobal = cfg.catalogo_platos || [];

      if (cfg.parametros) {
        document.getElementById('kpi-hora-corte').textContent =
          cfg.parametros.hora_corte_etiqueta || SmartCoffee.formatearHora12(cfg.parametros.hora_corte);
        if (!silencioso) {
          document.getElementById('param-hora-corte').value = cfg.parametros.hora_corte.substring(0, 5);
          document.getElementById('param-duracion').value = cfg.parametros.duracion_franja_min;
          document.getElementById('param-retencion').value = cfg.parametros.minutos_retencion;
          document.getElementById('param-tolerancia').value = cfg.parametros.minutos_tolerancia;
        }
      }

      if (cfg.menu) {
        document.getElementById('kpi-cupo-total').textContent = cfg.menu.cupo_total_diario;
        document.getElementById('kpi-cupo-restante').textContent = cfg.menu.cupo_restante_total;
        document.getElementById('kpi-estado-menu').innerHTML = cfg.menu.estado_publicacion
          ? '<span class="badge badge-green">Publicado ✓</span>'
          : '<span class="badge badge-amber">Borrador</span>';

        const aviso = document.getElementById('aviso-reservas-existentes');
        if (cfg.menu.tiene_reservas) {
          aviso.textContent = 'Esta fecha ya posee reservas registradas. Para proteger los cupos comprometidos, su estructura queda bloqueada (puede planificar el menú del día siguiente o editar parámetros operativos).';
          aviso.classList.remove('hidden');
        } else {
          aviso.classList.add('hidden');
        }

        if (!silencioso) {
          document.getElementById('menu-cupo-total').value = cfg.menu.cupo_total_diario;
          document.getElementById('menu-hora-corte').value = cfg.menu.hora_corte.substring(0, 5);
          platosEdit = cfg.menu.platos.map((p) => ({
            id_plato: p.id_plato,
            nombre: p.nombre,
            descripcion: p.descripcion || '',
            categoria: p.categoria,
            cupo_inicial: p.cupo_inicial,
            tarifas: {
              ESTUDIANTE: p.tarifas.ESTUDIANTE || 9000,
              DOCENTE: p.tarifas.DOCENTE || 11000,
              ADMINISTRATIVO: p.tarifas.ADMINISTRATIVO || 10500,
              VISITANTE: p.tarifas.VISITANTE || 13500,
            },
          }));
          franjasEdit = cfg.menu.franjas.map((f) => ({
            hora_inicio: f.hora_inicio.substring(0, 5),
            hora_fin: f.hora_fin.substring(0, 5),
            cupo_maximo: f.cupo_maximo,
            cupo_disponible: f.cupo_disponible,
          }));
          renderizarTablasMenu();
        }
      } else {
        document.getElementById('kpi-cupo-total').textContent = '0';
        document.getElementById('kpi-cupo-restante').textContent = '0';
        document.getElementById('kpi-estado-menu').innerHTML = '<span class="badge badge-gray">No publicado</span>';
        document.getElementById('aviso-reservas-existentes').classList.add('hidden');

        if (!silencioso) {
          document.getElementById('menu-cupo-total').value = 200;
          document.getElementById('menu-hora-corte').value = cfg.parametros ? cfg.parametros.hora_corte.substring(0, 5) : '11:00';
          const comunesCat = catalogoGlobal.filter((p) => p.categoria === 'BUFFET').slice(0, 3);
          const especialesCat = catalogoGlobal.filter((p) => p.categoria === 'PEDIDO_ESPECIAL');
          platosEdit = [
            ...comunesCat.map((p, idx) => ({
              id_plato: p.id_plato,
              nombre: p.nombre,
              descripcion: p.descripcion || '',
              categoria: 'BUFFET',
              cupo_inicial: idx === 0 ? 50 : 45,
              tarifas: { ...p.tarifas },
            })),
            ...especialesCat.map((p) => ({
              id_plato: p.id_plato,
              nombre: p.nombre,
              descripcion: p.descripcion || '',
              categoria: 'PEDIDO_ESPECIAL',
              cupo_inicial: 20,
              tarifas: { ...p.tarifas },
            })),
          ];
          franjasEdit = [
            { hora_inicio: '11:30', hora_fin: '12:00', cupo_maximo: 50, cupo_disponible: 50 },
            { hora_inicio: '12:00', hora_fin: '12:30', cupo_maximo: 60, cupo_disponible: 60 },
            { hora_inicio: '12:30', hora_fin: '13:00', cupo_maximo: 50, cupo_disponible: 50 },
            { hora_inicio: '13:00', hora_fin: '13:30', cupo_maximo: 40, cupo_disponible: 40 },
          ];
          renderizarTablasMenu();
        }
      }
    } catch (err) {
      mostrarAlertaAdmin(err.message, 'danger');
    }
  }

  function toggleComunCatalogo(idPlato) {
    const idx = platosEdit.findIndex((p) => p.id_plato === idPlato);
    if (idx >= 0) {
      platosEdit.splice(idx, 1);
    } else {
      const cat = catalogoGlobal.find((c) => c.id_plato === idPlato);
      if (!cat) return;
      platosEdit.unshift({
        id_plato: cat.id_plato,
        nombre: cat.nombre,
        descripcion: cat.descripcion || '',
        categoria: 'BUFFET',
        cupo_inicial: 45,
        tarifas: {
          ESTUDIANTE: cat.tarifas.ESTUDIANTE || 9000,
          DOCENTE: cat.tarifas.DOCENTE || 11000,
          ADMINISTRATIVO: cat.tarifas.ADMINISTRATIVO || 10500,
          VISITANTE: cat.tarifas.VISITANTE || 13500,
        },
      });
    }
    renderizarTablasMenu();
  }

  function renderizarTablasMenu() {
    // 1. Selector de los 3 almuerzos comunes del catálogo
    const comunesCat = catalogoGlobal.filter((c) => c.categoria === 'BUFFET');
    const idsElegidos = new Set(platosEdit.filter((p) => p.categoria === 'BUFFET').map((p) => p.id_plato));
    const selector = document.getElementById('selector-catalogo-comunes');
    selector.innerHTML = comunesCat.map((c) => {
      const picked = idsElegidos.has(c.id_plato);
      return `
        <div class="catalog-chip ${picked ? 'picked' : ''}" onclick="toggleComunCatalogo(${c.id_plato})">
          <div>
            <strong style="font-size:13.5px;">${SmartCoffee.escaparHtml(c.nombre)}</strong><br />
            <span class="text-muted" style="font-size:11.5px;">Est: ${SmartCoffee.formatoCOP(c.tarifas.ESTUDIANTE)}</span>
          </div>
          <span class="badge ${picked ? 'badge-brown' : 'badge-gray'}">${picked ? '✓ En menú' : '+ Elegir'}</span>
        </div>
      `;
    }).join('');

    // 2. Tabla de platos del día
    const tbPlatos = document.getElementById('tbody-platos');
    tbPlatos.innerHTML = platosEdit.map((p, i) => `
      <tr>
        <td style="min-width:210px;">
          <input class="form-control mb-1" value="${SmartCoffee.escaparHtml(p.nombre)}" placeholder="Nombre del plato" onchange="platosEdit[${i}].nombre=this.value" />
          <input class="form-control" style="font-size:12px;" value="${SmartCoffee.escaparHtml(p.descripcion)}" placeholder="Guarniciones / descripción" onchange="platosEdit[${i}].descripcion=this.value" />
        </td>
        <td style="min-width:165px;">
          <select class="form-control" onchange="platosEdit[${i}].categoria=this.value;recalcularCoherencia();">
            <option value="BUFFET" ${p.categoria === 'BUFFET' ? 'selected' : ''}>Almuerzo Común</option>
            <option value="PEDIDO_ESPECIAL" ${p.categoria === 'PEDIDO_ESPECIAL' ? 'selected' : ''}>Especial (Patacón)</option>
          </select>
        </td>
        <td style="width:92px;"><input type="number" min="1" class="form-control" value="${p.cupo_inicial}" oninput="platosEdit[${i}].cupo_inicial=Number(this.value||0);recalcularCoherencia();" /></td>
        <td style="width:105px;"><input type="number" min="100" step="500" class="form-control" value="${p.tarifas.ESTUDIANTE}" onchange="platosEdit[${i}].tarifas.ESTUDIANTE=Number(this.value||0)" /></td>
        <td style="width:105px;"><input type="number" min="100" step="500" class="form-control" value="${p.tarifas.DOCENTE}" onchange="platosEdit[${i}].tarifas.DOCENTE=Number(this.value||0)" /></td>
        <td style="width:105px;"><input type="number" min="100" step="500" class="form-control" value="${p.tarifas.ADMINISTRATIVO}" onchange="platosEdit[${i}].tarifas.ADMINISTRATIVO=Number(this.value||0)" /></td>
        <td style="width:105px;"><input type="number" min="100" step="500" class="form-control" value="${p.tarifas.VISITANTE}" onchange="platosEdit[${i}].tarifas.VISITANTE=Number(this.value||0)" /></td>
        <td><button type="button" class="btn btn-outline btn-sm" onclick="platosEdit.splice(${i},1);renderizarTablasMenu();">✕</button></td>
      </tr>
    `).join('');

    // 3. Tabla de franjas con vista previa a.m. / p.m.
    const tbFranjas = document.getElementById('tbody-franjas');
    tbFranjas.innerHTML = franjasEdit.map((f, j) => `
      <tr>
        <td><input type="time" class="form-control" value="${f.hora_inicio}" onchange="franjasEdit[${j}].hora_inicio=this.value;renderizarTablasMenu();" /></td>
        <td><input type="time" class="form-control" value="${f.hora_fin}" onchange="franjasEdit[${j}].hora_fin=this.value;renderizarTablasMenu();" /></td>
        <td><span class="badge badge-brown">${SmartCoffee.formatearHora12(f.hora_inicio)} - ${SmartCoffee.formatearHora12(f.hora_fin)}</span></td>
        <td style="width:125px;"><input type="number" min="1" class="form-control" value="${f.cupo_maximo}" oninput="franjasEdit[${j}].cupo_maximo=Number(this.value||0);recalcularCoherencia();" /></td>
        <td><span class="badge badge-green">${f.cupo_disponible ?? f.cupo_maximo} libres</span></td>
        <td><button type="button" class="btn btn-outline btn-sm" onclick="franjasEdit.splice(${j},1);renderizarTablasMenu();">✕</button></td>
      </tr>
    `).join('');

    recalcularCoherencia();
  }

  function agregarFilaPlato() {
    platosEdit.push({
      id_plato: null,
      nombre: '',
      descripcion: '',
      categoria: 'BUFFET',
      cupo_inicial: 30,
      tarifas: { ESTUDIANTE: 9000, DOCENTE: 11000, ADMINISTRATIVO: 10500, VISITANTE: 13500 },
    });
    renderizarTablasMenu();
  }

  function agregarFilaFranja() {
    franjasEdit.push({ hora_inicio: '13:30', hora_fin: '14:00', cupo_maximo: 20, cupo_disponible: 20 });
    renderizarTablasMenu();
  }

  function recalcularCoherencia() {
    const total = Number(document.getElementById('menu-cupo-total').value || 0);
    const sumPlatos = platosEdit.reduce((acc, p) => acc + Number(p.cupo_inicial || 0), 0);
    const sumFranjas = franjasEdit.reduce((acc, f) => acc + Number(f.cupo_maximo || 0), 0);
    const cantComunes = platosEdit.filter((p) => p.categoria === 'BUFFET').length;

    const badgeCom = document.getElementById('badge-conteo-comunes');
    if (badgeCom) {
      badgeCom.className = `badge ${cantComunes >= 1 ? 'badge-green' : 'badge-amber'}`;
      badgeCom.textContent = `${cantComunes} elegido(s) · usual: 3`;
    }

    const ok = total > 0 && sumPlatos === total && sumFranjas === total && platosEdit.length > 0;
    const box = document.getElementById('resumen-coherencia');
    box.style.background = ok ? 'var(--verde-bg)' : 'var(--rojo-bg)';
    box.style.color = ok ? 'var(--verde-txt)' : 'var(--rojo-txt)';
    box.style.borderColor = ok ? 'var(--verde-txt)' : 'var(--rojo-txt)';
    box.textContent = ok
      ? `Coherente ✓ (${cantComunes} comunes | Platos: ${sumPlatos} | Franjas: ${sumFranjas})`
      : `Inconsistente: Platos=${sumPlatos} · Franjas=${sumFranjas} · Total=${total}`;
  }

  async function publicarMenuDiario() {
    document.getElementById('alerta-admin').classList.add('hidden');
    const payload = {
      fecha: document.getElementById('menu-fecha').value,
      cupo_total_diario: Number(document.getElementById('menu-cupo-total').value || 0),
      hora_corte: document.getElementById('menu-hora-corte').value,
      platos: platosEdit,
      franjas: franjasEdit,
    };

    try {
      const resp = await SmartCoffee.api.post('/admin/menu/publicar', payload);
      mostrarAlertaAdmin(resp.mensaje, 'success');
      SmartCoffee.mostrarToast('Menú diario publicado y difundido en tiempo real.', 'success');
      cargarConfiguracionMenu();
    } catch (err) {
      mostrarAlertaAdmin(err.message, 'danger');
    }
  }

  async function guardarParametros(e) {
    e.preventDefault();
    try {
      const resp = await SmartCoffee.api.put('/admin/parametros', {
        hora_corte: document.getElementById('param-hora-corte').value,
        duracion_franja_min: Number(document.getElementById('param-duracion').value),
        minutos_retencion: Number(document.getElementById('param-retencion').value),
        minutos_tolerancia: Number(document.getElementById('param-tolerancia').value),
      });
      mostrarAlertaAdmin(resp.mensaje, 'success');
      SmartCoffee.mostrarToast('Parámetros operativos actualizados.', 'success');
      cargarConfiguracionMenu();
    } catch (err) {
      mostrarAlertaAdmin(err.message, 'danger');
    }
  }

  async function cargarPersonal() {
    try {
      const resp = await SmartCoffee.api.get('/admin/personal');
      document.getElementById('tbody-personal').innerHTML = resp.personal.map((p) => `
        <tr>
          <td>
            <strong>${SmartCoffee.escaparHtml(p.nombre)}</strong><br />
            <span class="text-muted">${SmartCoffee.escaparHtml(p.correo)}</span>
          </td>
          <td><span class="badge badge-brown">${SmartCoffee.escaparHtml(p.rol)}</span></td>
          <td>
            ${SmartCoffee.escaparHtml(p.punto_asignado || 'General')}<br />
            <span class="text-muted">${SmartCoffee.escaparHtml(p.turno || '')}</span>
          </td>
          <td>${p.activo ? '<span class="badge badge-green">Activo</span>' : '<span class="badge badge-red">Inactivo</span>'}</td>
          <td>
            <button class="btn btn-outline btn-sm" onclick="toggleEstadoPersonal(${p.id_persona}, ${!p.activo})">
              ${p.activo ? 'Suspender' : 'Activar'}
            </button>
          </td>
        </tr>
      `).join('');
    } catch (err) {
      mostrarAlertaAdmin(err.message, 'danger');
    }
  }

  async function crearPersonal(e) {
    e.preventDefault();
    try {
      const resp = await SmartCoffee.api.post('/admin/personal', {
        nombre: document.getElementById('per-nombre').value.trim(),
        correo: document.getElementById('per-correo').value.trim(),
        clave: document.getElementById('per-clave').value,
        rol_interno: document.getElementById('per-rol').value,
        turno: document.getElementById('per-turno').value.trim(),
        punto_asignado: document.getElementById('per-punto').value.trim(),
      });
      mostrarAlertaAdmin(`${resp.mensaje} (${resp.credenciales_asignadas.correo} — ${resp.credenciales_asignadas.rol})`, 'success');
      e.target.reset();
      cargarPersonal();
    } catch (err) {
      mostrarAlertaAdmin(err.message, 'danger');
    }
  }

  async function toggleEstadoPersonal(idPersona, nuevoActivo) {
    try {
      const resp = await SmartCoffee.api.put(`/admin/personal/${idPersona}`, { activo: nuevoActivo });
      SmartCoffee.mostrarToast(resp.mensaje, 'success');
      cargarPersonal();
    } catch (err) {
      mostrarAlertaAdmin(err.message, 'danger');
    }
  }

  async function cargarAuditoria() {
    try {
      const resp = await SmartCoffee.api.get('/admin/auditoria?limite=60');
      document.getElementById('tbody-auditoria').innerHTML = resp.eventos.map((ev) => `
        <tr>
          <td>#${ev.id_evento}</td>
          <td style="white-space:nowrap;">${SmartCoffee.escaparHtml(ev.fecha_hora)}</td>
          <td><span class="badge badge-amber">${SmartCoffee.escaparHtml(ev.tipo_evento)}</span></td>
          <td>${SmartCoffee.escaparHtml(ev.usuario || 'Sistema')}</td>
          <td><code style="font-size:12px;">${SmartCoffee.escaparHtml(typeof ev.detalle === 'string' ? ev.detalle : JSON.stringify(ev.detalle))}</code></td>
        </tr>
      `).join('');
    } catch (err) {
      mostrarAlertaAdmin(err.message, 'danger');
    }
  }
</script>
@endpush

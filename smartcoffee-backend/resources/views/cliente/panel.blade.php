@extends('layouts.app')

@section('titulo', 'SmartCoffee UDC — Menú Diario y Reservas')
@section('header_titulo', 'SmartCoffee UDC')
@section('header_subtitulo', 'Menú Diario · Reserva Anticipada · Comprobante QR')

@section('contenido')
<div class="container" style="max-width:1040px;">
  <!-- Hero personalizado con mascota SmartCoffee -->
  <div class="hero-banner">
    <div style="display:flex;align-items:center;gap:18px;flex:1;min-width:250px;">
      <div class="hero-banner-mascot">
        <img src="/img/mascota_patitas.png" alt="Mascota SmartCoffee" />
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
          <span id="badge-tarifa-cliente" class="badge badge-honey">Tarifa: --</span>
          <span id="badge-corte-hero" class="badge" style="background:rgba(253,246,231,0.14);color:var(--crema);border-color:rgba(253,246,231,0.35);">Corte: 11:00 a.m.</span>
        </div>
        <h1 id="saludo-cliente" style="font-size:25px;color:var(--crema);line-height:1.15;">¡Hola! Elige tu almuerzo de hoy</h1>
        <p id="subtitulo-menu-cli" style="color:#e4d3b8;font-size:13.5px;margin-top:4px;">Consultando disponibilidad en tiempo real...</p>
      </div>
    </div>
    <div style="text-align:right;">
      <div style="font-size:11.5px;text-transform:uppercase;letter-spacing:0.6px;color:#d6c09d;font-weight:700;">Cupos disponibles hoy</div>
      <div id="hero-cupos-num" class="font-display" style="font-size:36px;font-weight:700;color:var(--miel);line-height:1;">--</div>
    </div>
  </div>

  <div id="alerta-cliente" class="alert hidden"></div>

  <!-- Navegación Cliente -->
  <div class="tabs" style="max-width:520px;margin:0 auto 22px;">
    <button id="tab-menu-cli" class="tab-btn active" onclick="mostrarVistaCliente('menu')">Menú del Día</button>
    <button id="tab-reserva-cli" class="tab-btn" onclick="mostrarVistaCliente('reserva')">Mi Reserva / Ticket QR</button>
  </div>

  <!-- VISTA 1: Menú Diario y Selección de Franja (CUS-02 + CUS-03) -->
  <div id="vista-cli-menu">
    <div id="aviso-estado-menu" class="alert hidden"></div>

    <div id="contenido-menu-activo" class="hidden">
      <!-- Almuerzos Comunes del Día (Buffet) -->
      <div class="card mb-2">
        <div class="card-header">
          <div>
            <h2 class="card-title">Almuerzos Comunes del Día (Buffet)</h2>
            <p class="text-muted">Opciones seleccionadas por la cafetería para la jornada de hoy. Listos para entrega ágil.</p>
          </div>
          <span id="badge-buffet-count" class="badge badge-green">Buffet del Día</span>
        </div>
        <div id="grid-buffet" class="dish-grid" style="margin-bottom:0;"></div>
      </div>

      <!-- Almuerzos Especiales (Patacones al Momento) -->
      <div class="card-cream mb-2">
        <div class="card-header">
          <div style="display:flex;align-items:center;gap:12px;">
            <img src="/img/mascota_crema.png" alt="Especiales" style="width:48px;height:48px;object-fit:contain;" />
            <div>
              <h2 class="card-title">Almuerzos Especiales — Patacones al Momento</h2>
              <p class="text-muted">Preparados frescos al instante en cocina cuando confirmas tu reserva (CUS-10).</p>
            </div>
          </div>
          <span class="badge badge-honey">Preparados al Momento</span>
        </div>
        <div id="grid-especiales" class="dish-grid" style="margin-bottom:0;"></div>
      </div>

      <!-- Franjas Horarias de Recogida (11:30 a.m. - 1:30 p.m.) -->
      <div class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">Elige tu Franja Horaria de Recogida</h2>
            <p class="text-muted">Cupos actualizados automáticamente en tiempo real (WSS) sin recargar la página.</p>
          </div>
          <span class="badge badge-brown">Horario de Almuerzo</span>
        </div>

        <div id="lista-franjas" class="slot-grid mb-2"></div>

        <button id="btn-continuar-reserva" class="btn btn-dark btn-block" style="padding:15px;font-size:16px;" disabled onclick="crearReservaAnticipada()">
          Seleccione un plato y una franja horaria
        </button>
      </div>
    </div>
  </div>

  <!-- VISTA 2: Resumen + Temporizador 10m + Pasarela + Ticket QR (CUS-03, CUS-04, CUS-05) -->
  <div id="vista-cli-reserva" class="hidden">
    <div id="contenedor-mi-reserva">Cargando estado de su reserva...</div>
  </div>
</div>
@endsection

@push('scripts')
<script src="/js/qrcode.min.js"></script>
<script>
  const usuarioCliente = SmartCoffee.exigirRol(['CLIENTE']);
  let datosMenu = null;
  let idPlatoSel = null;
  let idFranjaSel = null;
  let reservaActual = null;
  let temporizadorInterval = null;

  if (usuarioCliente) {
    document.getElementById('ws-status-badge').classList.remove('hidden');
    const primerNombre = String(usuarioCliente.nombre || '').split(' ')[0];
    document.getElementById('saludo-cliente').textContent = `¡Hola, ${primerNombre}! Elige tu almuerzo de hoy`;
    cargarTodoCliente();

    SmartCoffee.conectarWS(['cupos', `cliente:${usuarioCliente.id_persona}`], (evento, datos) => {
      if (evento === 'cupos_actualizados') {
        aplicarActualizacionCupoEnVivo(datos);
      } else if (evento === 'menu_publicado') {
        SmartCoffee.mostrarToast('La administración publicó o actualizó el menú del día.', 'info');
        cargarMenuHoy();
      } else if (evento === 'resultado_pago') {
        if (datos.estado_pago === 'APROBADO') {
          SmartCoffee.mostrarToast('¡Pago aprobado! Tu ticket electrónico y código QR están listos.', 'success', 6000);
          cargarReservaActual().then(() => mostrarVistaCliente('reserva'));
        } else {
          SmartCoffee.mostrarToast(datos.motivo || 'Pago rechazado. El cupo fue liberado.', 'error', 6000);
          cargarTodoCliente();
        }
      }
    });
  }

  function mostrarAlertaCli(msg, tipo = 'danger') {
    const el = document.getElementById('alerta-cliente');
    el.className = `alert alert-${tipo}`;
    el.textContent = msg;
    el.classList.remove('hidden');
  }

  function mostrarVistaCliente(vista) {
    document.getElementById('tab-menu-cli').classList.toggle('active', vista === 'menu');
    document.getElementById('tab-reserva-cli').classList.toggle('active', vista === 'reserva');
    document.getElementById('vista-cli-menu').classList.toggle('hidden', vista !== 'menu');
    document.getElementById('vista-cli-reserva').classList.toggle('hidden', vista !== 'reserva');
    if (vista === 'reserva') cargarReservaActual();
  }

  async function cargarTodoCliente() {
    await Promise.all([cargarMenuHoy(), cargarReservaActual()]);
  }

  async function cargarMenuHoy() {
    try {
      datosMenu = await SmartCoffee.api.get('/menu/hoy');
      document.getElementById('badge-tarifa-cliente').textContent = `Tarifa: ${datosMenu.tipo_cliente}`;
      const aviso = document.getElementById('aviso-estado-menu');
      const contenido = document.getElementById('contenido-menu-activo');

      if (!datosMenu.disponible) {
        aviso.className = 'alert alert-warning';
        aviso.textContent = datosMenu.mensaje;
        aviso.classList.remove('hidden');
        contenido.classList.add('hidden');
        document.getElementById('hero-cupos-num').textContent = '0';
        document.getElementById('subtitulo-menu-cli').textContent = `Jornada: ${datosMenu.fecha}`;
        return;
      }

      const corteTxt = datosMenu.hora_corte_etiqueta || SmartCoffee.formatearHora12(datosMenu.hora_corte);
      document.getElementById('badge-corte-hero').textContent = `Hora de corte: ${corteTxt}`;
      document.getElementById('hero-cupos-num').textContent = datosMenu.cupo_restante_total;
      document.getElementById('subtitulo-menu-cli').textContent =
        `Jornada ${datosMenu.fecha} · Servicio de entrega de 11:30 a.m. a 1:30 p.m.`;

      if (datosMenu.aviso_corte) {
        aviso.className = 'alert alert-warning';
        aviso.textContent = datosMenu.aviso_corte;
        aviso.classList.remove('hidden');
      } else if (datosMenu.ya_tiene_reserva_hoy) {
        aviso.className = 'alert alert-info';
        aviso.innerHTML = 'Ya tienes una reserva activa para hoy (máximo 1 reserva diaria — RF-04). Revisa tu ticket en <strong>Mi Reserva / Ticket QR</strong>.';
        aviso.classList.remove('hidden');
      } else {
        aviso.classList.add('hidden');
      }

      contenido.classList.remove('hidden');
      renderizarMenu();
    } catch (err) {
      mostrarAlertaCli(err.message, 'danger');
    }
  }

  function renderizarMenu() {
    if (!datosMenu || !datosMenu.disponible) return;
    const bloqueado = !datosMenu.habilitado_reserva || datosMenu.ya_tiene_reserva_hoy;

    const buffet = datosMenu.platos.filter((p) => p.categoria === 'BUFFET');
    const especiales = datosMenu.platos.filter((p) => p.categoria === 'PEDIDO_ESPECIAL');

    const renderPlato = (p) => {
      const disabled = bloqueado || p.agotado;
      const sel = idPlatoSel === p.id_plato && !disabled;
      const pct = p.cupo_inicial > 0 ? Math.round((p.cupo_disponible / p.cupo_inicial) * 100) : 0;
      const barCls = p.agotado ? 'zero' : (pct <= 25 ? 'low' : '');
      return `
        <div class="dish-card ${p.es_especial ? 'special' : ''} ${sel ? 'selected' : ''} ${disabled ? 'disabled' : ''}"
             onclick="${disabled ? '' : `seleccionarPlato(${p.id_plato})`}">
          <div>
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
              <strong class="font-display" style="color:var(--tinta);font-size:18px;line-height:1.2;">${SmartCoffee.escaparHtml(p.nombre)}</strong>
              <span class="price-tag">${SmartCoffee.formatoCOP(p.tarifa)}</span>
            </div>
            <p class="text-muted" style="margin-top:8px;font-size:12.8px;">${SmartCoffee.escaparHtml(p.descripcion || '')}</p>
          </div>
          <div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
              ${p.agotado
                ? '<span class="badge badge-red">Agotado (0 cupos)</span>'
                : `<span class="badge ${p.es_especial ? 'badge-amber' : 'badge-green'}">${p.es_especial ? 'Al momento' : 'Disponible'} · ${p.cupo_disponible} raciones</span>`}
              ${sel ? '<span class="badge badge-brown">Elegido ✓</span>' : ''}
            </div>
            <div class="quota-bar"><div class="quota-bar-fill ${barCls}" style="width:${pct}%"></div></div>
          </div>
        </div>
      `;
    };

    document.getElementById('badge-buffet-count').textContent = `Buffet · ${buffet.length} ${buffet.length === 1 ? 'opción' : 'opciones'}`;
    document.getElementById('grid-buffet').innerHTML = buffet.map(renderPlato).join('') || '<p class="text-muted">Sin almuerzos comunes publicados.</p>';
    document.getElementById('grid-especiales').innerHTML = especiales.map(renderPlato).join('') || '<p class="text-muted">Sin patacones especiales publicados.</p>';

    document.getElementById('lista-franjas').innerHTML = datosMenu.franjas.map((f) => {
      const disabled = bloqueado || f.agotada;
      const sel = idFranjaSel === f.id_franja && !disabled;
      return `
        <div class="slot-pill ${sel ? 'selected' : ''} ${disabled ? 'disabled' : ''}"
             onclick="${disabled ? '' : `seleccionarFranja(${f.id_franja})`}">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <span class="font-display" style="font-size:16px;">${SmartCoffee.escaparHtml(f.etiqueta)}</span>
            ${f.vigente ? '<span class="badge badge-green" style="font-size:10.5px;">En curso</span>' : ''}
          </div>
          <span class="slot-sub">${f.agotada ? 'Franja agotada (0 cupos)' : `${f.cupo_disponible} cupos disponibles`}</span>
        </div>
      `;
    }).join('');

    actualizarBotonReservar();
  }

  function seleccionarPlato(id) { idPlatoSel = id; renderizarMenu(); }
  function seleccionarFranja(id) { idFranjaSel = id; renderizarMenu(); }

  function actualizarBotonReservar() {
    const btn = document.getElementById('btn-continuar-reserva');
    if (!datosMenu || !datosMenu.habilitado_reserva) {
      btn.disabled = true;
      btn.textContent = 'Reservas cerradas por hora de corte';
      return;
    }
    if (datosMenu.ya_tiene_reserva_hoy) {
      btn.disabled = true;
      btn.textContent = 'Ya tienes una reserva activa hoy (ver pestaña Mi Reserva / Ticket QR)';
      return;
    }
    if (!idPlatoSel || !idFranjaSel) {
      btn.disabled = true;
      btn.textContent = 'Elige un plato y una franja horaria para continuar';
      return;
    }
    const plato = datosMenu.platos.find((p) => p.id_plato === idPlatoSel);
    const franja = datosMenu.franjas.find((f) => f.id_franja === idFranjaSel);
    btn.disabled = false;
    btn.textContent = `Reservar ${plato?.nombre || ''} (${franja?.etiqueta || ''}) — ${SmartCoffee.formatoCOP(plato?.tarifa || 0)}`;
  }

  function aplicarActualizacionCupoEnVivo(datos) {
    if (!datosMenu || !datosMenu.disponible || datosMenu.id_menu !== datos.id_menu) return;
    const p = datosMenu.platos.find((x) => x.id_plato === datos.id_plato);
    if (p) {
      p.cupo_disponible = datos.cupo_plato_disponible;
      p.agotado = p.cupo_disponible <= 0;
      if (p.agotado && idPlatoSel === p.id_plato) idPlatoSel = null;
    }
    const f = datosMenu.franjas.find((x) => x.id_franja === datos.id_franja);
    if (f) {
      f.cupo_disponible = datos.cupo_franja_disponible;
      f.agotada = f.cupo_disponible <= 0;
      if (f.agotada && idFranjaSel === f.id_franja) idFranjaSel = null;
    }
    datosMenu.cupo_restante_total = datosMenu.franjas.reduce((acc, fr) => acc + fr.cupo_disponible, 0);
    document.getElementById('hero-cupos-num').textContent = datosMenu.cupo_restante_total;
    renderizarMenu();
  }

  async function crearReservaAnticipada() {
    document.getElementById('alerta-cliente').classList.add('hidden');
    const btn = document.getElementById('btn-continuar-reserva');
    btn.disabled = true;
    try {
      const resp = await SmartCoffee.api.post('/reservas', {
        id_plato: idPlatoSel,
        id_franja: idFranjaSel,
      });
      SmartCoffee.mostrarToast(resp.mensaje, 'success');
      idPlatoSel = null;
      idFranjaSel = null;
      await cargarTodoCliente();
      mostrarVistaCliente('reserva');
    } catch (err) {
      mostrarAlertaCli(err.message, 'danger');
      await cargarMenuHoy();
    }
  }

  async function cargarReservaActual() {
    if (temporizadorInterval) { clearInterval(temporizadorInterval); temporizadorInterval = null; }
    const cont = document.getElementById('contenedor-mi-reserva');
    try {
      const resp = await SmartCoffee.api.get('/reservas/mia');
      reservaActual = resp.reserva_actual;

      if (!reservaActual) {
        cont.innerHTML = `
          <div class="card" style="max-width:520px;margin:0 auto;text-align:center;padding:36px 24px;">
            <img src="/img/mascota_clavadista.png" alt="Sin reserva" style="width:120px;height:120px;object-fit:contain;margin:0 auto 12px;" />
            <h2 class="card-title mb-1">Todavía no has reservado hoy</h2>
            <p class="text-muted mb-2">Explora los 3 almuerzos comunes del día o nuestros patacones especiales y asegura tu cupo sin hacer filas.</p>
            <button class="btn btn-primary" onclick="mostrarVistaCliente('menu')">Ver Menú del Día</button>
          </div>
        `;
        return;
      }

      if (reservaActual.estado === 'PENDIENTE_PAGO') {
        renderizarResumenYPago(reservaActual);
      } else if (reservaActual.estado === 'CONFIRMADA' || reservaActual.estado === 'ENTREGADA') {
        renderizarComprobanteQR(reservaActual);
      } else {
        cont.innerHTML = `
          <div class="card" style="max-width:520px;margin:0 auto;text-align:center;">
            <img src="/img/mascota_cola_taza.png" alt="Reserva cancelada" style="width:100px;height:100px;object-fit:contain;margin:0 auto 10px;" />
            <div class="alert alert-warning">
              Tu última reserva (<strong>${SmartCoffee.escaparHtml(reservaActual.plato.nombre)}</strong>) está en estado <strong>${SmartCoffee.escaparHtml(reservaActual.estado)}</strong>. El cupo fue liberado.
            </div>
            <button class="btn btn-primary" onclick="mostrarVistaCliente('menu')">Volver al Menú del Día</button>
          </div>
        `;
      }
    } catch (err) {
      cont.innerHTML = `<div class="alert alert-danger">${SmartCoffee.escaparHtml(err.message)}</div>`;
    }
  }

  function renderizarResumenYPago(r) {
    const cont = document.getElementById('contenedor-mi-reserva');
    const medios = r.medios_pago_locales || ['PSE', 'Nequi / Daviplata'];

    cont.innerHTML = `
      <div class="card" style="max-width:520px;margin:0 auto;">
        <div style="background:var(--miel);color:var(--tinta);border:2px solid var(--tinta);padding:12px 16px;border-radius:14px;text-align:center;font-weight:800;font-size:16px;margin-bottom:18px;">
          ⏱ Retención de cupo activa: <span id="timer-retencion">--:--</span> min
        </div>

        <h2 class="card-title mb-1">Resumen de tu Reserva (CUS-03)</h2>
        <div style="background:var(--crema-card);border:2px dashed var(--borde-suave);border-radius:14px;padding:16px;margin-bottom:18px;font-size:14px;">
          <div><strong>Pedido:</strong> <code>${SmartCoffee.escaparHtml(r.codigo_unico)}</code></div>
          <div><strong>Plato:</strong> ${SmartCoffee.escaparHtml(r.plato.nombre)} (${r.plato.es_especial ? 'Especial al Momento' : 'Almuerzo Común'})</div>
          <div><strong>Franja Horaria:</strong> ${SmartCoffee.escaparHtml(r.franja.etiqueta)}</div>
          <div class="font-display" style="font-size:22px;margin-top:8px;color:var(--tinta);">
            Total a pagar: ${SmartCoffee.formatoCOP(r.valor_total)}
          </div>
        </div>

        <h3 style="font-size:16px;margin-bottom:10px;">Elige tu Medio de Pago Local (CUS-04)</h3>
        <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:18px;">
          ${medios.map((m, idx) => `
            <label style="border:2px solid var(--tinta);border-radius:12px;padding:13px 15px;display:flex;align-items:center;gap:12px;cursor:pointer;background:#fff;box-shadow:0 3px 0 var(--tinta);">
              <input type="radio" name="medio_pago" value="${SmartCoffee.escaparHtml(m)}" ${idx === 0 ? 'checked' : ''} style="width:18px;height:18px;accent-color:var(--tinta);" />
              <strong>${SmartCoffee.escaparHtml(m)}</strong>
            </label>
          `).join('')}
        </div>

        <button id="btn-pagar-linea" class="btn btn-primary btn-block" style="padding:14px;font-size:16px;" onclick="iniciarPagoDigital(${r.id_reserva})">
          Pagar en Línea Ahora →
        </button>
      </div>
    `;

    let restantes = Number(r.segundos_restantes || 0);
    const pintarTimer = () => {
      const min = String(Math.floor(restantes / 60)).padStart(2, '0');
      const seg = String(restantes % 60).padStart(2, '0');
      const el = document.getElementById('timer-retencion');
      if (el) el.textContent = `${min}:${seg}`;
      if (restantes <= 0) {
        clearInterval(temporizadorInterval);
        SmartCoffee.mostrarToast('Tiempo de retención vencido. Liberando cupo...', 'warning');
        setTimeout(() => cargarTodoCliente(), 1200);
      }
      restantes = Math.max(0, restantes - 1);
    };
    pintarTimer();
    temporizadorInterval = setInterval(pintarTimer, 1000);
  }

  async function iniciarPagoDigital(idReserva) {
    const medioEl = document.querySelector('input[name="medio_pago"]:checked');
    const medio = medioEl ? medioEl.value : 'PSE';
    const btn = document.getElementById('btn-pagar-linea');
    if (btn) btn.disabled = true;

    try {
      const resp = await SmartCoffee.api.post('/pagos/iniciar', {
        id_reserva: idReserva,
        metodo_pago_local: medio,
      });
      window.location.href = `/pasarela/${encodeURIComponent(resp.referencia_unica)}`;
    } catch (err) {
      if (btn) btn.disabled = false;
      mostrarAlertaCli(err.message, 'danger');
    }
  }

  function renderizarComprobanteQR(r) {
    const c = r.comprobante;
    const cont = document.getElementById('contenedor-mi-reserva');
    const entregada = r.estado === 'ENTREGADA';

    cont.innerHTML = `
      <div class="ticket-card">
        <div class="ticket-top">
          <div>
            <div style="font-size:11.5px;text-transform:uppercase;letter-spacing:0.8px;color:var(--miel);font-weight:800;">SmartCoffee UDC · Ticket Digital</div>
            <div class="font-display" style="font-size:21px;">${entregada ? 'Almuerzo Entregado' : 'Reserva Confirmada ✓'}</div>
          </div>
          <img src="/img/mascota_helado.png" alt="Confirmado" style="width:56px;height:56px;background:var(--crema);border-radius:14px;padding:4px;border:2px solid var(--miel);object-fit:contain;" />
        </div>

        <div class="ticket-body">
          <div id="qr-canvas-box" style="display:flex;justify-content:center;padding:16px;background:#fff;border:2.5px solid var(--tinta);border-radius:18px;margin:0 auto 14px;width:fit-content;opacity:${entregada ? '0.35' : '1'};"></div>

          <div class="font-display" style="font-size:24px;font-weight:700;color:var(--tinta);letter-spacing:1.5px;">
            ${SmartCoffee.escaparHtml(c ? c.codigo_manual : r.codigo_manual || '--')}
          </div>
          <p class="text-muted">Código manual de respaldo · Franja <strong>${SmartCoffee.escaparHtml(r.franja.etiqueta)}</strong></p>

          <div class="ticket-divider"></div>

          <div style="text-align:left;font-size:13.5px;display:flex;flex-direction:column;gap:5px;">
            <div><strong>Comprobante:</strong> #${c ? c.id_comprobante : '--'} · <strong>Pedido:</strong> <code>${SmartCoffee.escaparHtml(r.codigo_unico)}</code></div>
            <div><strong>Titular:</strong> ${SmartCoffee.escaparHtml(c ? c.cliente.nombre : usuarioCliente.nombre)} (${SmartCoffee.escaparHtml(c ? c.cliente.tipo_cliente : usuarioCliente.tipo_cliente)})</div>
            <div><strong>Plato:</strong> ${SmartCoffee.escaparHtml(r.plato.nombre)} (${r.plato.es_especial ? 'Especial al Momento' : 'Almuerzo Común'})</div>
            ${r.plato.es_especial ? `<div><strong>Estado en Cocina:</strong> <span class="badge badge-amber">${SmartCoffee.escaparHtml(r.estado_preparacion || 'PENDIENTE')}</span></div>` : ''}
            <div><strong>Pagado:</strong> ${SmartCoffee.formatoCOP(r.valor_total)} vía <strong>${SmartCoffee.escaparHtml(r.pago ? r.pago.metodo_pago_local : '--')}</strong></div>
            <div><strong>Emitido:</strong> ${SmartCoffee.escaparHtml(r.fecha_hora_creacion)}</div>
            ${entregada ? `<div><strong>Entregado:</strong> ${SmartCoffee.escaparHtml(r.fecha_hora_entrega)}</div>` : ''}
          </div>
        </div>
      </div>
    `;

    if (c && c.codigo_qr_unico && typeof QRCode !== 'undefined') {
      const box = document.getElementById('qr-canvas-box');
      new QRCode(box, {
        text: c.codigo_qr_unico,
        width: 220,
        height: 220,
        colorDark: '#191512',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M,
      });
    }
  }
</script>
@endpush

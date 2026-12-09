@extends('layouts.app')

@section('titulo', 'SmartCoffee UDC — Modo Despachador')
@section('header_titulo', 'SmartCoffee UDC — Despacho')
@section('header_subtitulo', 'CUS-07, CUS-08 y CUS-10 · Validación QR (≤ 2 s) y Alistamiento por Franja')

@section('contenido')
<div class="container" style="max-width:1020px;">
  <div class="tabs" style="max-width:480px;margin:0 auto 22px;">
    <button id="tab-escaner" class="tab-btn active" onclick="cambiarModoDespacho('escaner')">Escáner QR</button>
    <button id="tab-alistamiento" class="tab-btn" onclick="cambiarModoDespacho('alistamiento')">Alistamiento por Franja</button>
  </div>

  <!-- PESTAÑA 1: Escáner QR + Validación + Confirmación de Entrega -->
  <div id="vista-escaner">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:22px;align-items:start;">
      <div class="card">
        <div class="card-header">
          <h2 class="card-title">Lector QR / Código Manual (IH-01)</h2>
          <button id="btn-camara" class="btn btn-outline btn-sm" onclick="alternarCamara()">Activar Cámara</button>
        </div>

        <div id="zona-camara" style="background:var(--tinta);border:2px solid var(--tinta);border-radius:16px;overflow:hidden;position:relative;min-height:225px;display:flex;align-items:center;justify-content:center;color:var(--crema);margin-bottom:16px;">
          <video id="video-qr" class="hidden" playsinline autoplay muted style="width:100%;max-height:280px;object-fit:cover;"></video>
          <div id="placeholder-camara" style="text-align:center;padding:24px;">
            <img src="/img/mascota_ojos_cafe.png" alt="Escáner QR" style="width:94px;height:94px;object-fit:contain;background:var(--crema);border-radius:18px;padding:8px;border:2.5px solid var(--miel);margin:0 auto 12px;" />
            <div style="font-size:13px;color:#e8d6be;">Activa la cámara para lectura óptica o digita el <strong>código manual de respaldo</strong> abajo (CUS-07 Flujo 2a).</div>
          </div>
        </div>

        <form onsubmit="validarCodigoManual(event)" style="display:flex;gap:8px;">
          <input id="input-codigo-manual" type="text" class="form-control" placeholder="Ej. SC-4829 o cadena QR" required style="text-transform:uppercase;font-weight:800;" />
          <button type="submit" class="btn btn-primary" style="white-space:nowrap;">Validar</button>
        </form>
        <p class="text-muted mt-1" style="font-size:12px;">Consulta indexada local con objetivo de rendimiento ≤ 2 segundos (RNF-02).</p>
      </div>

      <div class="card">
        <div class="card-header">
          <h2 class="card-title">Resultado de Validación</h2>
          <span id="badge-latencia" class="badge badge-gray hidden">0 ms</span>
        </div>

        <div id="resultado-vacio" style="text-align:center;padding:34px 16px;" class="text-muted">
          <img src="/img/mascota_taza_asomada.png" alt="Listo para validar" style="width:84px;height:84px;object-fit:contain;margin:0 auto 10px;opacity:0.85;" />
          <p>Escanee el comprobante QR del cliente o digite el código manual para validar pago, franja horaria vigente y entrega única.</p>
        </div>

        <div id="resultado-validacion" class="hidden"></div>
      </div>
    </div>
  </div>

  <!-- PESTAÑA 2: Alistamiento Consolidado en Tiempo Real -->
  <div id="vista-alistamiento" class="hidden">
    <div class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Alistamiento Consolidado (Comunes + Patacones Especiales)</h2>
          <p class="text-muted">Actualización instantánea por WebSocket (IC-02) con cada reserva confirmada, plato listo en cocina y entrega registrada.</p>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
          <span id="badge-total-despacho" class="badge badge-brown">0 pendientes</span>
          <button class="btn btn-outline btn-sm" onclick="cargarAlistamiento()">Refrescar</button>
        </div>
      </div>

      <div id="contenedor-alistamiento">Cargando consolidado...</div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  const usuarioDespacho = SmartCoffee.exigirRol(['DESPACHADOR', 'ADMINISTRADOR_GENERAL']);
  let streamCamara = null;
  let intervaloEscaneo = null;

  if (usuarioDespacho) {
    document.getElementById('ws-status-badge').classList.remove('hidden');
    cargarAlistamiento();

    SmartCoffee.conectarWS(['despacho_franja'], (evento, datos) => {
      if (evento === 'nueva_reserva_confirmada') {
        SmartCoffee.mostrarToast(`Nueva reserva confirmada: ${datos.plato_nombre} (${datos.franja_etiqueta})`, 'info');
        cargarAlistamiento();
      } else if (evento === 'estado_preparacion_actualizado') {
        if (datos.estado_preparacion === 'LISTO') {
          SmartCoffee.mostrarToast(`Cocina marcó LISTO: #${datos.codigo_manual} — ${datos.plato_nombre}`, 'success', 5000);
        }
        cargarAlistamiento();
      } else if (evento === 'orden_entregada' || evento === 'menu_publicado') {
        cargarAlistamiento();
      }
    });
  }

  function cambiarModoDespacho(modo) {
    document.getElementById('tab-escaner').classList.toggle('active', modo === 'escaner');
    document.getElementById('tab-alistamiento').classList.toggle('active', modo === 'alistamiento');
    document.getElementById('vista-escaner').classList.toggle('hidden', modo !== 'escaner');
    document.getElementById('vista-alistamiento').classList.toggle('hidden', modo !== 'alistamiento');
    if (modo === 'alistamiento') cargarAlistamiento();
  }

  async function alternarCamara() {
    const btn = document.getElementById('btn-camara');
    const video = document.getElementById('video-qr');
    const placeholder = document.getElementById('placeholder-camara');
    if (streamCamara) { detenerCamara(); return; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      SmartCoffee.mostrarToast('Este navegador no habilita cámara; utilice el código manual de respaldo.', 'warning');
      return;
    }
    try {
      streamCamara = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      video.srcObject = streamCamara;
      video.classList.remove('hidden');
      placeholder.classList.add('hidden');
      btn.textContent = 'Detener Cámara';
      if ('BarcodeDetector' in window) {
        const detector = new BarcodeDetector({ formats: ['qr_code'] });
        intervaloEscaneo = setInterval(async () => {
          try {
            const codigos = await detector.detect(video);
            if (codigos.length > 0 && codigos[0].rawValue) {
              const valor = codigos[0].rawValue;
              document.getElementById('input-codigo-manual').value = valor;
              detenerCamara();
              await ejecutarValidacion(valor);
            }
          } catch {}
        }, 400);
      }
    } catch {
      SmartCoffee.mostrarToast('No se pudo activar la cámara. Use el código manual de respaldo.', 'warning');
    }
  }

  function detenerCamara() {
    if (intervaloEscaneo) clearInterval(intervaloEscaneo);
    intervaloEscaneo = null;
    if (streamCamara) { streamCamara.getTracks().forEach((t) => t.stop()); streamCamara = null; }
    document.getElementById('video-qr').classList.add('hidden');
    document.getElementById('placeholder-camara').classList.remove('hidden');
    document.getElementById('btn-camara').textContent = 'Activar Cámara';
  }

  async function validarCodigoManual(e) {
    e.preventDefault();
    const codigo = document.getElementById('input-codigo-manual').value.trim();
    if (codigo) await ejecutarValidacion(codigo);
  }

  async function ejecutarValidacion(codigo) {
    const t0 = performance.now();
    try {
      const resp = await SmartCoffee.api.post('/despacho/validar-qr', { codigo });
      const totalMs = Math.round(performance.now() - t0);
      const badgeLat = document.getElementById('badge-latencia');
      badgeLat.textContent = `${resp.tiempo_ms ?? totalMs} ms (≤ 2000 ms)`;
      badgeLat.className = 'badge badge-green';
      badgeLat.classList.remove('hidden');

      document.getElementById('resultado-vacio').classList.add('hidden');
      const cont = document.getElementById('resultado-validacion');
      cont.classList.remove('hidden');

      if (resp.valido) {
        const r = resp.reserva;
        const badgeMod = r.plato.es_especial
          ? `<span class="badge badge-amber">Especial (${SmartCoffee.escaparHtml(r.estado_preparacion || 'PENDIENTE')})</span>`
          : `<span class="badge badge-green">Almuerzo Común</span>`;

        cont.innerHTML = `
          <div class="alert alert-success">✓ ${SmartCoffee.escaparHtml(resp.motivo)}</div>
          ${resp.advertencia_cocina ? `<div class="alert alert-warning">${SmartCoffee.escaparHtml(resp.advertencia_cocina)}</div>` : ''}
          <div style="background:var(--crema-card);border:2px solid var(--tinta);border-radius:14px;padding:15px;margin-bottom:14px;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
              <strong class="font-display" style="font-size:18px;">${SmartCoffee.escaparHtml(r.plato.nombre)}</strong>
              ${badgeMod}
            </div>
            <div><strong>Cliente:</strong> ${SmartCoffee.escaparHtml(r.cliente.nombre)} (${SmartCoffee.escaparHtml(r.cliente.tipo_cliente)})</div>
            <div><strong>Franja:</strong> ${SmartCoffee.escaparHtml(r.franja_horaria.etiqueta)}</div>
            <div><strong>Código Manual:</strong> <code>${SmartCoffee.escaparHtml(r.codigo_manual)}</code> · <strong>Valor:</strong> ${SmartCoffee.formatoCOP(r.valor_total)}</div>
          </div>

          <div class="form-group">
            <label class="form-label" for="obs-cambio">Cambio de opción acordado (opcional — CUS-08 Flujo 2b)</label>
            <input id="obs-cambio" type="text" class="form-control" placeholder="Dejar vacío si se entrega el plato reservado" />
          </div>

          <button id="btn-confirmar-entrega" class="btn btn-dark btn-block" onclick="confirmarEntrega(${r.id_reserva})">
            Confirmar Entrega Física (CUS-08)
          </button>
        `;
      } else {
        const r = resp.reserva;
        cont.innerHTML = `
          <div class="alert alert-danger">
            <strong>✕ VALIDACIÓN RECHAZADA</strong><br />
            <span>${SmartCoffee.escaparHtml(resp.motivo)}</span>
          </div>
          ${r ? `
            <div style="background:var(--crema-card);border:2px dashed var(--borde-suave);border-radius:14px;padding:14px;font-size:13.5px;">
              <div><strong>Cliente:</strong> ${SmartCoffee.escaparHtml(r.cliente.nombre)}</div>
              <div><strong>Plato:</strong> ${SmartCoffee.escaparHtml(r.plato.nombre)}</div>
              <div><strong>Franja asignada:</strong> ${SmartCoffee.escaparHtml(r.franja_horaria.etiqueta)}</div>
              <div><strong>Estado actual:</strong> <span class="badge badge-red">${SmartCoffee.escaparHtml(r.estado)}</span></div>
              ${r.fecha_hora_entrega ? `<div><strong>Entregada el:</strong> ${SmartCoffee.escaparHtml(r.fecha_hora_entrega)}</div>` : ''}
            </div>
          ` : ''}
        `;
      }
    } catch (err) {
      SmartCoffee.mostrarToast(err.message, 'error');
    }
  }

  async function confirmarEntrega(idReserva) {
    const btn = document.getElementById('btn-confirmar-entrega');
    if (btn) btn.disabled = true;
    const obs = (document.getElementById('obs-cambio')?.value || '').trim();
    try {
      const resp = await SmartCoffee.api.post(`/despacho/entregar/${idReserva}`, { observacion_cambio: obs || null });
      SmartCoffee.mostrarToast('Entrega registrada y QR invalidado.', 'success');
      document.getElementById('input-codigo-manual').value = '';
      document.getElementById('resultado-validacion').innerHTML = `
        <div class="alert alert-success">
          <strong>✓ Entrega Registrada Exitosamente (CUS-08)</strong><br />
          ${SmartCoffee.escaparHtml(resp.mensaje)}<br />
          <small>Hora: ${SmartCoffee.escaparHtml(resp.reserva.fecha_hora_entrega)} · Atendió: ${SmartCoffee.escaparHtml(resp.reserva.despachador || '')}</small>
        </div>
      `;
      cargarAlistamiento();
    } catch (err) {
      if (btn) btn.disabled = false;
      SmartCoffee.mostrarToast(err.message, 'error');
    }
  }

  async function cargarAlistamiento() {
    const cont = document.getElementById('contenedor-alistamiento');
    try {
      const resp = await SmartCoffee.api.get('/despacho/alistamiento');
      document.getElementById('badge-total-despacho').textContent = `${resp.total_pendientes_entrega} reservas por entregar`;

      if (!resp.franjas || resp.franjas.length === 0) {
        cont.innerHTML = '<p class="text-muted">No hay franjas publicadas para hoy.</p>';
        return;
      }

      cont.innerHTML = resp.franjas.map((f) => `
        <div style="border:2px solid var(--tinta);border-radius:15px;padding:16px;margin-bottom:14px;background:var(--crema-card);box-shadow:0 3px 0 var(--tinta);">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
            <div>
              <strong class="font-display" style="font-size:17px;">Franja: ${SmartCoffee.escaparHtml(f.etiqueta)}</strong>
              ${f.vigente ? '<span class="badge badge-green" style="margin-left:8px;">En curso</span>' : ''}
            </div>
            <span class="badge badge-brown">${f.total_confirmadas} confirmadas · ${f.cupo_disponible}/${f.cupo_maximo} libres</span>
          </div>

          ${f.consolidado_platos.length === 0
            ? '<p class="text-muted">Sin reservas confirmadas pendientes en esta franja.</p>'
            : f.consolidado_platos.map((p) => `
                <div style="background:#fff;border:1.5px solid var(--tinta);border-radius:11px;padding:10px 14px;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                  <div>
                    <strong>${SmartCoffee.escaparHtml(p.nombre)}</strong>
                    <span class="badge ${p.categoria === 'PEDIDO_ESPECIAL' ? 'badge-amber' : 'badge-green'}" style="margin-left:6px;">
                      ${p.categoria === 'PEDIDO_ESPECIAL' ? 'Patacón Especial' : 'Almuerzo Común'}
                    </span>
                  </div>
                  <div style="font-weight:800;">
                    ${p.confirmados} confirmado(s)
                    ${p.categoria === 'PEDIDO_ESPECIAL' ? `<span class="badge badge-green" style="margin-left:6px;">${p.listos_cocina} listo(s) en cocina</span>` : ''}
                  </div>
                </div>
              `).join('')
          }

          ${f.pedidos_especiales_detalle.length > 0 ? `
            <div style="margin-top:10px;padding-top:10px;border-top:1.5px dashed var(--borde-suave);">
              <div class="text-muted" style="font-weight:700;margin-bottom:6px;">Pedidos Especiales en Cocina (clic para validar):</div>
              <div style="display:flex;flex-wrap:wrap;gap:8px;">
                ${f.pedidos_especiales_detalle.map((esp) => `
                  <span class="badge ${esp.estado_preparacion === 'LISTO' ? 'badge-green' : (esp.estado_preparacion === 'EN_PREPARACION' ? 'badge-amber' : 'badge-gray')}" style="cursor:pointer;" onclick="probarDesdeAlistamiento('${SmartCoffee.escaparHtml(esp.codigo_manual || '')}')">
                    #${SmartCoffee.escaparHtml(esp.codigo_manual || esp.id_reserva)} · ${SmartCoffee.escaparHtml(esp.plato_nombre)} — ${SmartCoffee.escaparHtml(esp.estado_preparacion)}
                  </span>
                `).join('')}
              </div>
            </div>
          ` : ''}
        </div>
      `).join('');
    } catch (err) {
      cont.innerHTML = `<div class="alert alert-danger">${SmartCoffee.escaparHtml(err.message)}</div>`;
    }
  }

  function probarDesdeAlistamiento(codigo) {
    if (!codigo) return;
    cambiarModoDespacho('escaner');
    document.getElementById('input-codigo-manual').value = codigo;
    ejecutarValidacion(codigo);
  }
</script>
@endpush

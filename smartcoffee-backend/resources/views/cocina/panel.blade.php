@extends('layouts.app')

@section('titulo', 'SmartCoffee UDC — Panel de Cocina en Tiempo Real')
@section('header_titulo', 'SmartCoffee UDC — Cocina')
@section('header_subtitulo', 'CUS-10 / RF-08 · Estación de Patacones Especiales al Momento')

@section('header_extra')
  <span class="badge badge-honey">● Solo Pedidos Especiales</span>
@endsection

@section('contenido')
<div class="container">
  <div class="hero-banner">
    <div style="display:flex;align-items:center;gap:18px;flex:1;min-width:250px;">
      <div class="hero-banner-mascot">
        <img src="/img/mascota_ojos_cafe.png" alt="Cocina SmartCoffee" />
      </div>
      <div>
        <h1 style="font-size:24px;color:var(--crema);line-height:1.15;">Tablero de Patacones Especiales en Tiempo Real</h1>
        <p style="color:#e4d3b8;font-size:13.5px;margin-top:4px;">
          Muestra exclusivamente <strong>Patacón con Queso</strong>, <strong>Patacón con Salchichón</strong> y <strong>Patacón con Chorizo</strong>. Sin ruido de buffet.
        </p>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <span id="contador-especiales" class="badge badge-honey" style="font-size:15px;padding:8px 16px;">0 órdenes activas</span>
      <button class="btn btn-outline btn-sm" onclick="cargarOrdenesCocina()">Sincronizar</button>
    </div>
  </div>

  <div id="contenedor-cocina" class="kitchen-columns">
    <div class="card" style="grid-column:1/-1;text-align:center;padding:42px;">
      Cargando tablero de cocina en tiempo real...
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  const usuarioCocina = SmartCoffee.exigirRol(['PERSONAL_COCINA', 'ADMINISTRADOR_GENERAL']);

  if (usuarioCocina) {
    document.getElementById('ws-status-badge').classList.remove('hidden');
    cargarOrdenesCocina();

    SmartCoffee.conectarWS(['cocina_especiales'], (evento, datos) => {
      if (evento === 'nuevo_pedido_especial') {
        SmartCoffee.mostrarToast(`Nuevo pedido especial: ${datos.plato_nombre} (#${datos.codigo_manual || ''})`, 'warning', 5000);
        cargarOrdenesCocina();
      } else if (evento === 'estado_preparacion_actualizado' || evento === 'orden_entregada' || evento === 'menu_publicado') {
        cargarOrdenesCocina();
      }
    });
  }

  async function cargarOrdenesCocina() {
    const cont = document.getElementById('contenedor-cocina');
    try {
      const resp = await SmartCoffee.api.get('/cocina/especiales');
      document.getElementById('contador-especiales').textContent = `${resp.total_especiales_pendientes} órdenes activas`;

      if (!resp.franjas || resp.franjas.length === 0) {
        cont.innerHTML = `
          <div class="card" style="grid-column:1/-1;text-align:center;padding:44px 24px;">
            <img src="/img/mascota_crema.png" alt="Cocina en espera" style="width:110px;height:110px;object-fit:contain;margin:0 auto 12px;" />
            <h2 class="card-title mb-1">Sin pedidos especiales pendientes por ahora</h2>
            <p class="text-muted">El tablero está conectado en tiempo real (WSS). Cuando un cliente confirme un Patacón Especial, aparecerá aquí automáticamente (CUS-10 Flujo 3a).</p>
          </div>
        `;
        return;
      }

      cont.innerHTML = resp.franjas.map((franja) => `
        <div class="kitchen-col">
          <div class="kitchen-col-header">
            <span class="font-display" style="font-size:17px;">${SmartCoffee.escaparHtml(franja.etiqueta)}</span>
            <span class="badge ${franja.vigente ? 'badge-green' : 'badge-brown'}">
              ${franja.vigente ? 'En curso' : `${franja.ordenes.length} orden(es)`}
            </span>
          </div>
          ${franja.ordenes.map((orden) => renderOrdenCocina(orden)).join('')}
        </div>
      `).join('');
    } catch (err) {
      SmartCoffee.mostrarToast(err.message, 'error');
    }
  }

  function badgeEstadoPrep(estado) {
    if (estado === 'LISTO') return '<span class="badge badge-green">Listo ✓</span>';
    if (estado === 'EN_PREPARACION') return '<span class="badge badge-amber">En Preparación</span>';
    return '<span class="badge badge-gray">Pendiente</span>';
  }

  function renderOrdenCocina(o) {
    return `
      <div class="order-card estado-${o.estado_preparacion}">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
          <div>
            <div class="font-display" style="font-weight:700;font-size:16.5px;color:var(--tinta);">
              #${SmartCoffee.escaparHtml(o.codigo_manual)} — ${SmartCoffee.escaparHtml(o.plato_nombre)}
            </div>
            <div class="text-muted" style="margin-top:3px;font-size:12.5px;">
              Cliente: ${SmartCoffee.escaparHtml(o.cliente_nombre)} · ${SmartCoffee.escaparHtml(o.fecha_hora_creacion || '')}
            </div>
          </div>
          ${badgeEstadoPrep(o.estado_preparacion)}
        </div>
        <div style="display:flex;gap:8px;margin-top:12px;">
          <button class="btn btn-sm ${o.estado_preparacion === 'EN_PREPARACION' ? 'btn-primary' : 'btn-outline'}"
                  style="flex:1;"
                  ${o.estado_preparacion === 'EN_PREPARACION' ? 'disabled' : ''}
                  onclick="cambiarEstado(${o.id_reserva}, 'EN_PREPARACION')">
            En Preparación
          </button>
          <button class="btn btn-sm ${o.estado_preparacion === 'LISTO' ? 'btn-success' : 'btn-dark'}"
                  style="flex:1;"
                  ${o.estado_preparacion === 'LISTO' ? 'disabled' : ''}
                  onclick="cambiarEstado(${o.id_reserva}, 'LISTO')">
            Marcar Listo ✓
          </button>
        </div>
      </div>
    `;
  }

  async function cambiarEstado(idReserva, nuevoEstado) {
    try {
      const resp = await SmartCoffee.api.patch(`/cocina/especiales/${idReserva}/estado`, {
        estado_preparacion: nuevoEstado,
      });
      SmartCoffee.mostrarToast(resp.mensaje, 'success');
      cargarOrdenesCocina();
    } catch (err) {
      SmartCoffee.mostrarToast(err.message, 'error');
    }
  }
</script>
@endpush

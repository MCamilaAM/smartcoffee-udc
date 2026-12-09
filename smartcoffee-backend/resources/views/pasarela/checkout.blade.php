@extends('layouts.app')

@section('titulo', 'Pasarela Entidad Financiera — SmartCoffee UDC')
@section('header_titulo', 'Entidad Financiera — Pago Seguro')
@section('header_subtitulo', 'IC-03 / CUS-04 · Autorización de Pago Local con Webhook HMAC')

@section('contenido')
<div class="container-sm">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Autorización de Pago Digital</h2>
        <p class="text-muted">Pasarela Local Integrada (PSE / Nequi / Daviplata)</p>
      </div>
      <span id="badge-medio-pasarela" class="badge badge-honey">Cargando...</span>
    </div>

    <div id="pasarela-contenido">Cargando detalles de la transacción...</div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  const referencia = @json($referencia);
  let detallePago = null;

  async function cargarPasarela() {
    const cont = document.getElementById('pasarela-contenido');
    try {
      detallePago = await SmartCoffee.api.get(`/pagos/pasarela/${encodeURIComponent(referencia)}`);
      document.getElementById('badge-medio-pasarela').textContent = detallePago.metodo_pago_local;

      if (detallePago.estado_pago !== 'PENDIENTE') {
        cont.innerHTML = `
          <div class="alert ${detallePago.estado_pago === 'APROBADO' ? 'alert-success' : 'alert-danger'}">
            <strong>Transacción procesada:</strong> Estado <strong>${SmartCoffee.escaparHtml(detallePago.estado_pago)}</strong>.
          </div>
          <a href="/cliente" class="btn btn-dark btn-block">Volver a SmartCoffee UDC</a>
        `;
        return;
      }

      if (detallePago.expirada) {
        cont.innerHTML = `
          <div class="alert alert-warning">
            El tiempo de retención de 10 minutos ha vencido. Esta orden fue cancelada y el cupo liberado.
          </div>
          <a href="/cliente" class="btn btn-dark btn-block">Volver al Menú del Día</a>
        `;
        return;
      }

      cont.innerHTML = `
        <div style="background:var(--crema-card);border:2px dashed var(--borde-suave);border-radius:14px;padding:18px;margin-bottom:18px;">
          <div style="font-size:13px;color:var(--texto-suave);">Comercio: <strong>Cafetería UDC — Sede Piedra de Bolívar</strong></div>
          <div class="font-display" style="font-size:32px;font-weight:700;color:var(--tinta);margin:6px 0;">
            ${SmartCoffee.formatoCOP(detallePago.monto)} COP
          </div>
          <div style="font-size:13px;"><strong>Referencia:</strong> <code>${SmartCoffee.escaparHtml(detallePago.referencia_unica)}</code></div>
          <div style="font-size:13px;"><strong>Pedido:</strong> ${SmartCoffee.escaparHtml(detallePago.plato)} (${SmartCoffee.escaparHtml(detallePago.franja)})</div>
          <div style="font-size:13px;"><strong>Titular:</strong> ${SmartCoffee.escaparHtml(detallePago.cliente)}</div>
        </div>

        <div style="display:flex;flex-direction:column;gap:10px;">
          <button id="btn-aprobar" class="btn btn-success btn-block" style="padding:14px;" onclick="enviarWebhook('APROBADO')">
            ✓ Autorizar y Aprobar Pago (Webhook APROBADO)
          </button>
          <button id="btn-rechazar" class="btn btn-danger btn-block" onclick="enviarWebhook('RECHAZADO')">
            ✕ Simular Pago Rechazado (Libera Cupo)
          </button>
          <button id="btn-async" class="btn btn-outline btn-block" onclick="simularWebhookAsincrono()">
            ⏱ Simular Flujo Alt 4a (Cerrar App + Webhook en 3s)
          </button>
          <a href="/cliente" class="btn btn-ghost btn-block">Cancelar y volver</a>
        </div>
      `;
    } catch (err) {
      cont.innerHTML = `<div class="alert alert-danger">${SmartCoffee.escaparHtml(err.message)}</div>`;
    }
  }

  async function enviarWebhook(estado) {
    ['btn-aprobar', 'btn-rechazar', 'btn-async'].forEach((id) => {
      const b = document.getElementById(id);
      if (b) b.disabled = true;
    });
    const firma = estado === 'APROBADO' ? detallePago.firma_aprobacion : detallePago.firma_rechazo;

    try {
      const resp = await SmartCoffee.api.post('/pagos/webhook', {
        referencia_unica: detallePago.referencia_unica,
        estado_pago: estado,
        firma,
      });

      const cont = document.getElementById('pasarela-contenido');
      if (resp.estado_pago === 'APROBADO') {
        cont.innerHTML = `
          <div style="text-align:center;">
            <img src="/img/mascota_helado.png" alt="Pago aprobado" style="width:96px;height:96px;object-fit:contain;margin:0 auto 10px;" />
            <div class="alert alert-success">
              <strong>¡Pago Aprobado!</strong> Comprobante electrónico y código QR generados (<code>${SmartCoffee.escaparHtml(resp.comprobante?.codigo_manual || '')}</code>).
            </div>
            <a href="/cliente" class="btn btn-dark btn-block">Ver Mi Ticket y Código QR</a>
          </div>
        `;
      } else {
        cont.innerHTML = `
          <div class="alert alert-danger">
            <strong>Pago Rechazado.</strong> ${SmartCoffee.escaparHtml(resp.motivo || 'El cupo retenido fue liberado automáticamente.')}
          </div>
          <a href="/cliente" class="btn btn-primary btn-block">Volver al Menú del Día</a>
        `;
      }
    } catch (err) {
      SmartCoffee.mostrarToast(err.message, 'error');
    }
  }

  function simularWebhookAsincrono() {
    SmartCoffee.mostrarToast('Simulando Flujo 4a: el webhook llegará en 3 segundos...', 'info', 4000);
    setTimeout(() => {
      fetch('/api/pagos/webhook', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({
          referencia_unica: detallePago.referencia_unica,
          estado_pago: 'APROBADO',
          firma: detallePago.firma_aprobacion,
        }),
      });
    }, 3000);
    window.location.href = '/cliente';
  }

  cargarPasarela();
</script>
@endpush

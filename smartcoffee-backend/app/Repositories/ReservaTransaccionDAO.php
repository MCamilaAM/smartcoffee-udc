<?php

namespace App\Repositories;

use App\Models\ComprobanteQR;
use App\Models\EntidadFinanciera;
use App\Models\PagoTransaccion;
use App\Models\Reserva;
use Illuminate\Support\Collection;

/**
 * ReservaTransaccionDAO (Capa 4: persistencia.dao).
 * Administra reservas, pagos transaccionales, comprobantes QR indexados (RNF-02 <= 2s),
 * entregas físicas y consultas diferenciadas para Cocina y Despacho (CUS-10).
 */
class ReservaTransaccionDAO
{
    public function __construct(private readonly GestorConexionesDB $db) {}

    /**
     * Regla de unicidad diaria por cliente (RF-04, Arq. Soft Sección 9):
     * El cliente no puede tener otra reserva activa (PENDIENTE_PAGO, CONFIRMADA, ENTREGADA)
     * en ninguna franja perteneciente al mismo menu_diario.
     */
    public function tieneReservaActivaEnMenu(int $idCliente, int $idMenu): bool
    {
        return Reserva::where('id_cliente', $idCliente)
            ->whereIn('estado', Reserva::ESTADOS_ACTIVOS_UNICIDAD)
            ->whereHas('franja', fn ($q) => $q->where('id_menu', $idMenu))
            ->exists();
    }

    public function insertarReservaPendiente(array $datos): Reserva
    {
        return Reserva::create([
            'codigo_unico' => $datos['codigo_unico'],
            'id_cliente' => $datos['id_cliente'],
            'id_plato' => $datos['id_plato'],
            'id_franja' => $datos['id_franja'],
            'fecha_hora_creacion' => now(),
            'cantidad' => 1,
            'valor_total' => $datos['valor_total'],
            'estado' => 'PENDIENTE_PAGO',
            'estado_preparacion' => null,
            'fecha_expiracion_retencion' => $datos['fecha_expiracion_retencion'],
            'fecha_hora_entrega' => null,
        ]);
    }

    public function obtenerReservaConDetalle(int $idReserva): ?Reserva
    {
        return Reserva::with([
            'cliente.persona',
            'plato',
            'franja.menu',
            'despachador.persona',
            'cocina.persona',
            'pago.entidadFinanciera',
            'comprobante',
        ])->find($idReserva);
    }

    public function obtenerReservaActualCliente(int $idCliente, string $fecha): ?Reserva
    {
        return Reserva::with([
            'cliente.persona',
            'plato',
            'franja.menu',
            'pago.entidadFinanciera',
            'comprobante',
        ])
            ->where('id_cliente', $idCliente)
            ->whereHas('franja.menu', fn ($q) => $q->where('fecha', $fecha))
            ->orderByDesc('id_reserva')
            ->first();
    }

    public function listarHistorialCliente(int $idCliente): Collection
    {
        return Reserva::with(['plato', 'franja.menu', 'pago', 'comprobante'])
            ->where('id_cliente', $idCliente)
            ->orderByDesc('fecha_hora_creacion')
            ->limit(20)
            ->get();
    }

    public function obtenerEntidadFinancieraActiva(): ?EntidadFinanciera
    {
        return EntidadFinanciera::where('servicio_disponible', true)->first();
    }

    public function registrarIntentoPago(array $datos): PagoTransaccion
    {
        return PagoTransaccion::create([
            'id_reserva' => $datos['id_reserva'],
            'id_entidad' => $datos['id_entidad'],
            'referencia_unica' => $datos['referencia_unica'],
            'metodo_pago_local' => $datos['metodo_pago_local'],
            'monto' => $datos['monto'],
            'estado_pago' => 'PENDIENTE',
            'fecha_intento' => now(),
            'fecha_respuesta' => null,
        ]);
    }

    public function buscarPagoPorReferencia(string $referencia): ?PagoTransaccion
    {
        return PagoTransaccion::with(['reserva.plato', 'reserva.franja.menu', 'reserva.cliente.persona', 'entidadFinanciera'])
            ->where('referencia_unica', $referencia)
            ->first();
    }

    public function buscarPagoPorReserva(int $idReserva): ?PagoTransaccion
    {
        return PagoTransaccion::with(['entidadFinanciera'])->where('id_reserva', $idReserva)->first();
    }

    public function actualizarEstadoPagoYReservaConfirmada(PagoTransaccion $pago, Reserva $reserva, bool $esEspecial): void
    {
        $pago->estado_pago = 'APROBADO';
        $pago->fecha_respuesta = now();
        $pago->save();

        $reserva->estado = 'CONFIRMADA';
        $reserva->estado_preparacion = $esEspecial ? 'PENDIENTE' : null;
        $reserva->save();
    }

    public function actualizarEstadoPagoYReservaRechazada(?PagoTransaccion $pago, Reserva $reserva): void
    {
        if ($pago && $pago->estado_pago === 'PENDIENTE') {
            $pago->estado_pago = 'RECHAZADO';
            $pago->fecha_respuesta = now();
            $pago->save();
        }

        $reserva->estado = 'CANCELADA';
        $reserva->save();
    }

    public function obtenerReservasPendientesExpiradas(): Collection
    {
        return Reserva::with(['franja', 'pago'])
            ->where('estado', 'PENDIENTE_PAGO')
            ->where('fecha_expiracion_retencion', '<', now())
            ->get();
    }

    public function guardarComprobanteQR(int $idReserva, string $codigoQrUnico, string $codigoManual): ComprobanteQR
    {
        return ComprobanteQR::create([
            'id_reserva' => $idReserva,
            'codigo_qr_unico' => $codigoQrUnico,
            'codigo_manual' => $codigoManual,
            'fecha_emision' => now(),
            'valido' => true,
        ]);
    }

    /**
     * Búsqueda indexada por codigo_qr_unico o codigo_manual (UNIQUE INDEX — RNF-02 <= 2s).
     */
    public function buscarComprobanteYReserva(string $codigo): ?ComprobanteQR
    {
        $limpio = trim($codigo);

        return ComprobanteQR::with([
            'reserva.cliente.persona',
            'reserva.plato',
            'reserva.franja.menu',
            'reserva.pago',
            'reserva.despachador.persona',
        ])
            ->where('codigo_qr_unico', $limpio)
            ->orWhere('codigo_manual', strtoupper($limpio))
            ->first();
    }

    public function marcarEntregada(int $idReserva, int $idDespachador): Reserva
    {
        $reserva = Reserva::lockForUpdate()->findOrFail($idReserva);
        $reserva->estado = 'ENTREGADA';
        $reserva->id_despachador = $idDespachador;
        $reserva->fecha_hora_entrega = now();
        $reserva->save();

        return $reserva;
    }

    public function invalidarComprobanteQR(int $idReserva): bool
    {
        return ComprobanteQR::where('id_reserva', $idReserva)->update(['valido' => false]) > 0;
    }

    /**
     * CUS-10 (Personal de Cocina): EXCLUSIVAMENTE reservas CONFIRMADAS de categoría PEDIDO_ESPECIAL.
     */
    public function listarConfirmadasEspeciales(string $fecha): Collection
    {
        return Reserva::with(['cliente.persona', 'plato', 'franja', 'comprobante', 'cocina.persona'])
            ->where('estado', 'CONFIRMADA')
            ->whereHas('plato', fn ($q) => $q->where('categoria', 'PEDIDO_ESPECIAL'))
            ->whereHas('franja.menu', fn ($q) => $q->where('fecha', $fecha))
            ->orderBy('id_franja')
            ->orderBy('fecha_hora_creacion')
            ->get();
    }

    /**
     * CUS-10 (Despachador): Totalidad de reservas CONFIRMADAS (BUFFET + PEDIDO_ESPECIAL) por franja.
     */
    public function listarTodasConfirmadasPorFecha(string $fecha, ?int $idFranja = null): Collection
    {
        $query = Reserva::with(['cliente.persona', 'plato', 'franja', 'comprobante'])
            ->where('estado', 'CONFIRMADA')
            ->whereHas('franja.menu', fn ($q) => $q->where('fecha', $fecha));

        if ($idFranja !== null) {
            $query->where('id_franja', $idFranja);
        }

        return $query->orderBy('id_franja')->orderBy('fecha_hora_creacion')->get();
    }

    public function actualizarEstadoPrep(int $idReserva, string $estadoPrep, int $idCocina): Reserva
    {
        $reserva = Reserva::with(['plato', 'franja', 'comprobante', 'cliente.persona'])
            ->lockForUpdate()
            ->findOrFail($idReserva);

        $reserva->estado_preparacion = $estadoPrep;
        $reserva->id_cocina = $idCocina;
        $reserva->save();

        return $reserva;
    }
}

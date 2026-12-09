<?php

namespace App\Services\Especializados;

use App\Models\Reserva;
use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IComprobanteQR;
use Illuminate\Support\Str;

/**
 * Nivel 3B: ServicioComprobantesQR (CUS-05, CUS-07, CUS-08, RDA-01, RDA-02, UI-06).
 * Genera códigos QR únicos firmados y códigos manuales de respaldo (ej. SC-4829),
 * valida códigos contra la base indexada en <= 2 s e invalida tras la entrega.
 */
class ServicioComprobantesQR implements IComprobanteQR
{
    public function __construct(private readonly IAccesoDatos $datos) {}

    public function generarComprobanteDeReserva(int $idReserva): array
    {
        $reserva = $this->datos->reservaTransaccion()->obtenerReservaConDetalle($idReserva);
        if (!$reserva) {
            throw new \RuntimeException('La reserva solicitada no existe.');
        }

        if ($reserva->estado !== 'CONFIRMADA' || !$reserva->pago || $reserva->pago->estado_pago !== 'APROBADO') {
            throw new \RuntimeException("No se puede generar el comprobante: la reserva se encuentra en estado {$reserva->estado} sin pago aprobado.");
        }

        // Idempotencia: si ya fue generado, retornarlo directamente (Flujo Alt 5a de CUS-05)
        if ($reserva->comprobante) {
            return $this->formatearComprobante($reserva);
        }

        [$codigoQrUnico, $codigoManual] = $this->generarCodigos($reserva);
        $this->datos->reservaTransaccion()->guardarComprobanteQR($reserva->id_reserva, $codigoQrUnico, $codigoManual);

        $reservaActualizada = $this->datos->reservaTransaccion()->obtenerReservaConDetalle($idReserva);
        return $this->formatearComprobante($reservaActualizada);
    }

    public function generarCodigos(Reserva $reserva): array
    {
        $secret = (string) config('smartcoffee.qr_secret');
        $payload = "{$reserva->codigo_unico}|{$reserva->id_reserva}|{$reserva->id_cliente}";
        $firma = strtoupper(substr(hash_hmac('sha256', $payload, $secret), 0, 16));
        $codigoQrUnico = "SCUDC-{$reserva->codigo_unico}-{$firma}";

        // Código manual corto tipo SC-4829 (garantizando unicidad)
        $codigoManual = 'SC-' . random_int(1000, 9999);
        $intentos = 0;
        while ($this->datos->reservaTransaccion()->buscarComprobanteYReserva($codigoManual) !== null && $intentos < 20) {
            $codigoManual = 'SC-' . strtoupper(Str::random(4)) . random_int(10, 99);
            $intentos++;
        }

        return [$codigoQrUnico, $codigoManual];
    }

    public function validarCodigo(string $codigo): ?array
    {
        $comprobante = $this->datos->reservaTransaccion()->buscarComprobanteYReserva($codigo);
        if (!$comprobante || !$comprobante->reserva) {
            return null;
        }

        return [
            'comprobante' => $comprobante,
            'reserva' => $comprobante->reserva,
        ];
    }

    public function invalidar(int $idReserva): bool
    {
        return $this->datos->reservaTransaccion()->invalidarComprobanteQR($idReserva);
    }

    public function formatearComprobante(Reserva $reserva): array
    {
        return [
            'id_comprobante' => $reserva->comprobante?->id_comprobante,
            'id_reserva' => $reserva->id_reserva,
            'codigo_unico' => $reserva->codigo_unico,
            'codigo_qr_unico' => $reserva->comprobante?->codigo_qr_unico,
            'codigo_manual' => $reserva->comprobante?->codigo_manual,
            'valido' => (bool) ($reserva->comprobante?->valido ?? false),
            'fecha_emision' => $reserva->comprobante?->fecha_emision?->format('Y-m-d H:i:s'),
            // Datos mínimos del pedido (RDA-01)
            'cliente' => [
                'id_persona' => $reserva->cliente->id_persona,
                'nombre' => $reserva->cliente->persona->nombre,
                'tipo_cliente' => $reserva->cliente->tipo_cliente,
                'correo' => $reserva->cliente->persona->correo,
            ],
            'plato' => [
                'id_plato' => $reserva->plato->id_plato,
                'nombre' => $reserva->plato->nombre,
                'categoria' => $reserva->plato->categoria,
                'es_especial' => $reserva->plato->esEspecial(),
            ],
            'cantidad' => $reserva->cantidad,
            'franja_horaria' => [
                'id_franja' => $reserva->franja->id_franja,
                'hora_inicio' => $reserva->franja->hora_inicio,
                'hora_fin' => $reserva->franja->hora_fin,
                'etiqueta' => $reserva->franja->etiqueta(),
                'fecha_menu' => $reserva->franja->menu?->fecha?->format('Y-m-d'),
            ],
            'valor_total' => (float) $reserva->valor_total,
            'metodo_pago' => $reserva->pago?->metodo_pago_local,
            'referencia_pago' => $reserva->pago?->referencia_unica,
            'estado' => $reserva->estado,
            'estado_preparacion' => $reserva->estado_preparacion,
            'fecha_hora_creacion' => $reserva->fecha_hora_creacion?->format('Y-m-d H:i:s'),
            'fecha_hora_entrega' => $reserva->fecha_hora_entrega?->format('Y-m-d H:i:s'),
            'despachador' => $reserva->despachador?->persona?->nombre,
        ];
    }
}

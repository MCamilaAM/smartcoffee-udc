<?php

namespace App\Services\Especializados;

use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IPagosReembolsos;
use App\Services\Contracts\IPasarelaPagos;
use Illuminate\Support\Str;

/**
 * Nivel 3B: ServicioPagosReembolsos (CUS-04, IC-03, RDA-02).
 * Registra intentos idempotentes en pago_transaccion y delega el cobro
 * al adaptador aislado PasarelaEntidadFinanciera.
 */
class ServicioPagosReembolsos implements IPagosReembolsos
{
    public function __construct(
        private readonly IAccesoDatos $datos,
        private readonly IPasarelaPagos $pasarela,
    ) {}

    public function iniciarTransaccion(int $idReserva, float $monto, string $medioPagoLocal, array $contexto): array
    {
        $entidad = $this->datos->reservaTransaccion()->obtenerEntidadFinancieraActiva();
        if (!$entidad) {
            throw new \RuntimeException('La Entidad Financiera no se encuentra disponible en este momento (DEP-01).');
        }

        $mediosPermitidos = $entidad->mediosDisponibles();
        if (!in_array($medioPagoLocal, $mediosPermitidos, true)) {
            throw new \InvalidArgumentException(
                'Medio de pago local no soportado. Medios habilitados: ' . implode(', ', $mediosPermitidos)
            );
        }

        // Control de idempotencia (RDA-02): evitar cobros duplicados sobre la misma reserva
        $existente = $this->datos->reservaTransaccion()->buscarPagoPorReserva($idReserva);
        if ($existente) {
            if ($existente->estado_pago === 'APROBADO') {
                throw new \RuntimeException('Esta reserva ya posee una transacción aprobada (referencia ya procesada - RDA-02).');
            }
            if ($existente->estado_pago === 'PENDIENTE') {
                // Reutilizar la transacción pendiente existente permitiendo actualizar el medio elegido
                $existente->metodo_pago_local = $medioPagoLocal;
                $existente->save();
                $respuestaPasarela = $this->pasarela->procesarCobro(
                    $existente->referencia_unica,
                    (float) $existente->monto,
                    $medioPagoLocal,
                    ['endpoint_api' => $entidad->endpoint_api]
                );
                return [
                    'transaccion' => $existente,
                    'entidad' => $entidad,
                    'pasarela' => $respuestaPasarela,
                ];
            }
            throw new \RuntimeException('La transacción asociada a esta reserva ya fue rechazada. Debe crear una nueva reserva.');
        }

        $referenciaUnica = 'PAY-UDC-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(6));
        $transaccion = $this->datos->reservaTransaccion()->registrarIntentoPago([
            'id_reserva' => $idReserva,
            'id_entidad' => $entidad->id_entidad,
            'referencia_unica' => $referenciaUnica,
            'metodo_pago_local' => $medioPagoLocal,
            'monto' => $monto,
        ]);

        $respuestaPasarela = $this->pasarela->procesarCobro(
            $referenciaUnica,
            $monto,
            $medioPagoLocal,
            array_merge($contexto, ['endpoint_api' => $entidad->endpoint_api])
        );

        return [
            'transaccion' => $transaccion,
            'entidad' => $entidad,
            'pasarela' => $respuestaPasarela,
        ];
    }

    public function verificarWebhook(string $referenciaUnica, string $estadoPago, string $firma): bool
    {
        return $this->pasarela->verificarFirmaWebhook($referenciaUnica, $estadoPago, $firma);
    }

    public function generarFirmaWebhook(string $referenciaUnica, string $estadoPago): string
    {
        return $this->pasarela->firmarWebhook($referenciaUnica, $estadoPago);
    }
}

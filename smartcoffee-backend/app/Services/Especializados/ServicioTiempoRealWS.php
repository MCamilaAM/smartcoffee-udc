<?php

namespace App\Services\Especializados;

use App\Services\Contracts\ITiempoRealWSS;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Nivel 3B: ServicioTiempoRealWS (IC-02).
 * Emite eventos hacia el Proceso P2 (WebSocketServer) para difundir en tiempo real
 * hacia salas: cupos, cocina_especiales, despacho_franja y cliente:{id}.
 */
class ServicioTiempoRealWS implements ITiempoRealWSS
{
    public function emitirActualizacionCupos(int $idMenu, int $idPlato, int $cupoPlato, int $idFranja, int $cupoFranja): void
    {
        $this->emitir('cupos', 'cupos_actualizados', [
            'id_menu' => $idMenu,
            'id_plato' => $idPlato,
            'cupo_plato_disponible' => $cupoPlato,
            'id_franja' => $idFranja,
            'cupo_franja_disponible' => $cupoFranja,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function notificarMenuPublicado(int $idMenu, string $fecha): void
    {
        $payload = [
            'id_menu' => $idMenu,
            'fecha' => $fecha,
            'timestamp' => now()->toIso8601String(),
        ];
        $this->emitir('cupos', 'menu_publicado', $payload);
        $this->emitir('despacho_franja', 'menu_publicado', $payload);
        $this->emitir('cocina_especiales', 'menu_publicado', $payload);
    }

    public function emitirNuevaReservaConfirmada(array $ordenPayload): void
    {
        // Despacho siempre recibe TODAS las reservas confirmadas (buffet + especiales)
        $this->emitir('despacho_franja', 'nueva_reserva_confirmada', $ordenPayload);

        // Cocina recibe EXCLUSIVAMENTE pedidos especiales (RF-08 / CUS-10)
        if (($ordenPayload['categoria'] ?? '') === 'PEDIDO_ESPECIAL') {
            $this->emitir('cocina_especiales', 'nuevo_pedido_especial', $ordenPayload);
        }
    }

    public function emitirEstadoPreparacion(int $idReserva, string $estadoPreparacion, array $extra = []): void
    {
        $payload = array_merge($extra, [
            'id_reserva' => $idReserva,
            'estado_preparacion' => $estadoPreparacion,
            'timestamp' => now()->toIso8601String(),
        ]);
        $this->emitir('cocina_especiales', 'estado_preparacion_actualizado', $payload);
        $this->emitir('despacho_franja', 'estado_preparacion_actualizado', $payload);
    }

    public function retirarOrdenDeTableroPendientes(int $idReserva, int $idFranja, string $categoria): void
    {
        $payload = [
            'id_reserva' => $idReserva,
            'id_franja' => $idFranja,
            'categoria' => $categoria,
            'timestamp' => now()->toIso8601String(),
        ];
        $this->emitir('despacho_franja', 'orden_entregada', $payload);
        if ($categoria === 'PEDIDO_ESPECIAL') {
            $this->emitir('cocina_especiales', 'orden_entregada', $payload);
        }
    }

    public function emitirResultadoPagoCliente(int $idCliente, array $payload): void
    {
        $this->emitir("cliente:{$idCliente}", 'resultado_pago', $payload);
    }

    private function emitir(string $canal, string $evento, array $datos): void
    {
        $url = (string) config('smartcoffee.ws_internal_url');
        if (!$url) {
            return;
        }

        try {
            Http::timeout(1.5)->post($url, [
                'canal' => $canal,
                'evento' => $evento,
                'datos' => $datos,
            ]);
        } catch (\Throwable $e) {
            // Aislamiento: una falla temporal del broker WS nunca bloquea la transacción operativa
            Log::warning("[WSS/IC-02] No se pudo emitir evento {$evento} en canal {$canal}: " . $e->getMessage());
        }
    }
}

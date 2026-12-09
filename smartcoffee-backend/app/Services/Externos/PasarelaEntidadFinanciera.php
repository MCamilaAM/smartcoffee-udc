<?php

namespace App\Services\Externos;

use App\Services\Contracts\IPasarelaPagos;

/**
 * Adaptador externo aislado: PasarelaEntidadFinanciera (servicios_externos — IC-03, DEP-01, RES-04).
 * Delega el procesamiento de cobros con monto exacto y referencia idempotente para medios locales
 * (PSE y Nequi / Daviplata) con confirmación asíncrona vía webhooks firmados HMAC-SHA256.
 */
class PasarelaEntidadFinanciera implements IPasarelaPagos
{
    public function procesarCobro(string $referenciaUnica, float $monto, string $medioPagoLocal, array $contexto): array
    {
        $baseUrl = rtrim((string) ($contexto['endpoint_api'] ?? config('app.url') . '/pasarela'), '/');

        return [
            'referencia_unica' => $referenciaUnica,
            'monto' => $monto,
            'moneda' => 'COP',
            'medio_pago_local' => $medioPagoLocal,
            'estado_inicial' => 'PENDIENTE',
            'url_autorizacion' => "{$baseUrl}/{$referenciaUnica}",
            'webhook_url' => rtrim((string) config('app.url'), '/') . '/api/pagos/webhook',
            'firma_aprobacion' => $this->firmarWebhook($referenciaUnica, 'APROBADO'),
            'firma_rechazo' => $this->firmarWebhook($referenciaUnica, 'RECHAZADO'),
        ];
    }

    public function firmarWebhook(string $referenciaUnica, string $estadoPago): string
    {
        $secret = (string) config('smartcoffee.webhook_secret');
        return hash_hmac('sha256', "{$referenciaUnica}|{$estadoPago}", $secret);
    }

    public function verificarFirmaWebhook(string $referenciaUnica, string $estadoPago, string $firma): bool
    {
        $esperada = $this->firmarWebhook($referenciaUnica, $estadoPago);
        return hash_equals($esperada, $firma);
    }
}

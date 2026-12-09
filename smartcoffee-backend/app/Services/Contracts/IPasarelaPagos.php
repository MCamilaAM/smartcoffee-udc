<?php

namespace App\Services\Contracts;

interface IPasarelaPagos
{
    public function procesarCobro(string $referenciaUnica, float $monto, string $medioPagoLocal, array $contexto): array;
    public function firmarWebhook(string $referenciaUnica, string $estadoPago): string;
    public function verificarFirmaWebhook(string $referenciaUnica, string $estadoPago, string $firma): bool;
}

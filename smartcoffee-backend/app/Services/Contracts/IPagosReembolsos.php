<?php

namespace App\Services\Contracts;

interface IPagosReembolsos
{
    public function iniciarTransaccion(int $idReserva, float $monto, string $medioPagoLocal, array $contexto): array;
    public function verificarWebhook(string $referenciaUnica, string $estadoPago, string $firma): bool;
    public function generarFirmaWebhook(string $referenciaUnica, string $estadoPago): string;
}

<?php

namespace App\Services\Contracts;

interface IComprobanteQR
{
    public function generarComprobanteDeReserva(int $idReserva): array;
    public function validarCodigo(string $codigo): ?array;
    public function invalidar(int $idReserva): bool;
    public function formatearComprobante(\App\Models\Reserva $reserva): array;
}

<?php

namespace App\Services\Contracts;

interface IServicioReservas
{
    public function crearReservaPendiente(int $idCliente, int $idPlato, int $idFranja): array;
    public function obtenerReservaActivaCliente(int $idCliente): ?array;
    public function listarHistorialCliente(int $idCliente): array;
    public function ejecutarCobroDigital(int $idCliente, int $idReserva, string $medioPagoLocal): array;
    public function obtenerDetallePasarela(string $referenciaUnica): array;
    public function procesarWebhookPago(string $referenciaUnica, string $estadoPago, string $firma): array;
    public function obtenerComprobanteReserva(int $idCliente, int $idReserva): array;
    public function liberarReservasExpiradas(): int;
}

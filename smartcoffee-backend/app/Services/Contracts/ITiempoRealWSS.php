<?php

namespace App\Services\Contracts;

interface ITiempoRealWSS
{
    public function emitirActualizacionCupos(int $idMenu, int $idPlato, int $cupoPlato, int $idFranja, int $cupoFranja): void;
    public function notificarMenuPublicado(int $idMenu, string $fecha): void;
    public function emitirNuevaReservaConfirmada(array $ordenPayload): void;
    public function emitirEstadoPreparacion(int $idReserva, string $estadoPreparacion, array $extra = []): void;
    public function retirarOrdenDeTableroPendientes(int $idReserva, int $idFranja, string $categoria): void;
    public function emitirResultadoPagoCliente(int $idCliente, array $payload): void;
}

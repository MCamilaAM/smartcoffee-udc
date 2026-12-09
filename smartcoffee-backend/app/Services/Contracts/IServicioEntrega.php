<?php

namespace App\Services\Contracts;

interface IServicioEntrega
{
    public function verificarComprobanteParaEntrega(string $codigo, int $idDespachador): array;
    public function ejecutarEntrega(int $idReserva, int $idDespachador, ?string $observacionCambio = null): array;
    public function obtenerOrdenesCocina(?string $fecha = null): array;
    public function obtenerAlistamientoPorFranja(?string $fecha = null, ?int $idFranja = null): array;
    public function actualizarEstadoPreparacion(int $idReserva, string $estadoPrep, int $idCocina): array;
}

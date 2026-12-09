<?php

namespace App\Services\Contracts;

interface IServicioMenu
{
    public function obtenerMenuVigente(int $idCliente, ?string $fecha = null): array;
    public function obtenerConfiguracionBase(?string $fecha = null): array;
    public function validarYPublicarMenu(array $datos, int $idAdmin): array;
    public function actualizarParametrosOperativos(array $datos, int $idAdmin): array;
}

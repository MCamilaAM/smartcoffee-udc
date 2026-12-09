<?php

namespace App\Services\Contracts;

interface INotificaciones
{
    public function enviarCodigoVerificacion(string $correo, string $nombre, string $codigo): array;
    public function consultarBuzonSandbox(?string $correo = null): array;
}

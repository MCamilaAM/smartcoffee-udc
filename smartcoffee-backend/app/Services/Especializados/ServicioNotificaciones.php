<?php

namespace App\Services\Especializados;

use App\Services\Contracts\INotificaciones;
use App\Services\Contracts\IServicioCorreo;

/**
 * Nivel 3B: ServicioNotificaciones.
 * Encapsula la comunicación con ServidorCorreoSMTP (IC-05) para verificación de cuenta en CUS-01.
 */
class ServicioNotificaciones implements INotificaciones
{
    public function __construct(private readonly IServicioCorreo $servicioCorreo) {}

    public function enviarCodigoVerificacion(string $correo, string $nombre, string $codigo): array
    {
        return $this->servicioCorreo->enviarCorreoVerificacion($correo, $nombre, $codigo);
    }

    public function consultarBuzonSandbox(?string $correo = null): array
    {
        return $this->servicioCorreo->listarBuzonSandbox($correo);
    }
}

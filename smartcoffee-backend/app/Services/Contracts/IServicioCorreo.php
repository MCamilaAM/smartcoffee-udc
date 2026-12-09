<?php

namespace App\Services\Contracts;

interface IServicioCorreo
{
    /**
     * Envía correo de verificación de cuenta (IC-05).
     * Retorna metadata del envío (incluyendo preview en modo sandbox).
     */
    public function enviarCorreoVerificacion(string $correo, string $nombre, string $codigo): array;

    /**
     * Consulta los últimos correos enviados en el buzón sandbox (para pruebas/demostración local).
     */
    public function listarBuzonSandbox(?string $correo = null): array;
}

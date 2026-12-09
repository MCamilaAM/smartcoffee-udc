<?php

namespace App\Services\Contracts;

interface IServicioIdentidad
{
    public function procesarAutorregistroCliente(array $datos): array;
    public function reenviarCodigoVerificacion(string $correo): array;
    public function activarCuentaCliente(string $correo, string $codigoVerificacion): array;
    public function autenticar(string $correo, string $clave): array;
    public function obtenerPerfilActual(int $idPersona): array;
    public function listarPersonal(): array;
    public function aprovisionarCuentaPersonal(array $datos, int $idAdmin): array;
    public function actualizarCuentaPersonal(int $idPersona, array $datos, int $idAdmin): array;
    public function consultarBuzonCorreos(?string $correo = null): array;
    public function consultarAuditoriaReciente(int $limite = 50): array;
}

<?php

namespace App\Services\Contracts;

interface IAuditoria
{
    public function guardarEvento(string $tipoEvento, int $idPersona, array|string $detalle): void;
    public function listarEventosRecientes(int $limite = 50): array;
    public function archivarLogsVencidos(): int;
}

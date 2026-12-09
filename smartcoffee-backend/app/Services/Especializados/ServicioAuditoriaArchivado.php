<?php

namespace App\Services\Especializados;

use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IAuditoria;

/**
 * Nivel 3B: ServicioAuditoriaArchivado (RNF-08).
 * Registra eventos inmutables de no repudio con fecha, hora y usuario (6 meses activos)
 * y traslada lógicamente registros vencidos al repositorio smartcoffee_historico.
 */
class ServicioAuditoriaArchivado implements IAuditoria
{
    public function __construct(private readonly IAccesoDatos $datos) {}

    public function guardarEvento(string $tipoEvento, int $idPersona, array|string $detalle): void
    {
        $detalleTexto = is_array($detalle)
            ? json_encode($detalle, JSON_UNESCAPED_UNICODE)
            : $detalle;

        $this->datos->auditoriaNotif()->insertarAuditoria($idPersona, $tipoEvento, $detalleTexto);
    }

    public function listarEventosRecientes(int $limite = 50): array
    {
        return $this->datos->auditoriaNotif()->listarRecientes($limite)->map(fn ($e) => [
            'id_evento' => $e->id_evento,
            'id_persona' => $e->id_persona,
            'usuario' => $e->persona?->nombre,
            'correo' => $e->persona?->correo,
            'tipo_evento' => $e->tipo_evento,
            'fecha_hora' => $e->fecha_hora?->format('Y-m-d H:i:s'),
            'detalle' => json_decode($e->detalle, true) ?? $e->detalle,
            'archivado' => (bool) $e->archivado,
        ])->values()->all();
    }

    public function archivarLogsVencidos(): int
    {
        return $this->datos->auditoriaNotif()->archivarRegistrosMayores6Meses();
    }
}

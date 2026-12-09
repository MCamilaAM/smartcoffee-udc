<?php

namespace App\Repositories;

use App\Models\RegistroAuditoria;
use Illuminate\Support\Collection;

/**
 * AuditoriaNotifDAO (Capa 4: persistencia.dao).
 * Implementa registro de no repudio (RNF-08) y traslado lógico (> 6 meses)
 * hacia smartcoffee_historico sin borrado físico.
 */
class AuditoriaNotifDAO
{
    public function __construct(private readonly GestorConexionesDB $db) {}

    public function insertarAuditoria(int $idPersona, string $tipoEvento, string $detalle): RegistroAuditoria
    {
        return RegistroAuditoria::create([
            'id_persona' => $idPersona,
            'tipo_evento' => $tipoEvento,
            'fecha_hora' => now(),
            'detalle' => $detalle,
            'archivado' => false,
        ]);
    }

    public function listarRecientes(int $limite = 50): Collection
    {
        return RegistroAuditoria::with('persona')
            ->where('archivado', false)
            ->orderByDesc('id_evento')
            ->limit($limite)
            ->get();
    }

    /**
     * Eliminación lógica (archivado = true) y copia a smartcoffee_historico (> 6 meses, RNF-08).
     */
    public function archivarRegistrosMayores6Meses(): int
    {
        $corte = now()->subMonths(6);
        $pendientes = RegistroAuditoria::where('archivado', false)
            ->where('fecha_hora', '<', $corte)
            ->get();

        $total = 0;
        foreach ($pendientes as $evento) {
            $this->db->conexionHistorica()->table('registro_auditoria_historico')->updateOrInsert(
                ['id_evento' => $evento->id_evento],
                [
                    'id_persona' => $evento->id_persona,
                    'tipo_evento' => $evento->tipo_evento,
                    'fecha_hora' => $evento->fecha_hora,
                    'detalle' => $evento->detalle,
                    'fecha_archivado' => now(),
                ]
            );
            $evento->archivado = true;
            $evento->save();
            $total++;
        }

        return $total;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Contracts\IAuditoria;
use App\Services\Contracts\IServicioReservas;
use Illuminate\Console\Command;

/**
 * Proceso P3: MotorTareasProgramadas (Cron + Colas).
 * - Job de expiración de pagos (cada 1 min, corte configurado 10 min — CUS-03 / CUS-04).
 * - Job de archivado lógico > 6 meses hacia smartcoffee_historico (RNF-08).
 */
class MotorTareasProgramadas extends Command
{
    protected $signature = 'smartcoffee:tareas
                            {--daemon : Mantiene el planificador ejecutando cada 30 segundos}
                            {--solo-archivado : Ejecuta únicamente el archivado lógico de auditoría (> 6 meses)}';

    protected $description = 'Ejecuta las tareas programadas de SmartCoffee UDC (liberación de retenciones vencidas y archivado histórico)';

    public function handle(IServicioReservas $servicioReservas, IAuditoria $auditoria): int
    {
        if ($this->option('solo-archivado')) {
            $archivados = $auditoria->archivarLogsVencidos();
            $this->info("[RNF-08] Registros de auditoría archivados lógicamente (> 6 meses): {$archivados}");
            return self::SUCCESS;
        }

        if ($this->option('daemon')) {
            $this->info('[SmartCoffee UDC] MotorTareasProgramadas (P3) iniciado en modo demonio (ciclo cada 30s)...');
            while (true) {
                $this->ejecutarCiclo($servicioReservas, $auditoria);
                sleep(30);
            }
        }

        $this->ejecutarCiclo($servicioReservas, $auditoria);
        return self::SUCCESS;
    }

    private function ejecutarCiclo(IServicioReservas $servicioReservas, IAuditoria $auditoria): void
    {
        try {
            $liberadas = $servicioReservas->liberarReservasExpiradas();
            if ($liberadas > 0) {
                $this->info('[' . now()->format('H:i:s') . "] Retenciones de pago expiradas liberadas: {$liberadas}");
            }

            // Archivado nocturno (> 6 meses)
            $archivados = $auditoria->archivarLogsVencidos();
            if ($archivados > 0) {
                $this->info('[' . now()->format('H:i:s') . "] Eventos de auditoría archivados en smartcoffee_historico: {$archivados}");
            }
        } catch (\Throwable $e) {
            $this->error('[' . now()->format('H:i:s') . '] Error en MotorTareasProgramadas: ' . $e->getMessage());
        }
    }
}

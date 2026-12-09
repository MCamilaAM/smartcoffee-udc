<?php

namespace App\Repositories;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * GestorConexionesDB (Capa 4: persistencia.orm).
 * Administra transacciones ACID InnoDB y conexiones operativas (smartcoffee_udc)
 * e históricas de solo lectura (smartcoffee_historico).
 */
class GestorConexionesDB
{
    public function conexionOperativa(): ConnectionInterface
    {
        return DB::connection('mysql');
    }

    public function conexionHistorica(): ConnectionInterface
    {
        return DB::connection('historico');
    }

    /**
     * Ejecuta un bloque en transacción atómica InnoDB con reintento ante deadlock.
     */
    public function transaccionACID(callable $operacion, int $intentos = 3): mixed
    {
        return $this->conexionOperativa()->transaction($operacion, $intentos);
    }

    public function verificarSalud(): bool
    {
        try {
            $this->conexionOperativa()->select('SELECT 1');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}

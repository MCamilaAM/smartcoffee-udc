<?php

namespace App\Repositories;

use App\Services\Contracts\IAccesoDatos;

/**
 * FachadaRepositoriosDAO (Capa 4: persistencia.fachada).
 * Punto único de entrada para todas las operaciones de persistencia de SmartCoffee UDC.
 */
class FachadaRepositoriosDAO implements IAccesoDatos
{
    public function __construct(
        private readonly PersonaPersonalDAO $personaPersonalDAO,
        private readonly MenuCatalogoDAO $menuCatalogoDAO,
        private readonly ReservaTransaccionDAO $reservaTransaccionDAO,
        private readonly AuditoriaNotifDAO $auditoriaNotifDAO,
        private readonly GestorConexionesDB $gestorConexionesDB,
    ) {}

    public function personaPersonal(): PersonaPersonalDAO
    {
        return $this->personaPersonalDAO;
    }

    public function menuCatalogo(): MenuCatalogoDAO
    {
        return $this->menuCatalogoDAO;
    }

    public function reservaTransaccion(): ReservaTransaccionDAO
    {
        return $this->reservaTransaccionDAO;
    }

    public function auditoriaNotif(): AuditoriaNotifDAO
    {
        return $this->auditoriaNotifDAO;
    }

    public function gestorConexiones(): GestorConexionesDB
    {
        return $this->gestorConexionesDB;
    }

    public function ejecutarEnTransaccion(callable $callback): mixed
    {
        return $this->gestorConexionesDB->transaccionACID($callback);
    }
}

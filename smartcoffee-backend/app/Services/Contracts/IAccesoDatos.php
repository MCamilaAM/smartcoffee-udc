<?php

namespace App\Services\Contracts;

use App\Repositories\AuditoriaNotifDAO;
use App\Repositories\GestorConexionesDB;
use App\Repositories\MenuCatalogoDAO;
use App\Repositories\PersonaPersonalDAO;
use App\Repositories\ReservaTransaccionDAO;

/**
 * Interfaz IAccesoDatos (Capa 4: Persistencia — Arq. Soft v1.2, Sección 8.1).
 * Desacopla la capa de Lógica de Negocio (Nivel 3A y 3B) de los repositorios DAO concretos.
 */
interface IAccesoDatos
{
    public function personaPersonal(): PersonaPersonalDAO;
    public function menuCatalogo(): MenuCatalogoDAO;
    public function reservaTransaccion(): ReservaTransaccionDAO;
    public function auditoriaNotif(): AuditoriaNotifDAO;
    public function gestorConexiones(): GestorConexionesDB;
    public function ejecutarEnTransaccion(callable $callback): mixed;
}

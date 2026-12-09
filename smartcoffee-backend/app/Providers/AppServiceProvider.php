<?php

namespace App\Providers;

use App\Repositories\FachadaRepositoriosDAO;
use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IAuditoria;
use App\Services\Contracts\IComprobanteQR;
use App\Services\Contracts\INotificaciones;
use App\Services\Contracts\IPagosReembolsos;
use App\Services\Contracts\IPasarelaPagos;
use App\Services\Contracts\IServicioCorreo;
use App\Services\Contracts\IServicioEntrega;
use App\Services\Contracts\IServicioIdentidad;
use App\Services\Contracts\IServicioMenu;
use App\Services\Contracts\IServicioReservas;
use App\Services\Contracts\ITiempoRealWSS;
use App\Services\Especializados\ServicioAuditoriaArchivado;
use App\Services\Especializados\ServicioComprobantesQR;
use App\Services\Especializados\ServicioNotificaciones;
use App\Services\Especializados\ServicioPagosReembolsos;
use App\Services\Especializados\ServicioTiempoRealWS;
use App\Services\Externos\PasarelaEntidadFinanciera;
use App\Services\Externos\ServidorCorreoSMTP;
use App\Services\Orquestadores\ServicioIdentidadAcceso;
use App\Services\Orquestadores\ServicioMenuParametros;
use App\Services\Orquestadores\ServicioOperacionEntrega;
use App\Services\Orquestadores\ServicioOrquestadorReservas;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Capa 4: Persistencia (IAccesoDatos)
        $this->app->singleton(IAccesoDatos::class, FachadaRepositoriosDAO::class);

        // Servicios Externos Integrados (Adaptadores aislados)
        $this->app->singleton(IServicioCorreo::class, ServidorCorreoSMTP::class);
        $this->app->singleton(IPasarelaPagos::class, PasarelaEntidadFinanciera::class);

        // Capa 3 — Nivel 3B: Servicios Especializados y Adaptadores
        $this->app->singleton(ITiempoRealWSS::class, ServicioTiempoRealWS::class);
        $this->app->singleton(IComprobanteQR::class, ServicioComprobantesQR::class);
        $this->app->singleton(IAuditoria::class, ServicioAuditoriaArchivado::class);
        $this->app->singleton(INotificaciones::class, ServicioNotificaciones::class);
        $this->app->singleton(IPagosReembolsos::class, ServicioPagosReembolsos::class);

        // Capa 3 — Nivel 3A: Orquestadores de Proceso (CUN-01, CUN-02, CUN-03)
        $this->app->singleton(IServicioIdentidad::class, ServicioIdentidadAcceso::class);
        $this->app->singleton(IServicioMenu::class, ServicioMenuParametros::class);
        $this->app->singleton(IServicioReservas::class, ServicioOrquestadorReservas::class);
        $this->app->singleton(IServicioEntrega::class, ServicioOperacionEntrega::class);
    }

    public function boot(): void
    {
        //
    }
}

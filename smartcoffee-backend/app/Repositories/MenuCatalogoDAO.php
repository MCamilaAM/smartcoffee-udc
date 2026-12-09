<?php

namespace App\Repositories;

use App\Models\FranjaHoraria;
use App\Models\MenuDiario;
use App\Models\MenuPlato;
use App\Models\ParametroSistema;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\TarifaPlato;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * MenuCatalogoDAO (Capa 4: persistencia.dao).
 * Gestiona catálogo de platos, tarifas diferenciadas, menú diario, franjas horarias,
 * parámetros del sistema y control de concurrencia pesimista (SELECT ... FOR UPDATE).
 */
class MenuCatalogoDAO
{
    public function __construct(private readonly GestorConexionesDB $db) {}

    public function consultarParametrosSistema(): ?ParametroSistema
    {
        return ParametroSistema::orderByDesc('id_parametro')->first();
    }

    public function actualizarParametro(array $datos, int $idAdmin): ParametroSistema
    {
        $param = $this->consultarParametrosSistema();
        if (!$param) {
            return ParametroSistema::create([
                'hora_corte' => $datos['hora_corte'],
                'duracion_franja_min' => (int) $datos['duracion_franja_min'],
                'minutos_retencion' => (int) $datos['minutos_retencion'],
                'minutos_tolerancia' => (int) $datos['minutos_tolerancia'],
                'modo_contingencia_activo' => (bool) ($datos['modo_contingencia_activo'] ?? false),
                'id_admin_actualiza' => $idAdmin,
                'fecha_actualizacion' => now(),
            ]);
        }

        $param->fill([
            'hora_corte' => $datos['hora_corte'] ?? $param->hora_corte,
            'duracion_franja_min' => isset($datos['duracion_franja_min']) ? (int) $datos['duracion_franja_min'] : $param->duracion_franja_min,
            'minutos_retencion' => isset($datos['minutos_retencion']) ? (int) $datos['minutos_retencion'] : $param->minutos_retencion,
            'minutos_tolerancia' => isset($datos['minutos_tolerancia']) ? (int) $datos['minutos_tolerancia'] : $param->minutos_tolerancia,
            'modo_contingencia_activo' => array_key_exists('modo_contingencia_activo', $datos)
                ? (bool) $datos['modo_contingencia_activo']
                : $param->modo_contingencia_activo,
            'id_admin_actualiza' => $idAdmin,
            'fecha_actualizacion' => now(),
        ]);
        $param->save();

        // Sincronizar hora_corte en menú diario de hoy si existe
        MenuDiario::where('fecha', now()->toDateString())
            ->update(['hora_corte' => $param->hora_corte]);

        return $param->fresh();
    }

    public function buscarMenuPublicado(string $fecha): ?MenuDiario
    {
        return MenuDiario::with(['franjas', 'menuPlatos.plato.tarifas'])
            ->where('fecha', $fecha)
            ->where('estado_publicacion', true)
            ->first();
    }

    public function buscarMenuPorFecha(string $fecha): ?MenuDiario
    {
        return MenuDiario::with(['franjas', 'menuPlatos.plato.tarifas'])
            ->where('fecha', $fecha)
            ->first();
    }

    public function listarPlatosCatalogo(): Collection
    {
        return Plato::with('tarifas')->where('activo', true)->orderBy('categoria')->orderBy('id_plato')->get();
    }

    public function listarPlatosTarifasYFranjas(int $idMenu, string $tipoCliente): array
    {
        $menuPlatos = MenuPlato::with(['plato.tarifas'])
            ->where('id_menu', $idMenu)
            ->get()
            ->map(function (MenuPlato $mp) use ($tipoCliente) {
                $tarifa = $mp->plato->tarifas->firstWhere('tipo_cliente', $tipoCliente);
                $tarifasMapa = [];
                foreach ($mp->plato->tarifas as $t) {
                    $tarifasMapa[$t->tipo_cliente] = (float) $t->valor;
                }
                return [
                    'id_plato' => $mp->id_plato,
                    'nombre' => $mp->plato->nombre,
                    'descripcion' => $mp->plato->descripcion,
                    'categoria' => $mp->plato->categoria,
                    'es_especial' => $mp->plato->esEspecial(),
                    'tarifa' => $tarifa ? (float) $tarifa->valor : 0.0,
                    'tarifas' => $tarifasMapa,
                    'cupo_inicial' => $mp->cupo_inicial,
                    'cupo_disponible' => $mp->cupo_disponible,
                    'agotado' => $mp->cupo_disponible <= 0,
                ];
            })
            ->values()
            ->all();

        $franjas = FranjaHoraria::where('id_menu', $idMenu)
            ->orderBy('hora_inicio')
            ->get()
            ->map(fn (FranjaHoraria $f) => [
                'id_franja' => $f->id_franja,
                'hora_inicio' => $f->hora_inicio,
                'hora_fin' => $f->hora_fin,
                'etiqueta' => $f->etiqueta(),
                'cupo_maximo' => $f->cupo_maximo,
                'cupo_disponible' => $f->cupo_disponible,
                'agotada' => $f->cupo_disponible <= 0,
                'vigente' => $f->estaVigente(now()->format('H:i:s')),
            ])
            ->values()
            ->all();

        return [
            'platos' => $menuPlatos,
            'franjas' => $franjas,
        ];
    }

    public function tieneReservasRegistradasEnMenu(int $idMenu): bool
    {
        return Reserva::whereHas('franja', fn ($q) => $q->where('id_menu', $idMenu))->exists();
    }

    /**
     * Bloqueo pesimista (SELECT ... FOR UPDATE) sobre menu_plato y franja_horaria
     * dentro de una transacción ACID para prevenir sobreventa y cupos negativos (RDA-04, RNF-01).
     */
    public function reservarCupoConBloqueo(int $idMenu, int $idPlato, int $idFranja, string $tipoCliente): array
    {
        $menuPlato = DB::table('menu_plato')
            ->where('id_menu', $idMenu)
            ->where('id_plato', $idPlato)
            ->lockForUpdate()
            ->first();

        if (!$menuPlato) {
            return ['ok' => false, 'motivo' => 'El plato seleccionado no forma parte del menú publicado hoy.'];
        }

        if ((int) $menuPlato->cupo_disponible < 1) {
            return ['ok' => false, 'motivo' => 'El plato seleccionado se encuentra agotado (0 cupos disponibles).'];
        }

        $franja = DB::table('franja_horaria')
            ->where('id_franja', $idFranja)
            ->where('id_menu', $idMenu)
            ->lockForUpdate()
            ->first();

        if (!$franja) {
            return ['ok' => false, 'motivo' => 'La franja horaria seleccionada no pertenece al menú vigente.'];
        }

        if ((int) $franja->cupo_disponible < 1) {
            return ['ok' => false, 'motivo' => 'La franja horaria seleccionada no tiene cupos disponibles.'];
        }

        $tarifa = TarifaPlato::where('id_plato', $idPlato)
            ->where('tipo_cliente', $tipoCliente)
            ->first();

        if (!$tarifa) {
            return ['ok' => false, 'motivo' => 'No existe tarifa configurada para su perfil de cliente en este plato.'];
        }

        DB::table('menu_plato')
            ->where('id_menu', $idMenu)
            ->where('id_plato', $idPlato)
            ->decrement('cupo_disponible', 1);

        DB::table('franja_horaria')
            ->where('id_franja', $idFranja)
            ->decrement('cupo_disponible', 1);

        return [
            'ok' => true,
            'valor_tarifa' => (float) $tarifa->valor,
            'cupo_plato_restante' => (int) $menuPlato->cupo_disponible - 1,
            'cupo_franja_restante' => (int) $franja->cupo_disponible - 1,
        ];
    }

    /**
     * Libera 1 cupo bajo bloqueo pesimista (por pago rechazado o expiración de 10 min — CUS-04).
     */
    public function liberarCupoConBloqueo(int $idMenu, int $idPlato, int $idFranja): array
    {
        $menuPlato = DB::table('menu_plato')
            ->where('id_menu', $idMenu)
            ->where('id_plato', $idPlato)
            ->lockForUpdate()
            ->first();

        $nuevoCupoPlato = 0;
        if ($menuPlato && (int) $menuPlato->cupo_disponible < (int) $menuPlato->cupo_inicial) {
            DB::table('menu_plato')
                ->where('id_menu', $idMenu)
                ->where('id_plato', $idPlato)
                ->increment('cupo_disponible', 1);
            $nuevoCupoPlato = (int) $menuPlato->cupo_disponible + 1;
        } elseif ($menuPlato) {
            $nuevoCupoPlato = (int) $menuPlato->cupo_disponible;
        }

        $franja = DB::table('franja_horaria')
            ->where('id_franja', $idFranja)
            ->lockForUpdate()
            ->first();

        $nuevoCupoFranja = 0;
        if ($franja && (int) $franja->cupo_disponible < (int) $franja->cupo_maximo) {
            DB::table('franja_horaria')
                ->where('id_franja', $idFranja)
                ->increment('cupo_disponible', 1);
            $nuevoCupoFranja = (int) $franja->cupo_disponible + 1;
        } elseif ($franja) {
            $nuevoCupoFranja = (int) $franja->cupo_disponible;
        }

        return [
            'cupo_plato_restante' => $nuevoCupoPlato,
            'cupo_franja_restante' => $nuevoCupoFranja,
        ];
    }

    /**
     * Persiste y publica el menú diario, sus platos, tarifas por perfil y franjas (CUS-11).
     */
    public function guardarYPublicarMenu(array $datos, int $idAdmin): MenuDiario
    {
        return $this->db->transaccionACID(function () use ($datos, $idAdmin) {
            $fecha = $datos['fecha'];
            $menuExistente = MenuDiario::where('fecha', $fecha)->first();

            if ($menuExistente) {
                if ($this->tieneReservasRegistradasEnMenu($menuExistente->id_menu)) {
                    throw new \RuntimeException('No se puede reemplazar la estructura del menú porque ya existen reservas registradas para esta fecha.');
                }
                MenuPlato::where('id_menu', $menuExistente->id_menu)->delete();
                FranjaHoraria::where('id_menu', $menuExistente->id_menu)->delete();
                $menuExistente->update([
                    'estado_publicacion' => true,
                    'hora_corte' => $datos['hora_corte'],
                    'cupo_total_diario' => (int) $datos['cupo_total_diario'],
                    'id_admin_publica' => $idAdmin,
                ]);
                $menu = $menuExistente;
            } else {
                $menu = MenuDiario::create([
                    'fecha' => $fecha,
                    'estado_publicacion' => true,
                    'hora_corte' => $datos['hora_corte'],
                    'cupo_total_diario' => (int) $datos['cupo_total_diario'],
                    'id_admin_publica' => $idAdmin,
                ]);
            }

            foreach ($datos['platos'] as $platoData) {
                if (!empty($platoData['id_plato'])) {
                    $plato = Plato::findOrFail($platoData['id_plato']);
                    $plato->update([
                        'nombre' => trim($platoData['nombre']),
                        'descripcion' => $platoData['descripcion'] ?? $plato->descripcion,
                        'categoria' => $platoData['categoria'],
                        'activo' => true,
                    ]);
                } else {
                    $plato = Plato::create([
                        'nombre' => trim($platoData['nombre']),
                        'descripcion' => $platoData['descripcion'] ?? null,
                        'categoria' => $platoData['categoria'],
                        'activo' => true,
                    ]);
                }

                foreach ($platoData['tarifas'] as $tipoCliente => $valor) {
                    TarifaPlato::updateOrCreate(
                        ['id_plato' => $plato->id_plato, 'tipo_cliente' => $tipoCliente],
                        ['valor' => (float) $valor]
                    );
                }

                $cupo = (int) $platoData['cupo_inicial'];
                MenuPlato::create([
                    'id_menu' => $menu->id_menu,
                    'id_plato' => $plato->id_plato,
                    'cupo_inicial' => $cupo,
                    'cupo_disponible' => $cupo,
                    'raciones_liberadas_caja' => 0,
                ]);
            }

            foreach ($datos['franjas'] as $franjaData) {
                $cupoMax = (int) $franjaData['cupo_maximo'];
                FranjaHoraria::create([
                    'id_menu' => $menu->id_menu,
                    'hora_inicio' => $franjaData['hora_inicio'],
                    'hora_fin' => $franjaData['hora_fin'],
                    'cupo_maximo' => $cupoMax,
                    'cupo_disponible' => $cupoMax,
                ]);
            }

            return $menu->fresh(['franjas', 'menuPlatos.plato.tarifas']);
        });
    }
}

<?php

namespace App\Services\Orquestadores;

use App\Models\Cliente;
use App\Models\FranjaHoraria;
use App\Models\Plato;
use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IAuditoria;
use App\Services\Contracts\IServicioMenu;
use App\Services\Contracts\ITiempoRealWSS;
use Illuminate\Validation\ValidationException;

/**
 * Nivel 3A: ServicioMenuParametros (CUS-02 y CUS-11 — RF-02, RF-03, RNF-09, RDA-04).
 */
class ServicioMenuParametros implements IServicioMenu
{
    public function __construct(
        private readonly IAccesoDatos $datos,
        private readonly ITiempoRealWSS $ws,
        private readonly IAuditoria $auditoria,
    ) {}

    /**
     * CUS-02: Consultar Menú Diario y Disponibilidad en Tiempo Real según el perfil del cliente.
     */
    public function obtenerMenuVigente(int $idCliente, ?string $fecha = null): array
    {
        $fechaConsulta = $fecha ?: now()->toDateString();
        $horaActual = now()->format('H:i:s');

        $persona = $this->datos->personaPersonal()->buscarPorId($idCliente);
        $tipoCliente = $persona?->cliente?->tipo_cliente ?? 'ESTUDIANTE';

        $parametros = $this->datos->menuCatalogo()->consultarParametrosSistema();
        if ($parametros && $parametros->modo_contingencia_activo) {
            return [
                'disponible' => false,
                'motivo' => 'MODO_CONTINGENCIA',
                'mensaje' => 'El servicio en línea se encuentra temporalmente en modo de contingencia. La atención continúa de forma presencial en caja.',
                'fecha' => $fechaConsulta,
                'hora_servidor' => $horaActual,
                'tipo_cliente' => $tipoCliente,
            ];
        }

        $menu = $this->datos->menuCatalogo()->buscarMenuPublicado($fechaConsulta);
        if (!$menu) {
            return [
                'disponible' => false,
                'motivo' => 'MENU_NO_PUBLICADO',
                'mensaje' => 'El menú diario para hoy todavía no ha sido publicado por la administración. Por favor intente más tarde.',
                'fecha' => $fechaConsulta,
                'hora_servidor' => $horaActual,
                'tipo_cliente' => $tipoCliente,
            ];
        }

        $catalogo = $this->datos->menuCatalogo()->listarPlatosTarifasYFranjas($menu->id_menu, $tipoCliente);
        $enHorarioReserva = $menu->estaEnHorarioReserva($horaActual);
        $yaTieneReservaHoy = $persona?->cliente
            ? $this->datos->reservaTransaccion()->tieneReservaActivaEnMenu($persona->id_persona, $menu->id_menu)
            : false;

        return [
            'disponible' => true,
            'id_menu' => $menu->id_menu,
            'fecha' => $menu->fecha->format('Y-m-d'),
            'hora_servidor' => $horaActual,
            'hora_servidor_etiqueta' => FranjaHoraria::formatearHora12($horaActual),
            'hora_corte' => $menu->hora_corte,
            'hora_corte_etiqueta' => FranjaHoraria::formatearHora12($menu->hora_corte),
            'cupo_total_diario' => $menu->cupo_total_diario,
            'cupo_restante_total' => $menu->obtenerCupoRestante(),
            'habilitado_reserva' => $enHorarioReserva,
            'aviso_corte' => $enHorarioReserva
                ? null
                : 'Se ha superado la hora de corte (' . FranjaHoraria::formatearHora12($menu->hora_corte) . '). El menú se muestra únicamente con fines informativos.',
            'ya_tiene_reserva_hoy' => $yaTieneReservaHoy,
            'tipo_cliente' => $tipoCliente,
            'minutos_retencion' => $parametros?->minutos_retencion ?? 10,
            'platos' => $catalogo['platos'],
            'franjas' => $catalogo['franjas'],
        ];
    }

    /**
     * CUS-11 (Paso 2 y Flujo Alt 1a): Carga parámetros operativos vigentes, catálogo y borrador/menú del día.
     */
    public function obtenerConfiguracionBase(?string $fecha = null): array
    {
        $fechaObj = $fecha ?: now()->toDateString();
        $parametros = $this->datos->menuCatalogo()->consultarParametrosSistema();
        $menu = $this->datos->menuCatalogo()->buscarMenuPorFecha($fechaObj);
        $catalogoPlatos = $this->datos->menuCatalogo()->listarPlatosCatalogo();

        $tieneReservas = $menu
            ? $this->datos->menuCatalogo()->tieneReservasRegistradasEnMenu($menu->id_menu)
            : false;

        $platosCatalogoFormateados = $catalogoPlatos->map(function (Plato $plato) {
            $tarifas = [];
            foreach ($plato->tarifas as $t) {
                $tarifas[$t->tipo_cliente] = (float) $t->valor;
            }
            return [
                'id_plato' => $plato->id_plato,
                'nombre' => $plato->nombre,
                'descripcion' => $plato->descripcion,
                'categoria' => $plato->categoria,
                'tarifas' => $tarifas,
            ];
        })->values()->all();

        $menuFormateado = null;
        if ($menu) {
            $catalogo = $this->datos->menuCatalogo()->listarPlatosTarifasYFranjas($menu->id_menu, 'ESTUDIANTE');
            $menuFormateado = [
                'id_menu' => $menu->id_menu,
                'fecha' => $menu->fecha->format('Y-m-d'),
                'estado_publicacion' => (bool) $menu->estado_publicacion,
                'hora_corte' => $menu->hora_corte,
                'cupo_total_diario' => $menu->cupo_total_diario,
                'cupo_restante_total' => $menu->obtenerCupoRestante(),
                'tiene_reservas' => $tieneReservas,
                'platos' => $catalogo['platos'],
                'franjas' => $catalogo['franjas'],
            ];
        }

        return [
            'fecha' => $fechaObj,
            'hora_servidor' => now()->format('H:i:s'),
            'hora_servidor_etiqueta' => FranjaHoraria::formatearHora12(now()->format('H:i:s')),
            'parametros' => $parametros ? [
                'id_parametro' => $parametros->id_parametro,
                'hora_corte' => $parametros->hora_corte,
                'hora_corte_etiqueta' => FranjaHoraria::formatearHora12($parametros->hora_corte),
                'duracion_franja_min' => $parametros->duracion_franja_min,
                'minutos_retencion' => $parametros->minutos_retencion,
                'minutos_tolerancia' => $parametros->minutos_tolerancia,
                'modo_contingencia_activo' => (bool) $parametros->modo_contingencia_activo,
                'fecha_actualizacion' => $parametros->fecha_actualizacion?->format('Y-m-d H:i:s'),
            ] : null,
            'menu' => $menuFormateado,
            'catalogo_platos' => $platosCatalogoFormateados,
        ];
    }

    /**
     * CUS-11: Valida consistencia (RDA-04), actualiza parámetros si aplica (RNF-09) y publica menú diario.
     */
    public function validarYPublicarMenu(array $datos, int $idAdmin): array
    {
        $errores = $this->validarConsistencia($datos);
        if (!empty($errores)) {
            throw ValidationException::withMessages($errores);
        }

        // Flujo Alt 5a (RNF-09): Ajuste de parámetros operativos sin tocar código
        $parametrosActuales = $this->datos->menuCatalogo()->consultarParametrosSistema();
        $horaCorte = $this->normalizarHora((string) ($datos['hora_corte'] ?? $parametrosActuales?->hora_corte ?? '11:00:00'));

        if (!empty($datos['parametros']) && is_array($datos['parametros'])) {
            $p = $datos['parametros'];
            $horaCorteParam = isset($p['hora_corte']) ? $this->normalizarHora((string) $p['hora_corte']) : $horaCorte;
            $this->datos->menuCatalogo()->actualizarParametro([
                'hora_corte' => $horaCorteParam,
                'duracion_franja_min' => $p['duracion_franja_min'] ?? $parametrosActuales?->duracion_franja_min ?? 30,
                'minutos_retencion' => $p['minutos_retencion'] ?? $parametrosActuales?->minutos_retencion ?? 10,
                'minutos_tolerancia' => $p['minutos_tolerancia'] ?? $parametrosActuales?->minutos_tolerancia ?? 15,
            ], $idAdmin);
            $horaCorte = $horaCorteParam;
        }

        $franjasNormalizadas = array_map(fn ($f) => [
            'hora_inicio' => $this->normalizarHora((string) $f['hora_inicio']),
            'hora_fin' => $this->normalizarHora((string) $f['hora_fin']),
            'cupo_maximo' => (int) $f['cupo_maximo'],
        ], $datos['franjas']);

        $menu = $this->datos->menuCatalogo()->guardarYPublicarMenu([
            'fecha' => $datos['fecha'] ?? now()->toDateString(),
            'hora_corte' => $horaCorte,
            'cupo_total_diario' => (int) $datos['cupo_total_diario'],
            'platos' => $datos['platos'],
            'franjas' => $franjasNormalizadas,
        ], $idAdmin);

        $this->auditoria->guardarEvento('MENU_PUBLICADO', $idAdmin, [
            'id_menu' => $menu->id_menu,
            'fecha' => $menu->fecha->format('Y-m-d'),
            'hora_corte' => $menu->hora_corte,
            'cupo_total_diario' => $menu->cupo_total_diario,
            'cantidad_platos' => count($datos['platos']),
            'cantidad_franjas' => count($franjasNormalizadas),
        ]);

        // Notificar en tiempo real a clientes y paneles operativos (CUS-11 Paso 23)
        $this->ws->notificarMenuPublicado($menu->id_menu, $menu->fecha->format('Y-m-d'));

        return [
            'mensaje' => 'Menú diario publicado exitosamente. Las reservas han quedado habilitadas para la jornada.',
            'configuracion' => $this->obtenerConfiguracionBase($menu->fecha->format('Y-m-d')),
        ];
    }

    public function actualizarParametrosOperativos(array $datos, int $idAdmin): array
    {
        $errores = [];
        if (isset($datos['duracion_franja_min']) && (int) $datos['duracion_franja_min'] <= 0) {
            $errores['duracion_franja_min'] = ['La duración de la franja debe ser mayor a 0 minutos.'];
        }
        if (isset($datos['minutos_retencion']) && (int) $datos['minutos_retencion'] <= 0) {
            $errores['minutos_retencion'] = ['El tiempo de retención de pago debe ser mayor a 0 minutos.'];
        }
        if (isset($datos['minutos_tolerancia']) && (int) $datos['minutos_tolerancia'] < 0) {
            $errores['minutos_tolerancia'] = ['El tiempo de tolerancia no puede ser negativo.'];
        }
        if (!empty($errores)) {
            throw ValidationException::withMessages($errores);
        }

        if (isset($datos['hora_corte'])) {
            $datos['hora_corte'] = $this->normalizarHora((string) $datos['hora_corte']);
        }

        $param = $this->datos->menuCatalogo()->actualizarParametro($datos, $idAdmin);

        $this->auditoria->guardarEvento('PARAMETROS_ACTUALIZADOS', $idAdmin, [
            'hora_corte' => $param->hora_corte,
            'duracion_franja_min' => $param->duracion_franja_min,
            'minutos_retencion' => $param->minutos_retencion,
            'minutos_tolerancia' => $param->minutos_tolerancia,
        ]);

        return [
            'mensaje' => 'Parámetros operativos actualizados correctamente sin modificar código (RNF-09).',
            'parametros' => [
                'id_parametro' => $param->id_parametro,
                'hora_corte' => $param->hora_corte,
                'duracion_franja_min' => $param->duracion_franja_min,
                'minutos_retencion' => $param->minutos_retencion,
                'minutos_tolerancia' => $param->minutos_tolerancia,
                'modo_contingencia_activo' => (bool) $param->modo_contingencia_activo,
                'fecha_actualizacion' => $param->fecha_actualizacion?->format('Y-m-d H:i:s'),
            ],
        ];
    }

    /**
     * CUS-11 Paso 7 / Excepción 7 (RDA-04): Valida completitud de tarifas, cupos > 0 y coherencia de sumas.
     */
    private function validarConsistencia(array $datos): array
    {
        $errores = [];
        $cupoTotal = (int) ($datos['cupo_total_diario'] ?? 0);

        if ($cupoTotal <= 0) {
            $errores['cupo_total_diario'] = ['El cupo diario total debe ser mayor a 0 (RDA-04).'];
        }

        $platos = $datos['platos'] ?? [];
        if (!is_array($platos) || count($platos) === 0) {
            $errores['platos'] = ['Debe registrar al menos un plato en el menú del día.'];
        } else {
            $sumaPlatos = 0;
            foreach ($platos as $i => $p) {
                if (empty(trim((string) ($p['nombre'] ?? '')))) {
                    $errores["platos.{$i}.nombre"] = ['El nombre del plato es obligatorio.'];
                }
                if (!in_array($p['categoria'] ?? '', Plato::CATEGORIAS, true)) {
                    $errores["platos.{$i}.categoria"] = ['La categoría debe ser BUFFET (Almuerzo Común) o PEDIDO_ESPECIAL.'];
                }
                $cupoPlato = (int) ($p['cupo_inicial'] ?? 0);
                if ($cupoPlato <= 0) {
                    $errores["platos.{$i}.cupo_inicial"] = ['El cupo del plato debe ser un entero positivo (RDA-04).'];
                }
                $sumaPlatos += $cupoPlato;

                $tarifas = $p['tarifas'] ?? [];
                foreach (Cliente::TIPOS as $tipo) {
                    if (!isset($tarifas[$tipo]) || (float) $tarifas[$tipo] <= 0) {
                        $errores["platos.{$i}.tarifas.{$tipo}"] = ["Debe definir una tarifa positiva (> 0) para {$tipo}."];
                    }
                }
            }
            if ($cupoTotal > 0 && $sumaPlatos !== $cupoTotal) {
                $errores['cupo_total_diario'][] = "Inconsistencia de cupos: la suma de cupos por plato ({$sumaPlatos}) debe coincidir con el cupo diario total ({$cupoTotal}).";
            }
        }

        $franjas = $datos['franjas'] ?? [];
        if (!is_array($franjas) || count($franjas) === 0) {
            $errores['franjas'] = ['Debe configurar al menos una franja horaria de recogida.'];
        } else {
            $sumaFranjas = 0;
            foreach ($franjas as $j => $f) {
                $ini = $this->normalizarHora((string) ($f['hora_inicio'] ?? ''));
                $fin = $this->normalizarHora((string) ($f['hora_fin'] ?? ''));
                if ($ini === '' || $fin === '' || strcmp($ini, $fin) >= 0) {
                    $errores["franjas.{$j}.horario"] = ['La hora de inicio debe ser anterior a la hora de fin de la franja.'];
                }
                $cupoFranja = (int) ($f['cupo_maximo'] ?? 0);
                if ($cupoFranja <= 0) {
                    $errores["franjas.{$j}.cupo_maximo"] = ['El cupo de la franja debe ser mayor a 0 (RDA-04).'];
                }
                $sumaFranjas += $cupoFranja;
            }
            if ($cupoTotal > 0 && $sumaFranjas !== $cupoTotal) {
                $errores['franjas'][] = "Inconsistencia de cupos: la suma de cupos por franja ({$sumaFranjas}) debe coincidir con el cupo diario total ({$cupoTotal}).";
            }
        }

        return $errores;
    }

    private function normalizarHora(string $hora): string
    {
        $h = trim($hora);
        if (preg_match('/^\d{2}:\d{2}$/', $h)) {
            return $h . ':00';
        }
        return $h;
    }
}

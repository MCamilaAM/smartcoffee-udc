<?php

namespace App\Http\Controllers;

use App\Services\Contracts\IServicioMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Capa 2: MenuController (CUS-02 y CUS-11).
 * Delega exclusivamente en IServicioMenu (Nivel 3A).
 */
class MenuController extends Controller
{
    public function __construct(private readonly IServicioMenu $servicioMenu) {}

    public function consultarMenuDisponible(Request $request): JsonResponse
    {
        $idCliente = (int) $request->attributes->get('auth_id_persona');
        $fecha = $request->query('fecha');

        $datos = $this->servicioMenu->obtenerMenuVigente($idCliente, $fecha ? (string) $fecha : null);
        return response()->json($datos);
    }

    public function cargarParametrosVigentes(Request $request): JsonResponse
    {
        $fecha = $request->query('fecha');
        $config = $this->servicioMenu->obtenerConfiguracionBase($fecha ? (string) $fecha : null);
        return response()->json($config);
    }

    public function publicarMenuDiario(Request $request): JsonResponse
    {
        $idAdmin = (int) $request->attributes->get('auth_id_persona');

        try {
            $resultado = $this->servicioMenu->validarYPublicarMenu($request->all(), $idAdmin);
            return response()->json($resultado, 200);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => true,
                'mensaje' => 'Existen datos incompletos o inconsistencias en los cupos/tarifas.',
                'errores' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 409);
        }
    }

    public function actualizarParametros(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'hora_corte' => 'sometimes|string',
            'duracion_franja_min' => 'sometimes|integer|min:5|max:240',
            'minutos_retencion' => 'sometimes|integer|min:1|max:60',
            'minutos_tolerancia' => 'sometimes|integer|min:0|max:60',
        ]);

        $idAdmin = (int) $request->attributes->get('auth_id_persona');
        try {
            $resultado = $this->servicioMenu->actualizarParametrosOperativos($datos, $idAdmin);
            return response()->json($resultado);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 422);
        }
    }
}

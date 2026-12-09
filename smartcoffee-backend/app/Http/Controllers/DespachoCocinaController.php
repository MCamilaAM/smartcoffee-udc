<?php

namespace App\Http\Controllers;

use App\Services\Contracts\IServicioEntrega;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Capa 2: DespachoCocinaController (CUS-07, CUS-08 y CUS-10).
 * Delega exclusivamente en IServicioEntrega (Nivel 3A).
 */
class DespachoCocinaController extends Controller
{
    public function __construct(private readonly IServicioEntrega $servicioEntrega) {}

    public function validarComprobante(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => 'required|string|min:3|max:128',
        ], [
            'codigo.required' => 'Debe escanear el código QR o ingresar el código manual de respaldo.',
        ]);

        $idDespachador = (int) $request->attributes->get('auth_id_persona');
        $resultado = $this->servicioEntrega->verificarComprobanteParaEntrega($datos['codigo'], $idDespachador);

        return response()
            ->json($resultado, 200)
            ->header('X-Tiempo-Validacion-Ms', (string) ($resultado['tiempo_ms'] ?? 0));
    }

    public function registrarEntregaAlmuerzo(Request $request, int $idReserva): JsonResponse
    {
        $datos = $request->validate([
            'observacion_cambio' => 'nullable|string|max:255',
        ]);

        $idDespachador = (int) $request->attributes->get('auth_id_persona');
        try {
            $resultado = $this->servicioEntrega->ejecutarEntrega(
                $idReserva,
                $idDespachador,
                $datos['observacion_cambio'] ?? null
            );
            return response()->json($resultado, 200);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 409);
        }
    }

    public function consultarEspeciales(Request $request): JsonResponse
    {
        $fecha = $request->query('fecha');
        return response()->json($this->servicioEntrega->obtenerOrdenesCocina($fecha ? (string) $fecha : null));
    }

    public function consultarAlistamiento(Request $request): JsonResponse
    {
        $fecha = $request->query('fecha');
        $idFranja = $request->query('id_franja');
        return response()->json($this->servicioEntrega->obtenerAlistamientoPorFranja(
            $fecha ? (string) $fecha : null,
            $idFranja ? (int) $idFranja : null
        ));
    }

    public function cambiarEstadoPreparacion(Request $request, int $idReserva): JsonResponse
    {
        $datos = $request->validate([
            'estado_preparacion' => 'required|in:PENDIENTE,EN_PREPARACION,LISTO',
        ]);

        $idCocina = (int) $request->attributes->get('auth_id_persona');
        try {
            $resultado = $this->servicioEntrega->actualizarEstadoPreparacion(
                $idReserva,
                $datos['estado_preparacion'],
                $idCocina
            );
            return response()->json($resultado, 200);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 422);
        }
    }
}

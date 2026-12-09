<?php

namespace App\Http\Controllers;

use App\Services\Contracts\IServicioReservas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Capa 2: ReservaPagoController (CUS-03, CUS-04 y CUS-05).
 * Delega exclusivamente en IServicioReservas (Nivel 3A).
 */
class ReservaPagoController extends Controller
{
    public function __construct(private readonly IServicioReservas $servicioReservas) {}

    public function solicitarReserva(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'id_plato' => 'required|integer|min:1',
            'id_franja' => 'required|integer|min:1',
        ]);

        $idCliente = (int) $request->attributes->get('auth_id_persona');

        try {
            $resultado = $this->servicioReservas->crearReservaPendiente(
                $idCliente,
                (int) $datos['id_plato'],
                (int) $datos['id_franja']
            );
            return response()->json($resultado, 201);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 409);
        }
    }

    public function reservaActiva(Request $request): JsonResponse
    {
        $idCliente = (int) $request->attributes->get('auth_id_persona');
        $reserva = $this->servicioReservas->obtenerReservaActivaCliente($idCliente);
        $historial = $this->servicioReservas->listarHistorialCliente($idCliente);

        return response()->json([
            'reserva_actual' => $reserva,
            'historial' => $historial,
        ]);
    }

    public function procesarPagoEnLinea(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'id_reserva' => 'required|integer|min:1',
            'metodo_pago_local' => 'required|string|max:40',
        ]);

        $idCliente = (int) $request->attributes->get('auth_id_persona');

        try {
            $resultado = $this->servicioReservas->ejecutarCobroDigital(
                $idCliente,
                (int) $datos['id_reserva'],
                $datos['metodo_pago_local']
            );
            return response()->json($resultado, 200);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 422);
        }
    }

    public function detallePasarela(string $referencia): JsonResponse
    {
        try {
            return response()->json($this->servicioReservas->obtenerDetallePasarela($referencia));
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 404);
        }
    }

    /**
     * Endpoint de recepción asíncrona vía webhook firmado de la Entidad Financiera (IC-03, CUS-04).
     */
    public function recibirWebhookPago(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'referencia_unica' => 'required|string|max:64',
            'estado_pago' => 'required|in:APROBADO,RECHAZADO',
            'firma' => 'required|string|max:128',
        ]);

        try {
            $resultado = $this->servicioReservas->procesarWebhookPago(
                $datos['referencia_unica'],
                $datos['estado_pago'],
                $datos['firma']
            );
            return response()->json($resultado, 200);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 400);
        }
    }

    public function consultarComprobante(Request $request, int $idReserva): JsonResponse
    {
        $idCliente = (int) $request->attributes->get('auth_id_persona');
        try {
            $comprobante = $this->servicioReservas->obtenerComprobanteReserva($idCliente, $idReserva);
            return response()->json(['comprobante' => $comprobante]);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 404);
        }
    }
}

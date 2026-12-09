<?php

namespace App\Http\Controllers;

use App\Services\Contracts\IServicioIdentidad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Capa 2: AuthController (CUS-01 Parte A y Parte B).
 * Delega exclusivamente en IServicioIdentidad (Nivel 3A).
 */
class AuthController extends Controller
{
    public function __construct(private readonly IServicioIdentidad $servicioIdentidad) {}

    public function registrarCliente(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => 'required|string|min:3|max:120',
            'correo' => 'required|email|max:150',
            'clave' => 'required|string|min:6|max:100',
            'tipo_cliente' => 'required|in:ESTUDIANTE,DOCENTE,ADMINISTRATIVO,VISITANTE',
            'codigo_estudiantil' => 'nullable|string|max:30',
            'cedula' => 'nullable|string|max:20',
            'aceptacion_habeas_data' => 'required|boolean',
            'fcm_token' => 'nullable|string|max:255',
        ], [
            'nombre.required' => 'El nombre completo es obligatorio.',
            'correo.required' => 'El correo electrónico es obligatorio.',
            'correo.email' => 'Debe ingresar una dirección de correo electrónico válida.',
            'clave.required' => 'La contraseña es obligatoria.',
            'clave.min' => 'La contraseña debe tener al menos 6 caracteres.',
            'tipo_cliente.required' => 'Debe seleccionar su tipo de usuario.',
            'aceptacion_habeas_data.required' => 'Debe aceptar el aviso de privacidad (Ley 1581 de 2012).',
        ]);

        try {
            $resultado = $this->servicioIdentidad->procesarAutorregistroCliente($datos);
            return response()->json($resultado, 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 422);
        }
    }

    public function verificarCorreo(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'correo' => 'required|email',
            'codigo_verificacion' => 'required|string|min:4|max:12',
        ]);

        try {
            $resultado = $this->servicioIdentidad->activarCuentaCliente($datos['correo'], $datos['codigo_verificacion']);
            return response()->json($resultado, 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 422);
        }
    }

    public function reenviarVerificacion(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'correo' => 'required|email',
        ]);

        try {
            $resultado = $this->servicioIdentidad->reenviarCodigoVerificacion($datos['correo']);
            return response()->json($resultado, 200);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 422);
        }
    }

    public function iniciarSesion(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'correo' => 'required|email',
            'clave' => 'required|string',
        ], [
            'correo.required' => 'Ingrese su correo electrónico.',
            'clave.required' => 'Ingrese su contraseña.',
        ]);

        try {
            $resultado = $this->servicioIdentidad->autenticar($datos['correo'], $datos['clave']);
            if (!empty($resultado['error'])) {
                return response()->json($resultado, 403);
            }
            return response()->json($resultado, 200);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => true,
                'mensaje' => collect($e->errors())->flatten()->first() ?? 'Credenciales incorrectas.',
                'errores' => $e->errors(),
            ], 401);
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 400);
        }
    }

    public function perfil(Request $request): JsonResponse
    {
        $idPersona = (int) $request->attributes->get('auth_id_persona');
        return response()->json([
            'usuario' => $this->servicioIdentidad->obtenerPerfilActual($idPersona),
        ]);
    }

    public function listarPersonal(): JsonResponse
    {
        return response()->json([
            'personal' => $this->servicioIdentidad->listarPersonal(),
        ]);
    }

    public function gestionarPersonal(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => 'required|string|min:3|max:120',
            'correo' => 'required|email|max:150',
            'clave' => 'required|string|min:6|max:100',
            'rol_interno' => 'required|in:ADMINISTRADOR_GENERAL,CAJERO,DESPACHADOR,PERSONAL_COCINA',
            'turno' => 'nullable|string|max:30',
            'punto_asignado' => 'nullable|string|max:60',
        ]);

        $idAdmin = (int) $request->attributes->get('auth_id_persona');
        $resultado = $this->servicioIdentidad->aprovisionarCuentaPersonal($datos, $idAdmin);

        return response()->json($resultado, 201);
    }

    public function actualizarPersonal(Request $request, int $idPersona): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => 'sometimes|string|min:3|max:120',
            'clave' => 'nullable|string|min:6|max:100',
            'rol_interno' => 'sometimes|in:ADMINISTRADOR_GENERAL,CAJERO,DESPACHADOR,PERSONAL_COCINA',
            'activo' => 'sometimes|boolean',
            'turno' => 'nullable|string|max:30',
            'punto_asignado' => 'nullable|string|max:60',
        ]);

        $idAdmin = (int) $request->attributes->get('auth_id_persona');
        try {
            $resultado = $this->servicioIdentidad->actualizarCuentaPersonal($idPersona, $datos, $idAdmin);
            return response()->json($resultado);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['error' => true, 'mensaje' => $e->getMessage()], 404);
        }
    }

    public function buzonCorreosSandbox(Request $request): JsonResponse
    {
        $correo = $request->query('correo');
        return response()->json([
            'sandbox_activo' => (bool) config('smartcoffee.mail_sandbox', true),
            'correos' => $this->servicioIdentidad->consultarBuzonCorreos($correo ? (string) $correo : null),
        ]);
    }

    public function auditoriaReciente(Request $request): JsonResponse
    {
        $limite = min(100, max(10, (int) $request->query('limite', 50)));
        return response()->json([
            'eventos' => $this->servicioIdentidad->consultarAuditoriaReciente($limite),
        ]);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Capa 2: ControlAccesoRBAC (ISeguridadRBAC — RNF-04, IC-01).
 * Centraliza la emisión y validación de tokens JWT (HS256) y el control de acceso
 * basado en los 5 roles del sistema (CLIENTE, ADMINISTRADOR_GENERAL, DESPACHADOR, PERSONAL_COCINA, CAJERO).
 */
class ControlAccesoRBAC
{
    public static function generarTokenSesion(
        int $idPersona,
        string $rol,
        string $tipoPersona,
        ?string $tipoCliente = null
    ): string {
        $ahora = time();
        $ttlMin = (int) config('smartcoffee.jwt_ttl_min', 480);

        $payload = [
            'iss' => 'smartcoffee-udc-api',
            'sub' => $idPersona,
            'rol' => $rol,
            'tipo_persona' => $tipoPersona,
            'tipo_cliente' => $tipoCliente,
            'iat' => $ahora,
            'exp' => $ahora + ($ttlMin * 60),
        ];

        return JWT::encode($payload, (string) config('smartcoffee.jwt_secret'), 'HS256');
    }

    public static function decodificarToken(string $token): object
    {
        return JWT::decode($token, new Key((string) config('smartcoffee.jwt_secret'), 'HS256'));
    }

    /**
     * Middleware RBAC: valida token Bearer JWT y restringe según los roles declarados en la ruta.
     * Uso en rutas: ->middleware('rbac:ADMINISTRADOR_GENERAL') o ->middleware('rbac:DESPACHADOR,ADMINISTRADOR_GENERAL')
     */
    public function handle(Request $request, Closure $next, string ...$rolesPermitidos): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json([
                'error' => true,
                'mensaje' => 'Acceso no autorizado. Se requiere token JWT de sesión válido.',
            ], 401);
        }

        try {
            $claims = self::decodificarToken($token);
        } catch (\Throwable) {
            return response()->json([
                'error' => true,
                'mensaje' => 'Sesión expirada o token inválido. Por favor inicie sesión nuevamente.',
            ], 401);
        }

        $rolActual = (string) ($claims->rol ?? '');
        if (!empty($rolesPermitidos) && !in_array($rolActual, $rolesPermitidos, true)) {
            return response()->json([
                'error' => true,
                'mensaje' => "Acceso denegado (RBAC / RNF-04): su rol ({$rolActual}) no tiene permisos para esta operación.",
            ], 403);
        }

        $request->attributes->set('auth_id_persona', (int) $claims->sub);
        $request->attributes->set('auth_rol', $rolActual);
        $request->attributes->set('auth_tipo_persona', (string) ($claims->tipo_persona ?? ''));
        $request->attributes->set('auth_tipo_cliente', $claims->tipo_cliente ?? null);

        return $next($request);
    }
}

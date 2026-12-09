<?php

namespace App\Services\Orquestadores;

use App\Http\Middleware\ControlAccesoRBAC;
use App\Models\Cliente;
use App\Models\PersonalCafeteria;
use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IAuditoria;
use App\Services\Contracts\INotificaciones;
use App\Services\Contracts\IServicioIdentidad;
use Illuminate\Validation\ValidationException;

/**
 * Nivel 3A: ServicioIdentidadAcceso (CUS-01 Parte A y Parte B — RF-01, RNF-04, RNF-05, RTR-02).
 */
class ServicioIdentidadAcceso implements IServicioIdentidad
{
    public function __construct(
        private readonly IAccesoDatos $datos,
        private readonly INotificaciones $notificaciones,
        private readonly IAuditoria $auditoria,
    ) {}

    /**
     * CUS-01 (Parte A): Autorregistro exclusivo de Clientes con Ley 1581 de 2012 y verificación de correo.
     */
    public function procesarAutorregistroCliente(array $datos): array
    {
        // RNF-05 / RES-02: Autorización de tratamiento de datos personales obligatoria
        if (empty($datos['aceptacion_habeas_data'])) {
            throw ValidationException::withMessages([
                'aceptacion_habeas_data' => ['Debe aceptar el aviso de privacidad y autorizar el tratamiento de datos personales (Ley 1581 de 2012) para continuar.'],
            ]);
        }

        $correo = strtolower(trim((string) ($datos['correo'] ?? '')));
        if ($this->datos->personaPersonal()->existeCorreo($correo)) {
            throw ValidationException::withMessages([
                'correo' => ['Este correo electrónico ya se encuentra registrado. Por favor inicie sesión con su cuenta.'],
            ]);
        }

        $tipoCliente = strtoupper(trim((string) ($datos['tipo_cliente'] ?? '')));
        if (!in_array($tipoCliente, Cliente::TIPOS, true)) {
            throw ValidationException::withMessages([
                'tipo_cliente' => ['Tipo de usuario inválido. Debe seleccionar Estudiante, Docente, Personal Administrativo o Visitante.'],
            ]);
        }

        // Validación de perfil universitario (CUS-01 Paso 4 y Flujo Alt 4a)
        $codigoEstudiantil = trim((string) ($datos['codigo_estudiantil'] ?? ''));
        $cedula = trim((string) ($datos['cedula'] ?? ''));

        if ($tipoCliente === 'ESTUDIANTE') {
            if (!preg_match('/^[A-Za-z0-9\-]{5,30}$/', $codigoEstudiantil)) {
                throw ValidationException::withMessages([
                    'codigo_estudiantil' => ['El código estudiantil debe contener entre 5 y 30 caracteres alfanuméricos válidos. Si no cuenta con credencial verificable, puede registrarse como Visitante.'],
                ]);
            }
            if ($this->datos->personaPersonal()->existeCodigoEstudiantil($codigoEstudiantil)) {
                throw ValidationException::withMessages([
                    'codigo_estudiantil' => ['Este código estudiantil ya se encuentra registrado en otra cuenta.'],
                ]);
            }
        } elseif (in_array($tipoCliente, ['DOCENTE', 'ADMINISTRATIVO'], true)) {
            if (!preg_match('/^[0-9]{6,15}$/', $cedula)) {
                throw ValidationException::withMessages([
                    'cedula' => ['La cédula de ciudadanía debe tener entre 6 y 15 dígitos numéricos. Si no cuenta con credencial verificable, puede registrarse como Visitante.'],
                ]);
            }
            if ($this->datos->personaPersonal()->existeCedula($cedula)) {
                throw ValidationException::withMessages([
                    'cedula' => ['Esta cédula de ciudadanía ya se encuentra registrada en otra cuenta.'],
                ]);
            }
        }

        // Generar código de verificación de 6 dígitos
        $codigo = (string) random_int(100000, 999999);

        // Validar envío de correo ANTES de confirmar persistencia si el buzón rebota (CUS-01 Exc 5)
        $persona = $this->datos->personaPersonal()->guardarCliente([
            'nombre' => $datos['nombre'],
            'correo' => $correo,
            'clave' => $datos['clave'],
            'tipo_cliente' => $tipoCliente,
            'codigo_estudiantil' => $codigoEstudiantil,
            'cedula' => $cedula,
            'aceptacion_habeas_data' => true,
            'fcm_token' => $datos['fcm_token'] ?? null,
        ]);

        $this->datos->personaPersonal()->guardarCodigoVerificacion($persona->id_persona, $correo, $codigo);

        try {
            $envio = $this->notificaciones->enviarCodigoVerificacion($correo, $persona->nombre, $codigo);
        } catch (\Throwable $e) {
            // Si el correo no existe o falló el envío, revertir el cliente sin verificar para permitir corregir correo
            $persona->delete();
            throw new \RuntimeException($e->getMessage());
        }

        $this->auditoria->guardarEvento('REGISTRO_CLIENTE', $persona->id_persona, [
            'correo' => $correo,
            'tipo_cliente' => $tipoCliente,
            'habeas_data_ley_1581' => true,
        ]);

        return [
            'mensaje' => 'Registro recibido. Hemos enviado un código de verificación a su correo electrónico para activar su cuenta.',
            'pendiente_verificacion' => true,
            'correo' => $correo,
            'tipo_cliente' => $tipoCliente,
            'modo_correo' => $envio['modo'],
            'codigo_sandbox' => $envio['codigo_sandbox'],
        ];
    }

    public function reenviarCodigoVerificacion(string $correo): array
    {
        $correoLimpio = strtolower(trim($correo));
        $persona = $this->datos->personaPersonal()->buscarPersonaPorCorreo($correoLimpio);

        if (!$persona || $persona->tipo_persona !== 'CLIENTE' || !$persona->cliente) {
            throw new \RuntimeException('No se encontró una cuenta de cliente registrada con ese correo electrónico.');
        }

        if ($persona->cliente->estado_verificacion) {
            throw new \RuntimeException('Esta cuenta ya se encuentra verificada. Puede iniciar sesión directamente.');
        }

        $codigo = (string) random_int(100000, 999999);
        $this->datos->personaPersonal()->guardarCodigoVerificacion($persona->id_persona, $correoLimpio, $codigo);
        $envio = $this->notificaciones->enviarCodigoVerificacion($correoLimpio, $persona->nombre, $codigo);

        return [
            'mensaje' => 'Se ha reenviado un nuevo código de verificación a su correo electrónico.',
            'correo' => $correoLimpio,
            'modo_correo' => $envio['modo'],
            'codigo_sandbox' => $envio['codigo_sandbox'],
        ];
    }

    /**
     * CUS-01 (Parte A, pasos 6-8): Confirma el código de correo, activa cuenta e inicia sesión JWT.
     */
    public function activarCuentaCliente(string $correo, string $codigoVerificacion): array
    {
        $correoLimpio = strtolower(trim($correo));
        $registro = $this->datos->personaPersonal()->obtenerVerificacionValida($correoLimpio, $codigoVerificacion);

        if (!$registro) {
            throw ValidationException::withMessages([
                'codigo_verificacion' => ['El código de verificación es incorrecto o ha expirado. Puede solicitar el reenvío de un nuevo código.'],
            ]);
        }

        $persona = $this->datos->personaPersonal()->actualizarVerificacion($correoLimpio, true, $registro->id_verificacion);
        if (!$persona || !$persona->cliente) {
            throw new \RuntimeException('No fue posible activar la cuenta del cliente.');
        }

        $this->auditoria->guardarEvento('CUENTA_VERIFICADA', $persona->id_persona, [
            'correo' => $correoLimpio,
            'tipo_cliente' => $persona->cliente->tipo_cliente,
        ]);

        $token = ControlAccesoRBAC::generarTokenSesion(
            $persona->id_persona,
            'CLIENTE',
            'CLIENTE',
            $persona->cliente->tipo_cliente
        );

        return [
            'mensaje' => 'Correo verificado y cuenta activada exitosamente.',
            'token' => $token,
            'usuario' => $this->formatearUsuario($persona),
        ];
    }

    /**
     * CUS-01 Flujos Alternativos 1a (Cliente) y 1b (Personal de Cafetería).
     */
    public function autenticar(string $correo, string $clave): array
    {
        $correoLimpio = strtolower(trim($correo));
        $persona = $this->datos->personaPersonal()->buscarPersonaPorCorreo($correoLimpio);

        if (!$persona || !$persona->autenticar($clave)) {
            throw ValidationException::withMessages([
                'credenciales' => ['Correo electrónico o contraseña incorrectos. Verifique e intente nuevamente.'],
            ]);
        }

        if ($persona->tipo_persona === 'CLIENTE') {
            if (!$persona->cliente) {
                throw new \RuntimeException('Perfil de cliente incompleto.');
            }
            if (!$persona->cliente->estado_verificacion) {
                return [
                    'error' => true,
                    'codigo_error' => 'CORREO_NO_VERIFICADO',
                    'mensaje' => 'Su correo electrónico aún no ha sido verificado. Confirme su cuenta o solicite reenviar el código de verificación.',
                    'correo' => $correoLimpio,
                ];
            }

            $token = ControlAccesoRBAC::generarTokenSesion(
                $persona->id_persona,
                'CLIENTE',
                'CLIENTE',
                $persona->cliente->tipo_cliente
            );

            return [
                'error' => false,
                'mensaje' => 'Inicio de sesión exitoso.',
                'token' => $token,
                'usuario' => $this->formatearUsuario($persona),
            ];
        }

        // Personal de Cafetería (Flujo 1b)
        $personal = $persona->personalCafeteria;
        if (!$personal || !$personal->activo) {
            throw ValidationException::withMessages([
                'credenciales' => ['Esta cuenta de personal de cafetería se encuentra inactiva. Contacte al Administrador General.'],
            ]);
        }

        $token = ControlAccesoRBAC::generarTokenSesion(
            $persona->id_persona,
            $personal->rol_interno,
            'PERSONAL',
            null
        );

        return [
            'error' => false,
            'mensaje' => 'Inicio de sesión exitoso.',
            'token' => $token,
            'usuario' => $this->formatearUsuario($persona),
        ];
    }

    public function obtenerPerfilActual(int $idPersona): array
    {
        $persona = $this->datos->personaPersonal()->buscarPorId($idPersona);
        if (!$persona) {
            throw new \RuntimeException('Usuario no encontrado.');
        }

        return $this->formatearUsuario($persona);
    }

    public function listarPersonal(): array
    {
        return $this->datos->personaPersonal()->listarPersonal()
            ->map(fn ($p) => $this->formatearUsuario($p))
            ->values()
            ->all();
    }

    /**
     * CUS-01 (Parte B): Aprovisionamiento de cuentas de personal exclusivo del Administrador General.
     */
    public function aprovisionarCuentaPersonal(array $datos, int $idAdmin): array
    {
        $correo = strtolower(trim((string) ($datos['correo'] ?? '')));
        if ($this->datos->personaPersonal()->existeCorreo($correo)) {
            throw ValidationException::withMessages([
                'correo' => ['El correo ya se encuentra registrado en el sistema.'],
            ]);
        }

        $rol = strtoupper(trim((string) ($datos['rol_interno'] ?? '')));
        if (!in_array($rol, PersonalCafeteria::ROLES, true)) {
            throw ValidationException::withMessages([
                'rol_interno' => ['Rol de personal no válido.'],
            ]);
        }

        $persona = $this->datos->personaPersonal()->guardarPersonalOperativo([
            'nombre' => $datos['nombre'],
            'correo' => $correo,
            'clave' => $datos['clave'],
            'rol_interno' => $rol,
            'turno' => $datos['turno'] ?? 'Almuerzo (11:00 - 14:30)',
            'punto_asignado' => $datos['punto_asignado'] ?? null,
            'activo' => true,
        ], $idAdmin);

        $this->auditoria->guardarEvento('APROVISIONAMIENTO_PERSONAL', $idAdmin, [
            'id_trabajador' => $persona->id_persona,
            'correo' => $correo,
            'rol_interno' => $rol,
        ]);

        return [
            'mensaje' => 'Cuenta de personal creada exitosamente. Entregue las credenciales asignadas al trabajador.',
            'personal' => $this->formatearUsuario($persona),
            'credenciales_asignadas' => [
                'correo' => $correo,
                'rol' => $rol,
            ],
        ];
    }

    public function actualizarCuentaPersonal(int $idPersona, array $datos, int $idAdmin): array
    {
        if ($idPersona === $idAdmin && array_key_exists('activo', $datos) && !$datos['activo']) {
            throw ValidationException::withMessages([
                'activo' => ['El Administrador General no puede desactivar su propia cuenta en sesión.'],
            ]);
        }

        $persona = $this->datos->personaPersonal()->actualizarPersonalOperativo($idPersona, $datos);
        if (!$persona) {
            throw new \RuntimeException('Trabajador no encontrado.');
        }

        $this->auditoria->guardarEvento('ACTUALIZACION_PERSONAL', $idAdmin, [
            'id_trabajador' => $idPersona,
            'activo' => $persona->personalCafeteria->activo,
            'rol_interno' => $persona->personalCafeteria->rol_interno,
        ]);

        return [
            'mensaje' => 'Datos del personal actualizados correctamente.',
            'personal' => $this->formatearUsuario($persona),
        ];
    }

    public function consultarBuzonCorreos(?string $correo = null): array
    {
        return $this->notificaciones->consultarBuzonSandbox($correo);
    }

    public function consultarAuditoriaReciente(int $limite = 50): array
    {
        return $this->auditoria->listarEventosRecientes($limite);
    }

    private function formatearUsuario(\App\Models\Persona $persona): array
    {
        $base = [
            'id_persona' => $persona->id_persona,
            'nombre' => $persona->nombre,
            'correo' => $persona->correo,
            'tipo_persona' => $persona->tipo_persona,
            'fecha_creacion' => $persona->fecha_creacion?->format('Y-m-d H:i:s'),
        ];

        if ($persona->tipo_persona === 'CLIENTE' && $persona->cliente) {
            $base['rol'] = 'CLIENTE';
            $base['tipo_cliente'] = $persona->cliente->tipo_cliente;
            $base['codigo_estudiantil'] = $persona->cliente->codigo_estudiantil;
            $base['cedula'] = $persona->cliente->cedula;
            $base['estado_verificacion'] = (bool) $persona->cliente->estado_verificacion;
            $base['aceptacion_habeas_data'] = (bool) $persona->cliente->aceptacion_habeas_data;
            $base['permisos'] = ['menu:consultar', 'reserva:crear', 'pago:procesar', 'comprobante:ver'];
        } elseif ($persona->personalCafeteria) {
            $base['rol'] = $persona->personalCafeteria->rol_interno;
            $base['activo'] = (bool) $persona->personalCafeteria->activo;
            $base['turno'] = $persona->personalCafeteria->turno;
            $base['punto_asignado'] = $persona->personalCafeteria->punto_asignado;
            $base['fecha_aprovisionamiento'] = $persona->personalCafeteria->fecha_aprovisionamiento?->format('Y-m-d');
            $base['permisos'] = $persona->personalCafeteria->obtenerPermisosRol();
        }

        return $base;
    }
}

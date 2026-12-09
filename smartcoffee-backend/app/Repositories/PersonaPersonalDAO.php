<?php

namespace App\Repositories;

use App\Models\Cliente;
use App\Models\Persona;
use App\Models\PersonalCafeteria;
use App\Models\VerificacionCorreo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * PersonaPersonalDAO (Capa 4: persistencia.dao).
 * Encapsula la persistencia Table-Per-Subclass de Persona -> Cliente / PersonalCafeteria.
 */
class PersonaPersonalDAO
{
    public function __construct(private readonly GestorConexionesDB $db) {}

    public function existeCorreo(string $correo): bool
    {
        return Persona::where('correo', strtolower(trim($correo)))->exists();
    }

    public function existeCodigoEstudiantil(string $codigo): bool
    {
        return Cliente::where('codigo_estudiantil', trim($codigo))->exists();
    }

    public function existeCedula(string $cedula): bool
    {
        return Cliente::where('cedula', trim($cedula))->exists();
    }

    public function guardarCliente(array $datos): Persona
    {
        return $this->db->transaccionACID(function () use ($datos) {
            $persona = Persona::create([
                'nombre' => trim($datos['nombre']),
                'correo' => strtolower(trim($datos['correo'])),
                'contrasena_hash' => Hash::make($datos['clave']),
                'tipo_persona' => 'CLIENTE',
                'fecha_creacion' => now(),
            ]);

            Cliente::create([
                'id_persona' => $persona->id_persona,
                'tipo_cliente' => $datos['tipo_cliente'],
                'codigo_estudiantil' => $datos['tipo_cliente'] === 'ESTUDIANTE' ? trim((string) $datos['codigo_estudiantil']) : null,
                'cedula' => in_array($datos['tipo_cliente'], ['DOCENTE', 'ADMINISTRATIVO'], true) ? trim((string) $datos['cedula']) : null,
                'estado_verificacion' => false,
                'aceptacion_habeas_data' => (bool) $datos['aceptacion_habeas_data'],
                'fcm_token' => $datos['fcm_token'] ?? null,
            ]);

            return $persona->load('cliente');
        });
    }

    public function guardarCodigoVerificacion(int $idPersona, string $correo, string $codigo): VerificacionCorreo
    {
        VerificacionCorreo::where('id_persona', $idPersona)
            ->where('usado', false)
            ->update(['usado' => true]);

        return VerificacionCorreo::create([
            'id_persona' => $idPersona,
            'correo' => strtolower(trim($correo)),
            'codigo' => $codigo,
            'expira_en' => now()->addMinutes(30),
            'usado' => false,
            'fecha_envio' => now(),
        ]);
    }

    public function obtenerVerificacionValida(string $correo, string $codigo): ?VerificacionCorreo
    {
        return VerificacionCorreo::where('correo', strtolower(trim($correo)))
            ->where('codigo', trim($codigo))
            ->where('usado', false)
            ->where('expira_en', '>=', now())
            ->orderByDesc('id_verificacion')
            ->first();
    }

    public function obtenerUltimoCodigoVerificacion(string $correo): ?VerificacionCorreo
    {
        return VerificacionCorreo::where('correo', strtolower(trim($correo)))
            ->orderByDesc('id_verificacion')
            ->first();
    }

    public function actualizarVerificacion(string $correo, bool $verificado, ?int $idVerificacion = null): ?Persona
    {
        return $this->db->transaccionACID(function () use ($correo, $verificado, $idVerificacion) {
            $persona = Persona::with('cliente')
                ->where('correo', strtolower(trim($correo)))
                ->where('tipo_persona', 'CLIENTE')
                ->first();

            if (!$persona || !$persona->cliente) {
                return null;
            }

            $persona->cliente->estado_verificacion = $verificado;
            $persona->cliente->save();

            if ($idVerificacion !== null) {
                VerificacionCorreo::where('id_verificacion', $idVerificacion)->update(['usado' => true]);
            }

            return $persona->fresh('cliente');
        });
    }

    public function buscarPersonaPorCorreo(string $correo): ?Persona
    {
        return Persona::with(['cliente', 'personalCafeteria'])
            ->where('correo', strtolower(trim($correo)))
            ->first();
    }

    public function buscarClienteVerificado(string $correo): ?Persona
    {
        return Persona::with('cliente')
            ->where('correo', strtolower(trim($correo)))
            ->where('tipo_persona', 'CLIENTE')
            ->whereHas('cliente', fn ($q) => $q->where('estado_verificacion', true))
            ->first();
    }

    public function buscarPersonalActivo(string $correo): ?Persona
    {
        return Persona::with('personalCafeteria')
            ->where('correo', strtolower(trim($correo)))
            ->where('tipo_persona', 'PERSONAL')
            ->whereHas('personalCafeteria', fn ($q) => $q->where('activo', true))
            ->first();
    }

    public function buscarPorId(int $idPersona): ?Persona
    {
        return Persona::with(['cliente', 'personalCafeteria'])->find($idPersona);
    }

    public function listarPersonal(): Collection
    {
        return Persona::with('personalCafeteria')
            ->where('tipo_persona', 'PERSONAL')
            ->orderBy('id_persona')
            ->get();
    }

    public function guardarPersonalOperativo(array $datos, int $idAdminCreador): Persona
    {
        return $this->db->transaccionACID(function () use ($datos, $idAdminCreador) {
            $persona = Persona::create([
                'nombre' => trim($datos['nombre']),
                'correo' => strtolower(trim($datos['correo'])),
                'contrasena_hash' => Hash::make($datos['clave']),
                'tipo_persona' => 'PERSONAL',
                'fecha_creacion' => now(),
            ]);

            PersonalCafeteria::create([
                'id_persona' => $persona->id_persona,
                'rol_interno' => $datos['rol_interno'],
                'activo' => $datos['activo'] ?? true,
                'fecha_aprovisionamiento' => now()->toDateString(),
                'nivel_autorizacion' => $datos['rol_interno'] === 'ADMINISTRADOR_GENERAL' ? ($datos['nivel_autorizacion'] ?? 'TOTAL') : null,
                'turno' => $datos['turno'] ?? 'Almuerzo (11:00 - 14:00)',
                'punto_asignado' => $datos['punto_asignado'] ?? null,
                'id_admin_creador' => $idAdminCreador,
            ]);

            return $persona->load('personalCafeteria');
        });
    }

    public function actualizarPersonalOperativo(int $idPersona, array $datos): ?Persona
    {
        return $this->db->transaccionACID(function () use ($idPersona, $datos) {
            $persona = Persona::with('personalCafeteria')
                ->where('tipo_persona', 'PERSONAL')
                ->find($idPersona);

            if (!$persona || !$persona->personalCafeteria) {
                return null;
            }

            if (isset($datos['nombre'])) {
                $persona->nombre = trim($datos['nombre']);
            }
            if (!empty($datos['clave'])) {
                $persona->contrasena_hash = Hash::make($datos['clave']);
            }
            $persona->save();

            $personal = $persona->personalCafeteria;
            if (isset($datos['rol_interno'])) {
                $personal->rol_interno = $datos['rol_interno'];
            }
            if (array_key_exists('activo', $datos)) {
                $personal->activo = (bool) $datos['activo'];
            }
            if (array_key_exists('turno', $datos)) {
                $personal->turno = $datos['turno'];
            }
            if (array_key_exists('punto_asignado', $datos)) {
                $personal->punto_asignado = $datos['punto_asignado'];
            }
            $personal->save();

            return $persona->fresh('personalCafeteria');
        });
    }
}

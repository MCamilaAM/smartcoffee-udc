<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalCafeteria extends Model
{
    public const ROLES = [
        'ADMINISTRADOR_GENERAL',
        'CAJERO',
        'DESPACHADOR',
        'PERSONAL_COCINA',
    ];

    protected $table = 'personal_cafeteria';
    protected $primaryKey = 'id_persona';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_persona',
        'rol_interno',
        'activo',
        'fecha_aprovisionamiento',
        'nivel_autorizacion',
        'turno',
        'punto_asignado',
        'id_admin_creador',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'fecha_aprovisionamiento' => 'date:Y-m-d',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    public function adminCreador(): BelongsTo
    {
        return $this->belongsTo(self::class, 'id_admin_creador', 'id_persona');
    }

    public function obtenerPermisosRol(): array
    {
        return match ($this->rol_interno) {
            'ADMINISTRADOR_GENERAL' => [
                'menu:configurar',
                'menu:publicar',
                'parametros:actualizar',
                'personal:gestionar',
                'auditoria:consultar',
                'cocina:ver',
                'despacho:ver',
            ],
            'DESPACHADOR' => [
                'despacho:validar_qr',
                'despacho:confirmar_entrega',
                'despacho:alistamiento',
            ],
            'PERSONAL_COCINA' => [
                'cocina:ver_especiales',
                'cocina:actualizar_estado',
            ],
            'CAJERO' => [
                'caja:consultar',
            ],
            default => [],
        };
    }
}

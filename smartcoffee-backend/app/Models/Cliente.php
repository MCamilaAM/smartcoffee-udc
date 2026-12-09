<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    public const TIPOS = ['ESTUDIANTE', 'DOCENTE', 'ADMINISTRATIVO', 'VISITANTE'];

    protected $table = 'cliente';
    protected $primaryKey = 'id_persona';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_persona',
        'tipo_cliente',
        'codigo_estudiantil',
        'cedula',
        'estado_verificacion',
        'aceptacion_habeas_data',
        'fcm_token',
    ];

    protected $casts = [
        'estado_verificacion' => 'boolean',
        'aceptacion_habeas_data' => 'boolean',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'id_cliente', 'id_persona');
    }

    public function validarPerfilUniv(): bool
    {
        return match ($this->tipo_cliente) {
            'ESTUDIANTE' => !empty($this->codigo_estudiantil) && preg_match('/^[A-Za-z0-9\-]{5,30}$/', $this->codigo_estudiantil) === 1,
            'DOCENTE', 'ADMINISTRATIVO' => !empty($this->cedula) && preg_match('/^[0-9]{6,15}$/', $this->cedula) === 1,
            'VISITANTE' => true,
            default => false,
        };
    }
}

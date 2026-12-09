<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Hash;

/**
 * Entidad raíz del dominio (Herencia Table-Per-Subclass -> Cliente / PersonalCafeteria).
 */
class Persona extends Model
{
    protected $table = 'persona';
    protected $primaryKey = 'id_persona';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'correo',
        'contrasena_hash',
        'tipo_persona',
        'fecha_creacion',
    ];

    protected $hidden = [
        'contrasena_hash',
    ];

    protected $casts = [
        'fecha_creacion' => 'datetime',
    ];

    public function cliente(): HasOne
    {
        return $this->hasOne(Cliente::class, 'id_persona', 'id_persona');
    }

    public function personalCafeteria(): HasOne
    {
        return $this->hasOne(PersonalCafeteria::class, 'id_persona', 'id_persona');
    }

    public function registrosAuditoria(): HasMany
    {
        return $this->hasMany(RegistroAuditoria::class, 'id_persona', 'id_persona');
    }

    public function autenticar(string $clave): bool
    {
        return Hash::check($clave, $this->contrasena_hash);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificacionCorreo extends Model
{
    protected $table = 'verificacion_correo';
    protected $primaryKey = 'id_verificacion';
    public $timestamps = false;

    protected $fillable = [
        'id_persona',
        'correo',
        'codigo',
        'expira_en',
        'usado',
        'fecha_envio',
    ];

    protected $casts = [
        'expira_en' => 'datetime',
        'fecha_envio' => 'datetime',
        'usado' => 'boolean',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParametroSistema extends Model
{
    protected $table = 'parametro_sistema';
    protected $primaryKey = 'id_parametro';
    public $timestamps = false;

    protected $fillable = [
        'hora_corte',
        'duracion_franja_min',
        'minutos_retencion',
        'minutos_tolerancia',
        'modo_contingencia_activo',
        'id_admin_actualiza',
        'fecha_actualizacion',
    ];

    protected $casts = [
        'duracion_franja_min' => 'integer',
        'minutos_retencion' => 'integer',
        'minutos_tolerancia' => 'integer',
        'modo_contingencia_activo' => 'boolean',
        'fecha_actualizacion' => 'datetime',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperacionManual extends Model
{
    protected $table = 'operacion_manual';
    protected $primaryKey = 'id_operacion';
    public $timestamps = false;

    protected $fillable = [
        'id_cajero',
        'id_admin_concilia',
        'id_plato',
        'id_reserva',
        'tipo_operacion',
        'fecha_hora',
        'cantidad',
        'monto_cobrado',
        'observacion',
    ];

    protected $casts = [
        'fecha_hora' => 'datetime',
        'cantidad' => 'integer',
        'monto_cobrado' => 'float',
    ];
}

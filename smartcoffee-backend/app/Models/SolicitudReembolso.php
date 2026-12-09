<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SolicitudReembolso extends Model
{
    protected $table = 'solicitud_reembolso';
    protected $primaryKey = 'id_reembolso';
    public $timestamps = false;

    protected $fillable = [
        'id_reserva',
        'id_transaccion',
        'fecha_solicitud',
        'motivo',
        'estado_reembolso',
    ];

    protected $casts = [
        'fecha_solicitud' => 'datetime',
    ];
}

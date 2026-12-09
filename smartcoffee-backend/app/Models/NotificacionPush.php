<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificacionPush extends Model
{
    protected $table = 'notificacion_push';
    protected $primaryKey = 'id_notificacion';
    public $timestamps = false;

    protected $fillable = [
        'id_cliente',
        'id_reserva',
        'titulo',
        'mensaje',
        'fecha_envio',
        'entregada',
    ];

    protected $casts = [
        'fecha_envio' => 'datetime',
        'entregada' => 'boolean',
    ];
}

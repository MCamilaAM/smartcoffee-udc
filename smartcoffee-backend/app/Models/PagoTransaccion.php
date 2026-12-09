<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoTransaccion extends Model
{
    public const ESTADOS = ['PENDIENTE', 'APROBADO', 'RECHAZADO'];

    protected $table = 'pago_transaccion';
    protected $primaryKey = 'id_transaccion';
    public $timestamps = false;

    protected $fillable = [
        'id_reserva',
        'id_entidad',
        'referencia_unica',
        'metodo_pago_local',
        'monto',
        'estado_pago',
        'fecha_intento',
        'fecha_respuesta',
    ];

    protected $casts = [
        'monto' => 'float',
        'fecha_intento' => 'datetime',
        'fecha_respuesta' => 'datetime',
    ];

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    public function entidadFinanciera(): BelongsTo
    {
        return $this->belongsTo(EntidadFinanciera::class, 'id_entidad', 'id_entidad');
    }
}

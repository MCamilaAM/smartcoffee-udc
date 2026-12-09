<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reserva extends Model
{
    public const ESTADOS = ['PENDIENTE_PAGO', 'CONFIRMADA', 'ENTREGADA', 'CANCELADA', 'NO_RECOGIDA'];
    public const ESTADOS_ACTIVOS_UNICIDAD = ['PENDIENTE_PAGO', 'CONFIRMADA', 'ENTREGADA'];
    public const ESTADOS_PREPARACION = ['PENDIENTE', 'EN_PREPARACION', 'LISTO'];

    protected $table = 'reserva';
    protected $primaryKey = 'id_reserva';
    public $timestamps = false;

    protected $fillable = [
        'codigo_unico',
        'id_cliente',
        'id_plato',
        'id_franja',
        'id_despachador',
        'id_cocina',
        'fecha_hora_creacion',
        'cantidad',
        'valor_total',
        'estado',
        'estado_preparacion',
        'fecha_expiracion_retencion',
        'fecha_hora_entrega',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'valor_total' => 'float',
        'fecha_hora_creacion' => 'datetime',
        'fecha_expiracion_retencion' => 'datetime',
        'fecha_hora_entrega' => 'datetime',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'id_cliente', 'id_persona');
    }

    public function plato(): BelongsTo
    {
        return $this->belongsTo(Plato::class, 'id_plato', 'id_plato');
    }

    public function franja(): BelongsTo
    {
        return $this->belongsTo(FranjaHoraria::class, 'id_franja', 'id_franja');
    }

    public function despachador(): BelongsTo
    {
        return $this->belongsTo(PersonalCafeteria::class, 'id_despachador', 'id_persona');
    }

    public function cocina(): BelongsTo
    {
        return $this->belongsTo(PersonalCafeteria::class, 'id_cocina', 'id_persona');
    }

    public function pago(): HasOne
    {
        return $this->hasOne(PagoTransaccion::class, 'id_reserva', 'id_reserva');
    }

    public function comprobante(): HasOne
    {
        return $this->hasOne(ComprobanteQR::class, 'id_reserva', 'id_reserva');
    }

    public function estaExpirada(): bool
    {
        return $this->estado === 'PENDIENTE_PAGO'
            && $this->fecha_expiracion_retencion !== null
            && now()->greaterThan($this->fecha_expiracion_retencion);
    }
}

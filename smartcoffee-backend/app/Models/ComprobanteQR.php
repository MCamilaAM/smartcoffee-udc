<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComprobanteQR extends Model
{
    protected $table = 'comprobante_qr';
    protected $primaryKey = 'id_comprobante';
    public $timestamps = false;

    protected $fillable = [
        'id_reserva',
        'codigo_qr_unico',
        'codigo_manual',
        'fecha_emision',
        'valido',
    ];

    protected $casts = [
        'fecha_emision' => 'datetime',
        'valido' => 'boolean',
    ];

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }
}

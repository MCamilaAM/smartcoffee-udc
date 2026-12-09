<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TarifaPlato extends Model
{
    protected $table = 'tarifa_plato';
    protected $primaryKey = 'id_tarifa';
    public $timestamps = false;

    protected $fillable = [
        'id_plato',
        'tipo_cliente',
        'valor',
    ];

    protected $casts = [
        'valor' => 'float',
    ];

    public function plato(): BelongsTo
    {
        return $this->belongsTo(Plato::class, 'id_plato', 'id_plato');
    }

    public function obtenerValor(): float
    {
        return (float) $this->valor;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuPlato extends Model
{
    protected $table = 'menu_plato';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_menu',
        'id_plato',
        'cupo_inicial',
        'cupo_disponible',
        'raciones_liberadas_caja',
    ];

    protected $casts = [
        'cupo_inicial' => 'integer',
        'cupo_disponible' => 'integer',
        'raciones_liberadas_caja' => 'integer',
    ];

    public function menu(): BelongsTo
    {
        return $this->belongsTo(MenuDiario::class, 'id_menu', 'id_menu');
    }

    public function plato(): BelongsTo
    {
        return $this->belongsTo(Plato::class, 'id_plato', 'id_plato');
    }
}

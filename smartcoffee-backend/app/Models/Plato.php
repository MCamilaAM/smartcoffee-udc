<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plato extends Model
{
    public const CATEGORIAS = ['BUFFET', 'PEDIDO_ESPECIAL'];

    protected $table = 'plato';
    protected $primaryKey = 'id_plato';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'descripcion',
        'categoria',
        'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function tarifas(): HasMany
    {
        return $this->hasMany(TarifaPlato::class, 'id_plato', 'id_plato');
    }

    public function esEspecial(): bool
    {
        return $this->categoria === 'PEDIDO_ESPECIAL';
    }
}

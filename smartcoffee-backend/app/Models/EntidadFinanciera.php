<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EntidadFinanciera extends Model
{
    protected $table = 'entidad_financiera';
    protected $primaryKey = 'id_entidad';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'endpoint_api',
        'medios_locales',
        'servicio_disponible',
    ];

    protected $casts = [
        'servicio_disponible' => 'boolean',
    ];

    public function mediosDisponibles(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->medios_locales))));
    }
}

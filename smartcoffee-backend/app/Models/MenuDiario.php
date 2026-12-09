<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuDiario extends Model
{
    protected $table = 'menu_diario';
    protected $primaryKey = 'id_menu';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'estado_publicacion',
        'hora_corte',
        'cupo_total_diario',
        'id_admin_publica',
    ];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'estado_publicacion' => 'boolean',
        'cupo_total_diario' => 'integer',
    ];

    public function platos(): BelongsToMany
    {
        return $this->belongsToMany(Plato::class, 'menu_plato', 'id_menu', 'id_plato')
            ->withPivot(['cupo_inicial', 'cupo_disponible', 'raciones_liberadas_caja']);
    }

    public function menuPlatos(): HasMany
    {
        return $this->hasMany(MenuPlato::class, 'id_menu', 'id_menu');
    }

    public function franjas(): HasMany
    {
        return $this->hasMany(FranjaHoraria::class, 'id_menu', 'id_menu')->orderBy('hora_inicio');
    }

    public function adminPublica(): BelongsTo
    {
        return $this->belongsTo(PersonalCafeteria::class, 'id_admin_publica', 'id_persona');
    }

    public function estaEnHorarioReserva(string $horaActual): bool
    {
        return strcmp($horaActual, $this->hora_corte) <= 0;
    }

    public function obtenerCupoRestante(): int
    {
        return (int) $this->franjas()->sum('cupo_disponible');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FranjaHoraria extends Model
{
    protected $table = 'franja_horaria';
    protected $primaryKey = 'id_franja';
    public $timestamps = false;

    protected $fillable = [
        'id_menu',
        'hora_inicio',
        'hora_fin',
        'cupo_maximo',
        'cupo_disponible',
    ];

    protected $casts = [
        'cupo_maximo' => 'integer',
        'cupo_disponible' => 'integer',
    ];

    public function menu(): BelongsTo
    {
        return $this->belongsTo(MenuDiario::class, 'id_menu', 'id_menu');
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'id_franja', 'id_franja');
    }

    public function estaVigente(string $horaActual): bool
    {
        return strcmp($horaActual, $this->hora_inicio) >= 0
            && strcmp($horaActual, $this->hora_fin) <= 0;
    }

    public function esAnticipada(string $horaActual): bool
    {
        return strcmp($horaActual, $this->hora_inicio) < 0;
    }

    public function estaVencida(string $horaActual): bool
    {
        return strcmp($horaActual, $this->hora_fin) > 0;
    }

    /**
     * Formatea una hora HH:MM(:SS) en formato 12 horas con especificación a.m. / p.m.
     * Ej: 11:30:00 -> "11:30 a.m.", 12:00:00 -> "12:00 p.m.", 13:30:00 -> "1:30 p.m."
     */
    public static function formatearHora12(string $hora): string
    {
        $partes = explode(':', trim($hora));
        $h24 = (int) ($partes[0] ?? 0);
        $min = str_pad((string) ((int) ($partes[1] ?? 0)), 2, '0', STR_PAD_LEFT);
        $sufijo = $h24 >= 12 ? 'p.m.' : 'a.m.';
        $h12 = $h24 % 12;
        if ($h12 === 0) {
            $h12 = 12;
        }
        return "{$h12}:{$min} {$sufijo}";
    }

    public function etiqueta(): string
    {
        return self::formatearHora12($this->hora_inicio) . ' - ' . self::formatearHora12($this->hora_fin);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un periodo sin clase de un curso (vacaciones, un festivo…): de fecha_inicio a fecha_fin,
 * las dos incluidas. Un festivo suelto lleva la misma fecha en las dos.
 */
class DiaNoLectivo extends Model
{
    protected $table = 'dias_no_lectivos';

    protected $fillable = [
        'curso_id',
        'fecha_inicio',
        'fecha_fin',
        'descripcion',
    ];

    protected $casts = [
        'fecha_inicio' => 'date',
        'fecha_fin'    => 'date',
    ];

    public function curso()
    {
        return $this->belongsTo(Curso::class);
    }

    /** Si en el curso hay otro periodo no lectivo con algún día dentro de esas fechas. */
    public static function seSolapa(int $cursoId, string $inicio, string $fin, ?int $ignorarId = null): bool
    {
        return self::where('curso_id', $cursoId)
            ->whereDate('fecha_inicio', '<=', $fin)
            ->whereDate('fecha_fin', '>=', $inicio)
            ->when($ignorarId, fn ($q) => $q->whereKeyNot($ignorarId))
            ->exists();
    }
}

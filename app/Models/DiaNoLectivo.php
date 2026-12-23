<?php

namespace App\Models;

use Carbon\Carbon;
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

    /**
     * ['Y-m-d' => descripción] de los días no lectivos del horario entre $desde y $hasta,
     * los dos incluidos. De cada periodo cuenta solo lo que cae dentro de las fechas de su
     * curso: al importar puede quedar algo fuera (ver DiasNoLectivos\ImportarExportar), y
     * los cursos no se solapan, así que fuera de su curso ya sería de otro.
     *
     * @return array<string, string>
     */
    public static function delHorario(int $horarioId, string $desde, string $hasta): array
    {
        $periodos = self::with('curso')
            ->whereHas('curso', fn ($q) => $q->where('horario_id', $horarioId))
            ->whereDate('fecha_inicio', '<=', $hasta)
            ->whereDate('fecha_fin', '>=', $desde)
            ->orderBy('fecha_inicio')
            ->get();

        $dias = [];

        foreach ($periodos as $periodo) {
            $inicio = max($periodo->fecha_inicio->toDateString(), $periodo->curso->fecha_inicio->toDateString(), $desde);
            $fin = min($periodo->fecha_fin->toDateString(), $periodo->curso->fecha_fin->toDateString(), $hasta);

            for ($dia = Carbon::parse($inicio); $dia->toDateString() <= $fin; $dia->addDay()) {
                $dias[$dia->toDateString()] = $periodo->descripcion;
            }
        }

        return $dias;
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

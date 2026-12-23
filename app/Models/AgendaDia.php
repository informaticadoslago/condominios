<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un día de clase de la agenda de una asignatura: lo previsto y lo realizado (texto libre),
 * las sesiones que tenía ese día en el horario semanal cuando se apuntó y, si ese día se
 * cambió, la UD. Un día sin UD propia hereda la del día anterior, y el primero, la UD1 (ver
 * unidadHeredada()).
 */
class AgendaDia extends Model
{
    /** Lo más largo que se guarda en previsto o en realizado. */
    const MAXIMO_TEXTO = 10000;

    protected $table = 'agenda_dias';

    protected $fillable = [
        'asignatura_id',
        'unidad_didactica_id',
        'fecha',
        'sesiones',
        'previsto',
        'realizado',
    ];

    protected $casts = [
        'fecha'               => 'date',
        'sesiones'            => 'integer',
        'unidad_didactica_id' => 'integer',
    ];

    public function asignatura()
    {
        return $this->belongsTo(Asignatura::class);
    }

    public function unidadDidactica()
    {
        return $this->belongsTo(UnidadDidactica::class);
    }

    public function tieneRealizado(): bool
    {
        return trim((string) $this->realizado) !== '';
    }

    /** ¿No le queda nada? Entonces la fila sobra. */
    public function estaVacio(): bool
    {
        return trim((string) $this->previsto) === '' && ! $this->tieneRealizado() && $this->unidad_didactica_id === null;
    }

    /** El id de la UD1 de la asignatura, o null si no tiene UD. */
    public static function primeraUnidad(int $asignaturaId): ?int
    {
        return UnidadDidactica::where('asignatura_id', $asignaturaId)->orderBy('numero')->value('id');
    }

    /** La UD que hereda un día: la del último día anterior en el que se cambió, o la UD1. */
    public static function unidadHeredada(int $asignaturaId, string $fecha): ?int
    {
        return self::where('asignatura_id', $asignaturaId)
            ->where('fecha', '<', $fecha)
            ->whereNotNull('unidad_didactica_id')
            ->orderByDesc('fecha')
            ->value('unidad_didactica_id') ?? self::primeraUnidad($asignaturaId);
    }

    /**
     * [id de la UD => sesiones impartidas]: las sesiones de los días con algo en realizado,
     * cada día en su UD (la que se le cambió o la heredada). Un día no lectivo no cuenta,
     * aunque tenga algo en realizado; su UD sí pasa a los siguientes.
     */
    public static function impartidasPorUnidad(int $asignaturaId): array
    {
        $actual = self::primeraUnidad($asignaturaId);
        $impartidas = [];
        $dias = self::where('asignatura_id', $asignaturaId)->orderBy('fecha')->get();
        $noLectivos = $dias->isEmpty() ? [] : DiaNoLectivo::delHorario(
            (int) Asignatura::whereKey($asignaturaId)->value('horario_id'),
            $dias->first()->fecha->toDateString(),
            $dias->last()->fecha->toDateString(),
        );

        foreach ($dias as $dia) {
            $actual = $dia->unidad_didactica_id ?? $actual;

            if ($actual !== null && $dia->tieneRealizado() && ! isset($noLectivos[$dia->fecha->toDateString()])) {
                $impartidas[$actual] = ($impartidas[$actual] ?? 0) + $dia->sesiones;
            }
        }

        return $impartidas;
    }
}

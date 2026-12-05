<?php

namespace App\Services\Horarios;

use App\Models\Asignatura;
use App\Models\AsignaturaAlumno;
use App\Models\Evaluacion;
use App\Models\EvaluacionNota;
use App\Models\Prueba;
use App\Models\PruebaNota;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Las notas de una asignatura en una evaluación: una fila por alumno y una columna por
 * prueba activa, con la nota sobre 10, y al final la nota de la evaluación. Lo usan la
 * pantalla de la evaluación (Pruebas\NotasEvaluacion) y su PDF (PruebasNotasPdfController).
 *
 * La nota de la evaluación es la media de las pruebas según su peso, con la misma regla
 * que la de una prueba con partes (ver Prueba::mediaDePartes) pero sin nota mínima:
 *  - las pruebas de peso 0 no cuentan para nada;
 *  - sin nota en ninguna prueba, no hay nota; con solo NP, es NP;
 *  - la prueba sin nota y la NP cuentan como 0;
 *  - si los pesos no suman 100, la media se reparte entre el peso que hay.
 * Las partes salen en el cuadro, pero cuentan a través de su prueba. La nota se puede
 * retocar a mano (EvaluacionNota) y el retoque vale mientras la media no cambie.
 *
 * Una repesca sale con lo que cada alumno sacó en ella (la de una prueba con partes, con
 * sus partes) y detrás, la columna «UD con repesca»: la nota de la UD con la repesca (ver
 * Prueba::notasConRepesca y Prueba::notasFinales). La columna de la UD sigue con su nota
 * de siempre (en la UD con partes, la media de las partes, porque lo retocado a mano es la
 * nota con repesca), pero en la nota de la evaluación la UD cuenta, con su peso, con la de
 * la repesca. La repesca no cuenta por su cuenta.
 */
class CuadroEvaluacion
{
    /** @var Collection<int, Prueba> las pruebas activas que cuentan (sin las partes), en su orden */
    public Collection $pruebas;

    /**
     * @var Collection<int, Prueba> las columnas: cada prueba, con sus partes activas delante;
     * la repesca, seguida de la columna «UD con repesca» (una copia de la UD con la clave de
     * conRepesca como id; la repesca con partes, sin columna propia)
     */
    public Collection $columnas;

    /** @var array<string, Prueba> [id de la columna «UD con repesca» => la UD] */
    public array $conRepesca = [];

    /** @var Collection<int, AsignaturaAlumno> los alumnos activos y los de baja con alguna nota */
    public Collection $apuntes;

    /** @var array<int, array<int, ?float>> [id del apunte => [id de la prueba => nota sobre 10 o null]] */
    public array $notas = [];

    /** @var array<int, array{calculada: ?float, final: ?float, retocada: bool}> [id del apunte => su nota de la evaluación] */
    public array $finales = [];

    /** @var array<int, ?float> [id de la prueba => media de la columna] */
    public array $medias = [];

    public ?float $mediaCalculada = null;

    public ?float $mediaFinal = null;

    /** Lo que suman los pesos de las pruebas que cuentan. */
    public float $sumaPesos = 0;

    public function __construct(public readonly Asignatura $asignatura, public readonly Evaluacion $evaluacion)
    {
        $activas = fn ($q) => $q->where('estado_id', Prueba::ESTADO_ACTIVO);
        $this->pruebas = Prueba::with(['partes' => $activas])
            ->where('asignatura_id', $asignatura->id)
            ->where('evaluacion_id', $evaluacion->id)
            ->whereNull('prueba_id')
            ->where('estado_id', Prueba::ESTADO_ACTIVO)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();
        $this->columnas = collect();
        foreach ($this->pruebas as $prueba) {
            $ud = $prueba->esRepesca() ? $this->pruebas->firstWhere('id', $prueba->repesca_de_id) : null;
            $this->columnas->push(...($prueba->esRepesca() && $prueba->con_partes ? $prueba->partes : [...$prueba->partes, $prueba]));
            if ($ud) {
                // Con id de texto: sin incrementing, Eloquent no lo convierte en número.
                $columna = $ud->replicate()->setIncrementing(false);
                $columna->id = $this->claveConRepesca($ud);
                $columna->nombre = __(':prueba con repesca', ['prueba' => $ud->nombre]);
                $this->conRepesca[$columna->id] = $ud;
                $this->columnas->push($columna);
            }
        }
        $this->sumaPesos = (float) $this->cuentan()->sum('peso');

        // Lo que hay guardado, por alumno: la nota sobre 10 de cada prueba suelta o parte; la
        // final (media de sus partes o su retoque) de cada prueba con partes, y la de cada UD
        // con su repesca.
        $porApunte = [];
        $sueltas = $this->columnas->reject(fn (Prueba $prueba) => $prueba->con_partes || isset($this->conRepesca[$prueba->id]));
        foreach (PruebaNota::whereIn('prueba_id', $sueltas->pluck('id')->all())->get() as $nota) {
            $porApunte[$nota->asignatura_alumno_id][$nota->prueba_id] = $nota->nota_sobre_10;
        }
        foreach ($this->pruebas->where('con_partes', true)->reject(fn (Prueba $prueba) => $prueba->esRepesca()) as $prueba) {
            // Con repesca, la UD lleva la media de sus partes y «UD con repesca», la nota final.
            $clave = $this->claveConRepesca($prueba);
            $conRepesca = isset($this->conRepesca[$clave]);
            foreach ($prueba->notasFinales() as $apunteId => $notas) {
                $deLaUd = $conRepesca ? $notas['calculada'] : $notas['final'];
                if ($deLaUd !== null) {
                    $porApunte[$apunteId][$prueba->id] = $deLaUd;
                }
                if ($conRepesca && $notas['final'] !== null) {
                    $porApunte[$apunteId][$clave] = $notas['final'];
                }
            }
        }
        foreach ($this->conRepesca as $clave => $ud) {
            if (! $ud->con_partes) {
                foreach ($ud->notasConRepesca() as $apunteId => $nota) {
                    $porApunte[$apunteId][$clave] = $nota;
                }
            }
        }

        $this->apuntes = AsignaturaAlumno::with('alumno')
            ->where('asignatura_id', $asignatura->id)
            ->where(fn ($q) => $q
                ->where('estado_id', AsignaturaAlumno::ESTADO_ACTIVO)
                ->orWhereIn('id', array_keys($porApunte)))
            ->get()
            // Sin acentos, para que «Gándara» vaya antes que «García».
            ->sortBy(fn (AsignaturaAlumno $a) => Str::lower(Str::ascii("{$a->alumno->apellido1} {$a->alumno->apellido2} {$a->alumno->nombre}")))
            ->values();

        $retoques = EvaluacionNota::where('evaluacion_id', $evaluacion->id)
            ->whereIn('asignatura_alumno_id', $this->apuntes->modelKeys())
            ->get()
            ->keyBy('asignatura_alumno_id');

        foreach ($this->apuntes as $apunte) {
            // Una prueba de Entregado / No entregado no tiene «sin nota»: el alumno activo
            // que no la tiene es que no ha entregado, y eso es un 0. En una repesca, no: no
            // tenerla es no haberse presentado.
            $activo = $apunte->estado_id == AsignaturaAlumno::ESTADO_ACTIVO;
            $this->notas[$apunte->id] = $this->columnas->mapWithKeys(fn (Prueba $prueba) => [
                $prueba->id => $porApunte[$apunte->id][$prueba->id]
                    ?? ($activo && ! $prueba->con_partes && ! $prueba->esRepesca() && $prueba->esDeEntrega() ? 0.0 : null),
            ])->all();

            $calculada = $this->media($this->notas[$apunte->id]);
            $retoque = $retoques->get($apunte->id);
            $vale = $retoque && $calculada !== null && abs($retoque->media - $calculada) < 0.005;

            $this->finales[$apunte->id] = [
                'calculada' => $calculada,
                'final'     => $vale ? $retoque->nota : $calculada,
                'retocada'  => $vale,
            ];
        }

        // Las medias de cada columna: de los alumnos activos con nota en ella.
        foreach ($this->columnas as $prueba) {
            $this->medias[$prueba->id] = $this->mediaDeColumna(fn (AsignaturaAlumno $a) => $this->notas[$a->id][$prueba->id]);
        }
        $this->mediaCalculada = $this->mediaDeColumna(fn (AsignaturaAlumno $a) => $this->finales[$a->id]['calculada']);
        $this->mediaFinal = $this->mediaDeColumna(fn (AsignaturaAlumno $a) => $this->finales[$a->id]['final']);
    }

    /** La nota de la evaluación a partir de las notas sobre 10 de un alumno: ver arriba. */
    private function media(array $notas): ?float
    {
        // Las pruebas de peso 0 y las repescas se ven, pero no cuentan: tampoco para tener
        // nota. La UD con repesca cuenta con la nota de su columna «con repesca». Con solo NP,
        // la media es NP; si no, el NP cuenta como 0.
        $cuentan = $this->cuentan()->filter(fn (Prueba $prueba) => $prueba->peso > 0);
        $nota = fn (Prueba $prueba) => $notas[isset($this->conRepesca[$this->claveConRepesca($prueba)]) ? $this->claveConRepesca($prueba) : $prueba->id] ?? null;
        $conNota = $cuentan->map($nota)->reject(fn ($valor) => $valor === null);

        if ($this->sumaPesos <= 0 || $conNota->isEmpty()) {
            return null;
        }
        if ($conNota->every(fn ($valor) => Prueba::esNp($valor))) {
            return (float) Prueba::NP;
        }

        return round($cuentan->sum(fn (Prueba $prueba) => Prueba::valorEnMedia($nota($prueba)) * $prueba->peso) / $this->sumaPesos, 2);
    }

    /** Las pruebas que cuentan para la nota: todas menos las repescas, que cuentan a través de su UD. */
    private function cuentan(): Collection
    {
        return $this->pruebas->reject(fn (Prueba $prueba) => $prueba->esRepesca());
    }

    /** El id de la columna «UD con repesca» de una UD. */
    private function claveConRepesca(Prueba $ud): string
    {
        return "con-repesca-{$ud->id}";
    }

    /** Adónde lleva el nombre de una columna: a sus notas, y el de «UD con repesca», a las de la UD. */
    public function enlace(Prueba $columna): string
    {
        $prueba = $this->conRepesca[$columna->id] ?? $columna;

        return route($prueba->con_partes ? 'asignaturas.pruebas.partes' : 'asignaturas.pruebas.notas', [$this->asignatura->id, $prueba->id]);
    }

    /** La media de lo que da $valor para cada alumno activo, sin contar a los que no tienen nota ni los NP. */
    private function mediaDeColumna(callable $valor): ?float
    {
        $valores = $this->apuntes
            ->filter(fn (AsignaturaAlumno $a) => $a->estado_id == AsignaturaAlumno::ESTADO_ACTIVO)
            ->map(fn (AsignaturaAlumno $a) => $valor($a))
            ->reject(fn ($nota) => $nota === null || Prueba::esNp($nota));

        return $valores->isEmpty() ? null : round($valores->avg(), 2);
    }
}

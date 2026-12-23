<?php

namespace App\Livewire\Agenda;

use App\Models\AgendaDia;
use App\Models\Asignatura;
use App\Models\DiaNoLectivo;
use App\Models\HorarioSesion;
use App\Models\UnidadDidactica;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * La agenda de una asignatura de un horario de profesor, semana a semana: una fila por día
 * de clase (los que tiene en el horario semanal, más los que ya tengan algo apuntado) con lo
 * previsto y lo realizado, que se guardan al salir del cuadro, y la UD, que hereda la del día
 * anterior y se guarda solo donde se cambia. Al pie, por UD, las sesiones previstas y las
 * impartidas (ver AgendaDia::impartidasPorUnidad()).
 *
 * Un día no lectivo (ver DiaNoLectivo) sale en gris y se puede apuntar en él, pero sus
 * sesiones no cuentan: ni en las de la semana, ni en las que quedan, ni en las impartidas.
 */
class Semana extends Component
{
    #[Locked]
    public int $asignaturaId;

    /** El lunes de la semana que se ve, 'Y-m-d'. Solo lo cambian las flechas y «Hoy». */
    #[Locked]
    public string $lunes;

    /** ['Y-m-d' => texto] de los días de la semana que se ve. */
    public array $previsto = [];

    public array $realizado = [];

    /** ['Y-m-d' => id de la UD] de los días de la semana que se ve: la suya o la heredada. */
    public array $unidad = [];

    public function mount(Asignatura $asignatura)
    {
        // Solo asignaturas del horario abierto, y solo si es de profesor.
        abort_unless($this->esDelHorarioAbierto($asignatura), 404);

        $this->asignaturaId = $asignatura->id;
        $this->irA(Carbon::today());
    }

    public function semanaAnterior(): void
    {
        $this->irA(Carbon::parse($this->lunes)->subWeek());
    }

    public function semanaSiguiente(): void
    {
        $this->irA(Carbon::parse($this->lunes)->addWeek());
    }

    public function hoy(): void
    {
        $this->irA(Carbon::today());
    }

    public function updatedPrevisto($valor, $fecha): void
    {
        $this->guardar((string) $fecha, 'previsto');
    }

    public function updatedRealizado($valor, $fecha): void
    {
        $this->guardar((string) $fecha, 'realizado');
    }

    /**
     * Se ha elegido otra UD en un día. Si es la que hereda, el día deja de tener UD propia;
     * si no, se le guarda, y los días siguientes sin UD propia pasan a heredarla.
     */
    public function updatedUnidad($valor, $fecha): void
    {
        $fecha = (string) $fecha;
        $dias = $this->comprobarAcceso();

        if (! isset($dias[$fecha])) {
            return;
        }

        $unidadId = (int) $valor;

        if (! UnidadDidactica::where('asignatura_id', $this->asignaturaId)->whereKey($unidadId)->exists()) {
            $this->cargarUnidades();

            return;
        }

        $propia = $unidadId === AgendaDia::unidadHeredada($this->asignaturaId, $fecha) ? null : $unidadId;
        $apunte = AgendaDia::where('asignatura_id', $this->asignaturaId)->whereDate('fecha', $fecha)->first();

        if ($apunte) {
            $apunte->update(['unidad_didactica_id' => $propia]);

            if ($apunte->estaVacio()) {
                $apunte->delete();
            }
        } elseif ($propia !== null) {
            AgendaDia::create([
                'asignatura_id'       => $this->asignaturaId,
                'fecha'               => $fecha,
                'sesiones'            => $dias[$fecha],
                'unidad_didactica_id' => $propia,
            ]);
        }

        $this->cargarUnidades();
    }

    private function irA(Carbon $dia): void
    {
        $this->lunes = $dia->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
        $this->resetValidation();

        $apuntes = $this->apuntesSemana();
        $this->previsto = [];
        $this->realizado = [];

        foreach (array_keys($this->dias()) as $fecha) {
            $this->previsto[$fecha] = (string) $apuntes->get($fecha)?->previsto;
            $this->realizado[$fecha] = (string) $apuntes->get($fecha)?->realizado;
        }

        $this->cargarUnidades();
    }

    /** La UD de cada día de la semana: la suya, o la del día anterior (la UD1 al principio). */
    private function cargarUnidades(): void
    {
        $apuntes = $this->apuntesSemana();
        $actual = AgendaDia::unidadHeredada($this->asignaturaId, $this->lunes);
        $this->unidad = [];

        foreach (array_keys($this->dias()) as $fecha) {
            $actual = $apuntes->get($fecha)?->unidad_didactica_id ?? $actual;
            $this->unidad[$fecha] = $actual === null ? '' : (string) $actual;
        }
    }

    /** Que la asignatura siga siendo del horario abierto; devuelve los días que se ven. */
    private function comprobarAcceso(): array
    {
        $asignatura = Asignatura::find($this->asignaturaId);

        if (! $asignatura || ! $this->esDelHorarioAbierto($asignatura)) {
            abort(404);
        }

        return $this->dias();
    }

    /**
     * Guarda el cuadro que se acaba de dejar. Solo vale para los días que se ven; un día con
     * los dos cuadros vacíos no se guarda (y si estaba guardado, se borra).
     */
    private function guardar(string $fecha, string $campo): void
    {
        $dias = $this->comprobarAcceso();

        if (! isset($dias[$fecha])) {
            return;
        }

        $validador = Validator::make(
            [$campo => [$fecha => $this->{$campo}[$fecha] ?? '']],
            ["{$campo}.{$fecha}" => ['nullable', 'string', 'max:'.AgendaDia::MAXIMO_TEXTO]],
            [],
            ["{$campo}.{$fecha}" => $campo === 'previsto' ? __('Previsto') : __('Realizado')],
        );

        if ($validador->fails()) {
            $this->addError("{$campo}.{$fecha}", $validador->errors()->first());

            return;
        }

        $this->resetErrorBag("{$campo}.{$fecha}");

        $previsto = trim((string) ($this->previsto[$fecha] ?? ''));
        $realizado = trim((string) ($this->realizado[$fecha] ?? ''));
        $apunte = AgendaDia::where('asignatura_id', $this->asignaturaId)->whereDate('fecha', $fecha)->first();

        if ($previsto === '' && $realizado === '' && $apunte?->unidad_didactica_id === null) {
            $apunte?->delete();

            return;
        }

        $datos = [
            'previsto'  => $previsto === '' ? null : $previsto,
            'realizado' => $realizado === '' ? null : $realizado,
        ];

        // Las sesiones se guardan la primera vez que se apunta el día, con las que tiene en
        // el horario semanal; después ya no cambian aunque cambie el horario.
        $apunte
            ? $apunte->update($datos)
            : AgendaDia::create($datos + ['asignatura_id' => $this->asignaturaId, 'fecha' => $fecha, 'sesiones' => $dias[$fecha]]);
    }

    private function esDelHorarioAbierto(Asignatura $asignatura): bool
    {
        return $asignatura->horario_id == session('horario_actual_id') && (bool) $asignatura->horario?->esDeProfesor();
    }

    /** [día de la semana ISO => sesiones de la asignatura ese día en el horario semanal]. */
    private function sesionesRejilla(): array
    {
        return HorarioSesion::where('asignatura_id', $this->asignaturaId)
            ->selectRaw('dia_semana, count(*) as total')
            ->groupBy('dia_semana')
            ->pluck('total', 'dia_semana')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /** Los días apuntados de la semana que se ve, por fecha 'Y-m-d'. */
    private function apuntesSemana()
    {
        $lunes = Carbon::parse($this->lunes);

        return AgendaDia::where('asignatura_id', $this->asignaturaId)
            ->whereBetween('fecha', [$lunes->format('Y-m-d'), $lunes->copy()->addDays(6)->format('Y-m-d')])
            ->get()
            ->keyBy(fn (AgendaDia $dia) => $dia->fecha->format('Y-m-d'));
    }

    /**
     * ['Y-m-d' => sesiones] de los días de la semana que se ven, en orden: los que tienen
     * clase en el horario semanal y los que ya tienen algo apuntado. En un día apuntado
     * mandan las sesiones guardadas.
     */
    private function dias(): array
    {
        $lunes = Carbon::parse($this->lunes);
        $rejilla = $this->sesionesRejilla();
        $apuntes = $this->apuntesSemana();
        $dias = [];

        for ($i = 0; $i < 7; $i++) {
            $fecha = $lunes->copy()->addDays($i);
            $clave = $fecha->format('Y-m-d');

            if ($apuntes->has($clave)) {
                $dias[$clave] = $apuntes->get($clave)->sesiones;
            } elseif (isset($rejilla[$fecha->dayOfWeekIso])) {
                $dias[$clave] = $rejilla[$fecha->dayOfWeekIso];
            }
        }

        return $dias;
    }

    public function render()
    {
        // También al cambiar de semana: el horario abierto puede haber cambiado en otra pestaña.
        $dias = $this->comprobarAcceso();
        $asignatura = Asignatura::with(['modulo', 'unidadesDidacticas'])->find($this->asignaturaId);
        $lunes = Carbon::parse($this->lunes);
        $hasta = $lunes->copy()->addDays(6);
        $hoy = Carbon::today()->format('Y-m-d');
        $noLectivos = DiaNoLectivo::delHorario($asignatura->horario_id, $lunes->format('Y-m-d'), $hasta->format('Y-m-d'));

        // Las sesiones lectivas de la semana, y las que quedan de hoy (incluido) al domingo.
        $lectivos = array_diff_key($dias, $noLectivos);
        $quedan = array_filter($lectivos, fn ($fecha) => $fecha >= $hoy, ARRAY_FILTER_USE_KEY);

        return view('livewire.agenda.semana', [
            'asignatura'       => $asignatura,
            'dias'             => $dias,
            'noLectivos'       => $noLectivos,
            'sesionesSemana'   => array_sum($lectivos),
            'sesionesQuedan'   => array_sum($quedan),
            'desde'            => $lunes,
            'hasta'            => $hasta,
            'hoy'              => $hoy,
            'unidades'         => $asignatura->unidadesDidacticas,
            'impartidas'       => AgendaDia::impartidasPorUnidad($this->asignaturaId),
        ]);
    }
}

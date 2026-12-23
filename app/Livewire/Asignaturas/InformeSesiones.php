<?php

namespace App\Livewire\Asignaturas;

use App\Models\AgendaDia;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\DiaNoLectivo;
use App\Models\Horario;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Las sesiones de las asignaturas de un horario de profesor entre dos fechas: las totales
 * (las de los días de clase, como en la agenda), las consumidas (las de los días con algo en
 * realizado) y las disponibles (totales − consumidas). Las de los días no lectivos no cuentan
 * en ninguna. Se recalcula al cambiar las fechas o la asignatura.
 *
 * Desde el botón de la lista se ven todas o una; desde la fila de una asignatura, solo esa.
 */
class InformeSesiones extends Component
{
    /** Lo más largo que puede ser el periodo, en días: también evita contar siglos por un año mal tecleado. */
    const MAXIMO_DIAS = 731;

    public bool $abrir = false;

    /** La asignatura de la fila desde la que se abrió; null si se abrió desde el botón de la lista. */
    #[Locked]
    public ?int $asignaturaFija = null;

    /** La elegida en el filtro; 0 son todas. Si hay asignatura fija, no se usa. */
    public $asignaturaId = 0;

    public string $desde = '';

    public string $hasta = '';

    #[On('abrir-informe-sesiones')]
    public function mostrar($id = null): void
    {
        $horario = $this->horarioDeProfesor();

        if (! $horario) {
            return;
        }

        $fija = null;

        if ($id !== null) {
            $fija = (int) Asignatura::where('horario_id', $horario->id)->whereKey((int) $id)->value('id');

            if (! $fija) {
                return;
            }
        }

        $this->asignaturaFija = $fija;
        $this->asignaturaId = $fija ?? 0;

        // Las fechas del curso en el que cae hoy; sin curso, de hoy al domingo.
        $curso = Curso::actual($horario->id);
        $this->desde = $curso ? $curso->fecha_inicio->toDateString() : Carbon::today()->toDateString();
        $this->hasta = $curso ? $curso->fecha_fin->toDateString() : Carbon::today()->endOfWeek(Carbon::SUNDAY)->toDateString();

        $this->resetValidation();
        $this->abrir = true;
    }

    /** Hasta se pone como desde si está vacío o queda antes. */
    public function updatedDesde($valor): void
    {
        if ($valor !== '' && ($this->hasta === '' || $this->hasta < $valor)) {
            $this->hasta = $valor;
        }

        $this->comprobarFechas();
    }

    public function updatedHasta(): void
    {
        $this->comprobarFechas();
    }

    public function cerrar(): void
    {
        $this->abrir = false;
    }

    /** Pone los errores de las fechas que se acaban de cambiar. */
    private function comprobarFechas(): void
    {
        $this->resetValidation();

        foreach ($this->erroresFechas() as $campo => $mensaje) {
            $this->addError($campo, $mensaje);
        }
    }

    /** @return array<string, string> [campo => mensaje]; vacío si las fechas valen. */
    private function erroresFechas(): array
    {
        $validador = Validator::make(
            ['desde' => $this->desde, 'hasta' => $this->hasta],
            [
                'desde' => ['required', 'date_format:Y-m-d'],
                'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            ],
            [
                'required'       => 'Debe rellenar :attribute',
                'date_format'    => 'La fecha :attribute no es válida',
                'after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde',
            ],
            ['desde' => __('desde'), 'hasta' => __('hasta')],
        );

        if ($validador->fails()) {
            return array_map(fn ($mensajes) => $mensajes[0], $validador->errors()->messages());
        }

        if (Carbon::parse($this->desde)->diffInDays(Carbon::parse($this->hasta)) >= self::MAXIMO_DIAS) {
            return ['hasta' => __('El periodo no puede pasar de dos años.')];
        }

        return [];
    }

    /** El horario abierto, si es de profesor: la agenda solo existe en esos. */
    private function horarioDeProfesor(): ?Horario
    {
        $horario = Horario::find(session('horario_actual_id'));

        return $horario?->esDeProfesor() ? $horario : null;
    }

    public function render()
    {
        $horario = $this->abrir ? $this->horarioDeProfesor() : null;
        $asignaturas = $horario
            ? Asignatura::with('modulo')->where('horario_id', $horario->id)->orderBy('nombre')->orderBy('id')->get()
            : collect();
        $filtro = $this->asignaturaFija ?? (int) $this->asignaturaId;
        $elegidas = $filtro ? $asignaturas->where('id', $filtro) : $asignaturas;
        $filas = [];
        $diasNoLectivos = null;

        // Con las fechas mal no se cuenta nada; los errores los pone comprobarFechas() al cambiarlas.
        if ($horario && $this->erroresFechas() === []) {
            $noLectivos = DiaNoLectivo::delHorario($horario->id, $this->desde, $this->hasta);
            $diasNoLectivos = count($noLectivos);
            $ids = $elegidas->pluck('id')->all();
            $sesiones = AgendaDia::sesionesPorDia($ids, $this->desde, $this->hasta);

            // Las consumidas: las de los días lectivos con algo en realizado.
            $consumidas = AgendaDia::whereIn('asignatura_id', $ids)
                ->whereBetween('fecha', [$this->desde, $this->hasta])
                ->get()
                ->filter(fn (AgendaDia $dia) => $dia->tieneRealizado() && ! isset($noLectivos[$dia->fecha->toDateString()]))
                ->groupBy('asignatura_id')
                ->map(fn ($dias) => $dias->sum('sesiones'));

            foreach ($elegidas as $asignatura) {
                $totales = array_sum(array_diff_key($sesiones[$asignatura->id], $noLectivos));
                $usadas = (int) ($consumidas[$asignatura->id] ?? 0);

                $filas[] = [
                    'asignatura'  => $asignatura,
                    'disponibles' => $totales - $usadas,
                    'consumidas'  => $usadas,
                    'totales'     => $totales,
                ];
            }
        }

        return view('livewire.asignaturas.informe-sesiones', [
            'asignaturas'    => $asignaturas,
            'filas'          => $filas,
            'conTotal'       => ! $filtro && count($filas) > 0,
            'diasNoLectivos' => $diasNoLectivos,
        ]);
    }
}

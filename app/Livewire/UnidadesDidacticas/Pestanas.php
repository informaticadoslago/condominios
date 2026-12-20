<?php

namespace App\Livewire\UnidadesDidacticas;

use App\Models\AgendaDia;
use App\Models\Asignatura;
use App\Models\Prueba;
use App\Models\UnidadDidactica;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Las unidades didácticas de una asignatura de un horario de profesor, una pestaña por UD:
 * lo que se quiere dar en ella, sus sesiones previstas y su peso en la evaluación, que se
 * guardan al salir del cuadro, y las sesiones impartidas según la agenda.
 */
class Pestanas extends Component
{
    #[Locked]
    public int $asignaturaId;

    /** [id de la UD => valor], tal como se ve en los cuadros. */
    public array $contenido = [];

    public array $sesiones = [];

    public array $peso = [];

    public function mount(Asignatura $asignatura)
    {
        // Solo asignaturas del horario abierto, y solo si es de profesor.
        abort_unless($this->esDelHorarioAbierto($asignatura), 404);

        $this->asignaturaId = $asignatura->id;

        foreach (UnidadDidactica::where('asignatura_id', $asignatura->id)->orderBy('numero')->get() as $unidad) {
            $this->contenido[$unidad->id] = (string) $unidad->contenido;
            $this->sesiones[$unidad->id] = $unidad->sesiones === null ? '' : (string) $unidad->sesiones;
            $this->peso[$unidad->id] = Prueba::numero($unidad->peso);
        }
    }

    public function updatedContenido($valor, $id): void
    {
        $this->guardar((int) $id, 'contenido');
    }

    public function updatedSesiones($valor, $id): void
    {
        $this->guardar((int) $id, 'sesiones');
    }

    public function updatedPeso($valor, $id): void
    {
        $this->guardar((int) $id, 'peso');
    }

    private function guardar(int $id, string $campo): void
    {
        $this->comprobarAcceso();

        $unidad = UnidadDidactica::where('asignatura_id', $this->asignaturaId)->find($id);

        if (! $unidad) {
            return;
        }

        $valor = $this->{$campo}[$id] ?? '';
        $valor = is_string($valor) ? trim($valor) : $valor;

        // El peso se escribe con coma decimal.
        if ($campo === 'peso' && is_string($valor)) {
            $valor = str_replace(',', '.', $valor);
        }

        $reglas = [
            'contenido' => ['nullable', 'string', 'max:'.UnidadDidactica::MAXIMO_CONTENIDO],
            'sesiones'  => ['nullable', 'integer', 'min:0', 'max:999'],
            'peso'      => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];

        $validador = Validator::make(
            [$campo => $valor],
            [$campo => $reglas[$campo]],
            [],
            [$campo => ['contenido' => __('Contenido'), 'sesiones' => __('Sesiones'), 'peso' => __('Peso')][$campo]],
        );

        if ($validador->fails()) {
            $this->addError("{$campo}.{$id}", $validador->errors()->first());

            return;
        }

        $this->resetErrorBag("{$campo}.{$id}");

        $unidad->update([$campo => $valor === '' ? null : $valor]);

        if ($campo === 'peso') {
            $this->peso[$id] = Prueba::numero($unidad->peso);
        }
    }

    /** Que la asignatura siga siendo del horario abierto (puede haberse cambiado en otra pestaña). */
    private function comprobarAcceso(): void
    {
        $asignatura = Asignatura::find($this->asignaturaId);

        if (! $asignatura || ! $this->esDelHorarioAbierto($asignatura)) {
            abort(404);
        }
    }

    private function esDelHorarioAbierto(Asignatura $asignatura): bool
    {
        return $asignatura->horario_id == session('horario_actual_id') && (bool) $asignatura->horario?->esDeProfesor();
    }

    public function render()
    {
        $this->comprobarAcceso();
        $asignatura = Asignatura::with(['modulo', 'unidadesDidacticas'])->find($this->asignaturaId);

        return view('livewire.unidades-didacticas.pestanas', [
            'asignatura' => $asignatura,
            'unidades'   => $asignatura->unidadesDidacticas,
            'impartidas' => AgendaDia::impartidasPorUnidad($this->asignaturaId),
        ]);
    }
}

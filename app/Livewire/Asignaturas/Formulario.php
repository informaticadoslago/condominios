<?php

namespace App\Livewire\Asignaturas;

use App\Models\Asignatura;
use App\Models\Horario;
use App\Models\Modulo;
use App\Models\UnidadDidactica;
use App\Rules\NombreAsignaturaUnico;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;

class Formulario extends Component
{
    public bool $abrir = false;
    public ?int $itemId = null;

    public string $nombre = '';
    public $modulo_id = '';
    public string $aula = '';

    /** Cuántas unidades didácticas tiene (solo en horarios de profesor). */
    public $unidades = '';

    protected function rules()
    {
        return [
            'unidades' => ['nullable', 'integer', 'min:0', 'max:'.UnidadDidactica::MAXIMO_UNIDADES],
            'nombre' => [
                'required', 'string', 'max:100',
                new NombreAsignaturaUnico(session('horario_actual_id'), $this->modulo_id ?: null, $this->itemId),
            ],
            'modulo_id' => [
                'nullable',
                Rule::exists('modulos', 'id')->where('horario_id', session('horario_actual_id')),
            ],
            'aula' => ['nullable', 'string', 'max:10'],
        ];
    }

    protected function messages()
    {
        return [
            'required'  => 'Debe rellenar :attribute',
            'unidades.integer' => __('Las unidades didácticas tienen que ser un número entero'),
            'unidades.min' => __('Las unidades didácticas no pueden ser menos de 0'),
            'unidades.max' => __('Como mucho :max unidades didácticas'),
            'max'       => 'Máxima longitud de :attribute = :max',
            'exists'    => 'El módulo no es válido',
        ];
    }

    protected function validationAttributes()
    {
        return [
            'nombre'    => __('nombre'),
            'modulo_id' => __('módulo'),
            'aula'      => __('aula'),
        ];
    }

    #[On('abrir-crear-asignatura')]
    public function crear()
    {
        $this->reset(['itemId', 'nombre', 'modulo_id', 'aula', 'unidades']);
        $this->resetValidation();
        $this->abrir = true;
    }

    #[On('asignatura-editar')]
    public function editar($id)
    {
        $item = Asignatura::where('horario_id', session('horario_actual_id'))->find($id);
        if (! $item) {
            return;
        }
        $this->itemId = $item->id;
        $this->nombre = $item->nombre;
        $this->modulo_id = $item->modulo_id ?? '';
        $this->aula = $item->aula ?? '';
        $this->unidades = (string) $item->unidadesDidacticas()->count();
        $this->resetValidation();
        $this->abrir = true;
    }

    public function guardar()
    {
        // Solo asignaturas del horario abierto: el id lo manda el navegador.
        if ($this->itemId && ! Asignatura::where('horario_id', session('horario_actual_id'))->whereKey($this->itemId)->exists()) {
            return;
        }

        $data = $this->validate();
        $unidades = $this->conUnidades() ? (int) $data['unidades'] : null;
        unset($data['unidades']);
        $data['nombre'] = trim($data['nombre']);
        $data['modulo_id'] = $data['modulo_id'] ?: null;
        $data['aula'] = trim($data['aula']) !== '' ? mb_strtoupper(trim($data['aula'])) : null;

        // Las UD que sobran se borran, pero no si tienen algo escrito o están marcadas en la agenda.
        if ($unidades !== null && $this->itemId) {
            $sobrante = UnidadDidactica::where('asignatura_id', $this->itemId)
                ->where('numero', '>', $unidades)
                ->orderBy('numero')
                ->get()
                ->first(fn (UnidadDidactica $unidad) => $unidad->tieneDatos());

            if ($sobrante) {
                $this->addError('unidades', __('No se puede bajar a :n: la :ud tiene algo escrito o está marcada en la agenda.', ['n' => $unidades, 'ud' => $sobrante->nombre()]));

                return;
            }
        }

        DB::transaction(function () use ($data, $unidades) {
            if ($this->itemId) {
                Asignatura::whereKey($this->itemId)->update($data);
                $asignaturaId = $this->itemId;
            } else {
                $data['horario_id'] = session('horario_actual_id');
                $asignaturaId = Asignatura::create($data)->id;
            }

            if ($unidades !== null) {
                $this->ajustarUnidades($asignaturaId, $unidades);
            }
        });

        $this->dispatch('toast-success', ['title' => $this->itemId ? __('Asignatura modificada') : __('Asignatura creada')]);

        $this->dispatch('asignatura-guardado');
        $this->cerrar();
    }

    /** Deja la asignatura con las UD de la 1 a la $total: crea las que faltan y borra las que sobran. */
    private function ajustarUnidades(int $asignaturaId, int $total): void
    {
        UnidadDidactica::where('asignatura_id', $asignaturaId)->where('numero', '>', $total)->delete();

        $hay = UnidadDidactica::where('asignatura_id', $asignaturaId)->pluck('numero')->all();

        for ($numero = 1; $numero <= $total; $numero++) {
            if (! in_array($numero, $hay, true)) {
                UnidadDidactica::create(['asignatura_id' => $asignaturaId, 'numero' => $numero]);
            }
        }
    }

    /** Las UD solo van en los horarios de profesor. */
    private function conUnidades(): bool
    {
        return (bool) Horario::find(session('horario_actual_id'))?->esDeProfesor();
    }

    public function cerrar()
    {
        $this->abrir = false;
    }

    public function render()
    {
        return view('livewire.asignaturas.formulario', [
            'modulos' => Modulo::where('horario_id', session('horario_actual_id'))->orderBy('nombre')->get(),
            'conUnidades' => $this->conUnidades(),
        ]);
    }
}

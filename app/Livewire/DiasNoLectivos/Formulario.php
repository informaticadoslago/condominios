<?php

namespace App\Livewire\DiasNoLectivos;

use App\Models\Curso;
use App\Models\DiaNoLectivo;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Formulario extends Component
{
    #[Locked]
    public int $cursoId;

    public bool $abrir = false;
    public ?int $itemId = null;

    public string $fecha_inicio = '';
    public string $fecha_fin = '';
    public string $descripcion = '';

    protected function rules()
    {
        return [
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin'    => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'descripcion'  => ['required', 'string', 'max:100'],
        ];
    }

    protected function messages()
    {
        return [
            'required'       => 'Debe rellenar :attribute',
            'max'            => 'Máxima longitud de :attribute = :max',
            'date'           => 'La fecha :attribute no es válida',
            'after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde',
        ];
    }

    protected function validationAttributes()
    {
        return [
            'fecha_inicio' => __('desde'),
            'fecha_fin'    => __('hasta'),
            'descripcion'  => __('descripción'),
        ];
    }

    /** Un festivo suelto es lo más corriente: hasta se pone como desde si está vacío o queda antes. */
    public function updatedFechaInicio($valor): void
    {
        if ($valor !== '' && ($this->fecha_fin === '' || $this->fecha_fin < $valor)) {
            $this->fecha_fin = $valor;
        }
    }

    #[On('abrir-crear-dia-no-lectivo')]
    public function crear()
    {
        $this->reset(['itemId', 'fecha_inicio', 'fecha_fin', 'descripcion']);
        $this->resetValidation();
        $this->abrir = true;
    }

    #[On('dia-no-lectivo-editar')]
    public function editar($id)
    {
        $item = DiaNoLectivo::where('curso_id', $this->cursoId)->find($id);
        if (! $item) {
            return;
        }
        $this->itemId = $item->id;
        $this->fecha_inicio = $item->fecha_inicio->toDateString();
        $this->fecha_fin = $item->fecha_fin->toDateString();
        $this->descripcion = $item->descripcion;
        $this->resetValidation();
        $this->abrir = true;
    }

    public function guardar()
    {
        $data = $this->validate();
        $data['descripcion'] = trim($data['descripcion']);
        $curso = Curso::where('horario_id', session('horario_actual_id'))->find($this->cursoId);

        if (! $curso || ($this->itemId && ! DiaNoLectivo::where('curso_id', $curso->id)->whereKey($this->itemId)->exists())) {
            return;
        }

        if ($data['fecha_inicio'] < $curso->fecha_inicio->toDateString() || $data['fecha_fin'] > $curso->fecha_fin->toDateString()) {
            $this->addError('fecha_inicio', __('Las fechas deben estar dentro de las del curso (:inicio – :fin).', [
                'inicio' => $curso->fecha_inicio->format('d/m/Y'),
                'fin'    => $curso->fecha_fin->format('d/m/Y'),
            ]));

            return;
        }

        if (DiaNoLectivo::seSolapa($curso->id, $data['fecha_inicio'], $data['fecha_fin'], $this->itemId)) {
            $this->addError('fecha_inicio', __('Las fechas se solapan con las de otro periodo no lectivo del curso.'));

            return;
        }

        if ($this->itemId) {
            DiaNoLectivo::whereKey($this->itemId)->update($data);
            $this->dispatch('toast-success', ['title' => __('Periodo no lectivo modificado')]);
        } else {
            DiaNoLectivo::create($data + ['curso_id' => $curso->id]);
            $this->dispatch('toast-success', ['title' => __('Periodo no lectivo creado')]);
        }

        $this->dispatch('dia-no-lectivo-guardado');
        $this->cerrar();
    }

    public function cerrar()
    {
        $this->abrir = false;
    }

    public function render()
    {
        return view('livewire.dias-no-lectivos.formulario');
    }
}

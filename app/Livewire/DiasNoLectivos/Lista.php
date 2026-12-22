<?php

namespace App\Livewire\DiasNoLectivos;

use App\Livewire\ListaComponent;
use App\Models\Curso;
use App\Models\DiaNoLectivo;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * Días no lectivos de un curso de un horario de profesor: periodos de una fecha a otra.
 * No llevan estado: nada los usa, así que se borran sin más (con confirmación).
 */
class Lista extends ListaComponent
{
    #[Locked]
    public int $cursoId;

    public function mount(Curso $curso)
    {
        // Solo cursos del horario abierto, y solo si es de profesor.
        abort_unless(
            $curso->horario_id == session('horario_actual_id') && $curso->horario?->esDeProfesor(),
            404
        );

        $this->cursoId   = $curso->id;
        $this->sort      = 'fecha_inicio';
        $this->direction = 'asc';
    }

    #[On('dia-no-lectivo-guardado')]
    public function refrescar()
    {
        // el evento fuerza el re-render de la lista
    }

    protected function columnasOrdenables(): ?array
    {
        return ['fecha_inicio', 'fecha_fin', 'descripcion'];
    }

    public function columnasDisponibles(): array
    {
        return [
            'fecha_inicio' => __('Desde'),
            'fecha_fin'    => __('Hasta'),
            'descripcion'  => __('Descripción'),
        ];
    }

    /** El periodo, solo si es de este curso y el curso es del horario abierto. */
    private function periodo($id): ?DiaNoLectivo
    {
        return DiaNoLectivo::where('curso_id', $this->cursoId)
            ->whereHas('curso', fn ($q) => $q->where('horario_id', session('horario_actual_id')))
            ->find($id);
    }

    public function confirmarBorrar($id): void
    {
        if (! $this->periodo($id)) {
            return;
        }

        $this->dispatch('swalConfirm', [
            'title'              => __('¿Borrar el periodo no lectivo?'),
            'text'               => __('Esos días volverán a ser de clase. No se puede deshacer.'),
            'icon'               => 'warning',
            'showCancelButton'   => true,
            'confirmButtonColor' => '#d33',
            'cancelButtonColor'  => '#f1c40f',
            'confirmButtonText'  => __('Sí, borrar'),
            'cancelButtonText'   => __('Cancelar'),
            'confirmCallback'    => 'ejecutarBorrarDiaNoLectivo',
            'id'                 => $id,
        ]);
    }

    #[On('ejecutarBorrarDiaNoLectivo')]
    public function borrar($id): void
    {
        if ($periodo = $this->periodo($id)) {
            $periodo->delete();
            $this->dispatch('toast-success', ['title' => __('Periodo no lectivo borrado')]);
        }
    }

    public function render()
    {
        $search = trim($this->search ?? '');

        $items = DiaNoLectivo::where('curso_id', $this->cursoId)
            ->when($search, fn ($q) => $q->where('descripcion', 'like', "%{$search}%"))
            ->orderBy($this->sort, $this->direction)
            ->orderBy('id')
            ->paginate($this->lineasXPagina);

        return view('livewire.dias-no-lectivos.lista', [
            'items' => $items,
            'curso' => Curso::find($this->cursoId),
        ]);
    }
}

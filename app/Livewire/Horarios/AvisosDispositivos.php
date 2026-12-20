<?php

namespace App\Livewire\Horarios;

use App\Models\HorarioAvisoDispositivo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Configuración avisos" del horario semanal: a qué dispositivos del usuario van los
 * avisos de sesión de este horario (las campanas de Editar). Con "Todos", a todos,
 * también a los que añada después; si no, solo a los marcados, y uno nuevo no recibe
 * nada hasta que se marque. Sin ninguno marcado, ese horario no avisa.
 */
class AvisosDispositivos extends Component
{
    public bool $abrir = false;

    #[Locked]
    public int $horarioId;

    public bool $todos = true;

    /** Ids (como texto, los da así el wire:model de los checkbox) de los dispositivos marcados. */
    public array $marcados = [];

    public function mount(): void
    {
        $this->horarioId = (int) session('horario_actual_id');
    }

    #[Computed]
    public function dispositivos()
    {
        return Auth::user()->pushSubscriptions()->orderBy('created_at')->get();
    }

    #[On('abrir-avisos-dispositivos')]
    public function abrirModal(): void
    {
        $this->horarioId = (int) session('horario_actual_id');
        unset($this->dispositivos);

        $guardados = HorarioAvisoDispositivo::where('user_id', Auth::id())
            ->where('horario_id', $this->horarioId)
            ->pluck('push_subscription_id');

        $this->todos = $guardados->isEmpty();
        $this->marcados = $this->todos ? $this->idsDispositivos() : $guardados->filter()->map(fn ($id) => (string) $id)->values()->all();

        $this->abrir = true;
    }

    /** "Todos" los marca todos; al quitarlo se quedan todos sin marcar. */
    public function updatedTodos(): void
    {
        $this->marcados = $this->todos ? $this->idsDispositivos() : [];
    }

    private function idsDispositivos(): array
    {
        return $this->dispositivos->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function guardar(): void
    {
        $this->comprobarHorario();

        $marcados = $this->dispositivos->pluck('id')->intersect(array_map('intval', $this->marcados))->values();

        DB::transaction(function () use ($marcados) {
            HorarioAvisoDispositivo::where('user_id', Auth::id())->where('horario_id', $this->horarioId)->delete();

            if (! $this->todos) {
                // La fila sin dispositivo (null) es la que dice que no es "Todos".
                foreach ([null, ...$marcados] as $id) {
                    HorarioAvisoDispositivo::create([
                        'user_id' => Auth::id(),
                        'horario_id' => $this->horarioId,
                        'push_subscription_id' => $id,
                    ]);
                }
            }
        });

        $this->dispatch('toast-success', ['title' => __('Configuración de avisos guardada')]);
        $this->cerrar();
    }


    /**
     * El horario del formulario tiene que ser el abierto: puede haberse cambiado de horario
     * en otra pestaña con este formulario aún abierto.
     */
    private function comprobarHorario(): void
    {
        abort_unless(isset($this->horarioId) && $this->horarioId === (int) session('horario_actual_id'), 404);
    }

    public function cerrar(): void
    {
        $this->abrir = false;
    }

    public function render()
    {
        return view('livewire.horarios.avisos-dispositivos');
    }
}

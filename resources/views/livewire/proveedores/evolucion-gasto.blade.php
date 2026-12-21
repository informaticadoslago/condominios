<x-dosl.dialog-modal wire:model.live="abrir" class="backdrop-blur" maxWidth="5xl">
    <x-slot name="title">
        {{ __('Evolución del gasto') }}@if ($proveedor) — <span class="mayusculas">{{ $proveedor->persona->nombreCompleto }}</span>@endif
    </x-slot>

    <x-slot name="content">
        @include('livewire.parciales.evolucion-gasto', [
            'prefijoId' => 'btn-evolucion-proveedor',
            'sinDatos'  => __('No hay facturas en este periodo.'),
        ])
    </x-slot>
</x-dosl.dialog-modal>

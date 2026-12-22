<x-dosl.dialog-modal wire:model.live="abrir" class="backdrop-blur" maxWidth="lg">
    <x-slot name="title">
        {{ $itemId ? __('Modificar periodo no lectivo') : __('Nuevo periodo no lectivo') }}
    </x-slot>

    <x-slot name="content">
        <div>
            <x-label for="dnl-fecha-inicio" :value="__('Desde')" />
            {{-- .live: al elegir desde, hasta se rellena con la misma fecha (ver updatedFechaInicio). --}}
            <x-input id="dnl-fecha-inicio" class="block mt-1 w-full" type="date" wire:model.live="fecha_inicio" autofocus />
            <x-input-error for="fecha_inicio" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-label for="dnl-fecha-fin" :value="__('Hasta')" />
            <x-input id="dnl-fecha-fin" class="block mt-1 w-full" type="date" wire:model="fecha_fin" />
            <x-input-error for="fecha_fin" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-label for="dnl-descripcion" :value="__('Descripción')" />
            <x-input id="dnl-descripcion" class="block mt-1 w-full" type="text" wire:model="descripcion" maxlength="100" />
            <x-input-error for="descripcion" class="mt-2" />
        </div>
    </x-slot>

    <x-slot name="footer">
        <x-dosl.boton-cerrar />
        <button type="button" class="btn btn-guardar px-2" wire:click="guardar"
            title="{{ __('Guardar') }}">{{ __('Guardar') }}</button>
    </x-slot>
</x-dosl.dialog-modal>

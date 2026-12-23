@php($L = \App\Services\Horarios\LanzadorExportacionHorario::class)
<x-dosl.dialog-modal wire:model.live="abrir" maxWidth="lg">
    <x-slot name="title">
        {{ __('Exportar horario') }}
    </x-slot>

    <x-slot name="content">
        <p class="mb-4 font-medium text-gray-900 dark:text-gray-100">{{ $nombreHorario }}</p>

        @if ($estado === $L::EN_CURSO)
            <div id="exportacion-en-curso" class="flex items-center text-gray-600 dark:text-gray-300"
                @if ($abrir) wire:poll.2s="comprobar" @endif>
                <i class="fa-solid fa-spinner fa-spin mr-2"></i>{{ __('Exportando el horario…') }}
            </div>
        @elseif ($estado === $L::TERMINADA)
            <div id="exportacion-terminada" class="text-green-700 dark:text-green-400">
                <i class="fa-solid fa-circle-check mr-2"></i>{{ __('Exportación terminada. Ya puedes descargar el ZIP.') }}
            </div>
        @else
            @if ($estado === $L::FALLIDA)
                <div id="exportacion-fallida" class="mb-4 text-red-600 dark:text-red-400">
                    <p class="mb-2"><i class="fa-solid fa-circle-exclamation mr-2"></i>{{ __('La exportación ha fallado:') }}</p>
                    <ul class="list-disc ml-5">
                        @foreach ($errores as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div>
                <x-label for="contrasena-exportacion-horario" :value="__('Contraseña del ZIP')" />
                <x-input id="contrasena-exportacion-horario" class="block mt-1 w-full" type="password"
                    wire:model="contrasena" wire:keydown.enter="exportar" autocomplete="new-password" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('Se pedirá al importarlo. Si la dejas vacía, se usa la de las copias de seguridad.') }}
                </p>
            </div>
        @endif
    </x-slot>

    <x-slot name="footer">
        <x-dosl.boton-cerrar accion="cerrar" />
        @if ($estado === '' || $estado === $L::FALLIDA)
            <button type="button" id="btn-exportar-zip" class="btn btn-guardar px-2" wire:click="exportar"
                wire:loading.attr="disabled" title="{{ __('Exportar') }}"><i class="fa-solid fa-file-export mr-1"></i>{{ __('Exportar') }}</button>
        @elseif ($estado === $L::TERMINADA)
            <button type="button" id="btn-descargar-exportacion" class="btn btn-guardar px-2" wire:click="descargar"
                title="{{ __('Descargar') }}"><i class="fa-solid fa-download mr-1"></i>{{ __('Descargar') }}</button>
        @endif
    </x-slot>
</x-dosl.dialog-modal>

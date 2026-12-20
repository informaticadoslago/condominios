<x-botonera-page>
    <x-slot name="title">
        {{ __('Unidades didácticas') }}
    </x-slot>
    <x-slot name="subtitulo">
        {{ $asignatura->nombreConModulo() }}
    </x-slot>
    <x-slot name="botonera">
        {{-- Mismas clases de caja que x-button, para que mida lo mismo que los demás botones de cabecera. --}}
        <a href="{{ route('asignaturas.index') }}" wire:navigate id="btn-volver-asignaturas"
            class="inline-flex items-center px-4 py-2 border border-transparent rounded-md font-semibold text-xs uppercase tracking-widest btn btn-cerrar"
            title="{{ __('Volver a asignaturas') }}">
            <i class="fa-solid fa-arrow-left mr-1"></i>{{ __('Asignaturas') }}
        </a>
    </x-slot>

    <x-slot name="content">
        <x-dosl.tabla>
            @if ($unidades->isEmpty())
                <p class="py-3 px-6">{{ __('Esta asignatura no tiene unidades didácticas: ponga cuántas tiene en el formulario de la asignatura.') }}</p>
            @else
                {{-- Las pestañas se cambian en el navegador: todas están en la página y solo se ve una. --}}
                <div x-data="{ activa: {{ $unidades->first()->id }} }">
                    <div class="flex flex-wrap gap-1 px-4 border-b">
                        @foreach ($unidades as $unidad)
                            <button type="button" id="pestana-ud-{{ $unidad->numero }}" wire:key="pestana-ud-{{ $unidad->id }}"
                                x-on:click="activa = {{ $unidad->id }}"
                                x-bind:class="activa === {{ $unidad->id }} ? 'border-indigo-600 text-indigo-700 dark:text-indigo-300' : 'border-transparent text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'"
                                class="px-4 py-3 -mb-px border-b-2 font-semibold">
                                {{ $unidad->nombre() }}
                            </button>
                        @endforeach
                    </div>

                    @foreach ($unidades as $unidad)
                        <div wire:key="panel-ud-{{ $unidad->id }}" id="panel-ud-{{ $unidad->numero }}"
                            x-show="activa === {{ $unidad->id }}" class="px-6 py-4 space-y-4">
                            <div>
                                <x-label for="contenido-{{ $unidad->id }}" :value="__('Lo que quiero dar en esta unidad')" />
                                <textarea id="contenido-{{ $unidad->id }}" rows="14" wire:model.live.blur="contenido.{{ $unidad->id }}"
                                    class="mt-1 w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"></textarea>
                                <x-input-error for="contenido.{{ $unidad->id }}" class="mt-1" />
                            </div>
                            <div class="flex flex-wrap items-start gap-6">
                                <div>
                                    <x-label for="sesiones-{{ $unidad->id }}" :value="__('Sesiones previstas')" />
                                    <x-input id="sesiones-{{ $unidad->id }}" type="text" inputmode="numeric" class="mt-1 w-24 !h-10 !px-3 !text-base"
                                        wire:model.live.blur="sesiones.{{ $unidad->id }}" />
                                    <x-input-error for="sesiones.{{ $unidad->id }}" class="mt-1" />
                                </div>
                                <div>
                                    <x-label for="peso-{{ $unidad->id }}" :value="__('Peso en la evaluación (%)')" />
                                    <x-input id="peso-{{ $unidad->id }}" type="text" inputmode="decimal" class="mt-1 w-24 !h-10 !px-3 !text-base"
                                        wire:model.live.blur="peso.{{ $unidad->id }}" />
                                    <x-input-error for="peso.{{ $unidad->id }}" class="mt-1" />
                                </div>
                                <div id="impartidas-ud-{{ $unidad->numero }}">
                                    <span class="block font-medium text-sm text-gray-700 dark:text-gray-300">{{ __('Sesiones impartidas') }}</span>
                                    <span class="block mt-3 text-base">{{ $impartidas[$unidad->id] ?? 0 }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-dosl.tabla>
    </x-slot>
</x-botonera-page>

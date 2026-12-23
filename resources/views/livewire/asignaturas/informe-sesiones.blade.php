<x-dosl.dialog-modal wire:model.live="abrir" class="backdrop-blur" maxWidth="2xl">
    <x-slot name="title">
        {{ __('Sesiones') }}
    </x-slot>

    <x-slot name="content">
        {{-- Al cambiar las fechas o la asignatura se recalcula solo. Abierto desde la fila de una
             asignatura, el filtro queda en esa y no se puede cambiar. --}}
        <div class="flex flex-wrap items-end gap-4">
            <div>
                <x-label for="informe-sesiones-desde" :value="__('Desde')" />
                <x-input id="informe-sesiones-desde" class="block mt-1" type="date" wire:model.live="desde" />
            </div>
            <div>
                <x-label for="informe-sesiones-hasta" :value="__('Hasta')" />
                <x-input id="informe-sesiones-hasta" class="block mt-1" type="date" wire:model.live="hasta" />
            </div>
            <div>
                <x-label for="informe-sesiones-asignatura" :value="__('Asignatura')" />
                <select id="informe-sesiones-asignatura" wire:model.live="asignaturaId" @disabled($asignaturaFija)
                    class="block mt-1 disabled:opacity-50 disabled:cursor-not-allowed">
                    @unless ($asignaturaFija)
                        <option value="0">{{ __('Todas') }}</option>
                    @endunless
                    @foreach ($asignaturas as $asignatura)
                        @if (! $asignaturaFija || $asignatura->id === $asignaturaFija)
                            <option value="{{ $asignatura->id }}">{{ $asignatura->nombreConModulo() }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            @if ($diasNoLectivos !== null)
                {{-- Días naturales de los periodos no lectivos entre las dos fechas. --}}
                <div id="informe-sesiones-no-lectivos" class="py-2 font-semibold">
                    {{ __('No lectivos') }}: {{ trans_choice(':n día|:n días', $diasNoLectivos, ['n' => $diasNoLectivos]) }}
                </div>
            @endif
        </div>
        <x-input-error for="desde" class="mt-2" />
        <x-input-error for="hasta" class="mt-2" />

        @if (count($filas))
            {{-- Las sesiones de los días no lectivos no cuentan: disponibles + consumidas = totales.
                 En el móvil, cabeceras abreviadas y menos relleno, para que la tabla quepa en vertical. --}}
            <table class="table-striped w-full table-auto text-sm text-left mt-4">
                <thead class="font-medium border-b">
                    <tr>
                        <th class="py-2 px-2 sm:px-4">{{ __('Asignatura') }}</th>
                        <th class="py-2 px-2 sm:px-4 text-right" title="{{ __('Disponibles') }}">
                            <span class="sm:hidden">{{ __('Disp.') }}</span><span class="hidden sm:inline">{{ __('Disponibles') }}</span>
                        </th>
                        <th class="py-2 px-2 sm:px-4 text-right" title="{{ __('Consumidas') }}">
                            <span class="sm:hidden">{{ __('Cons.') }}</span><span class="hidden sm:inline">{{ __('Consumidas') }}</span>
                        </th>
                        <th class="py-2 px-2 sm:px-4 text-right" title="{{ __('Totales') }}">
                            <span class="sm:hidden">{{ __('Tot.') }}</span><span class="hidden sm:inline">{{ __('Totales') }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach ($filas as $fila)
                        <tr wire:key="informe-sesiones-{{ $fila['asignatura']->id }}" id="informe-sesiones-{{ $fila['asignatura']->id }}">
                            <td class="py-2 px-2 sm:px-4">{{ $fila['asignatura']->nombreConModulo() }}</td>
                            <td class="py-2 px-2 sm:px-4 text-right">{{ $fila['disponibles'] }}</td>
                            <td class="py-2 px-2 sm:px-4 text-right">{{ $fila['consumidas'] }}</td>
                            <td class="py-2 px-2 sm:px-4 text-right">{{ $fila['totales'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                @if ($conTotal)
                    <tfoot class="font-semibold border-t">
                        <tr id="informe-sesiones-total">
                            <td class="py-2 px-2 sm:px-4">{{ __('Total') }}</td>
                            <td class="py-2 px-2 sm:px-4 text-right">{{ array_sum(array_column($filas, 'disponibles')) }}</td>
                            <td class="py-2 px-2 sm:px-4 text-right">{{ array_sum(array_column($filas, 'consumidas')) }}</td>
                            <td class="py-2 px-2 sm:px-4 text-right">{{ array_sum(array_column($filas, 'totales')) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        @elseif ($diasNoLectivos !== null)
            <div class="mt-4">{{ __('No se encontraron resultados.') }}</div>
        @endif
    </x-slot>

    <x-slot name="footer">
        <x-dosl.boton-cerrar />
    </x-slot>
</x-dosl.dialog-modal>

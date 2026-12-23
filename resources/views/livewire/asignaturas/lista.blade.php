<x-botonera-page>
    <x-slot name="title">
        {{ __('Asignaturas') }}
    </x-slot>
    <x-slot name="subtitulo">
        {{ __('Asignaturas del horario') }}
    </x-slot>
    <x-slot name="botonera">
        <x-button type="button" class="btn btn-nuevo" id="btn-nuevo-asignatura"
            wire:click="$dispatch('abrir-crear-asignatura')" title="{{ __('Nuevo') }}">
            <i class="fa-solid fa-plus"> </i>{{ __('Nuevo') }}
        </x-button>
        @include('livewire.parciales.boton-acceso-directo')
    </x-slot>

    <x-slot name="content">
        <x-dosl.tabla>
            <x-slot name="botonera">
                @include('livewire.parciales.selector-columnas')
                <x-secondary-button type="button" wire:click="borrarFiltro" title="{{ __('Borrar filtro') }}">
                    <i class="fa-solid fa-filter-circle-xmark mr-1"></i>{{ __('Borrar filtro') }}
                </x-secondary-button>
                @if ($conAlumnos)
                    {{-- Las sesiones de todas las asignaturas entre dos fechas (o de una, eligiéndola). --}}
                    <x-secondary-button type="button" id="btn-informe-sesiones"
                        wire:click="$dispatch('abrir-informe-sesiones')" title="{{ __('Sesiones') }}">
                        <i class="fa-solid fa-calendar-check mr-1"></i>{{ __('Sesiones') }}
                    </x-secondary-button>
                @endif
            </x-slot>

            <div class="py-3 px-6 flex items-center">
                @include('livewire.parciales.lineas_x_pagina')
                @include('livewire.parciales.buscador', ['placeholder' => "Nombre o aula"])
            </div>
            @include('livewire.parciales.filtros')
            @if (count($items))
                <table class="table-striped w-full table-auto text-sm text-left">
                    <thead class="font-medium border-b">
                        <tr>
                            @foreach ($this->columnas as $clave)
                                @switch($clave)
                                    @case('nombre')
                                        <th class="cursor-pointer py-3 px-6" wire:click="ordenar('nombre')">
                                            {{ __('Nombre') }}
                                            @if ($sort == 'nombre')
                                                <i class="fa-solid fa-sort-{{ $direction == 'asc' ? 'up' : 'down' }} float-right mt-1"></i>
                                            @else
                                                <i class="fa-solid fa-sort float-right mt-1"></i>
                                            @endif
                                        </th>
                                        @break
                                    @case('modulo')
                                        <th class="py-3 px-6">{{ __('Módulo') }}</th>
                                        @break
                                    @case('aula')
                                        <th class="cursor-pointer py-3 px-6" wire:click="ordenar('aula')">
                                            {{ __('Aula') }}
                                            @if ($sort == 'aula')
                                                <i class="fa-solid fa-sort-{{ $direction == 'asc' ? 'up' : 'down' }} float-right mt-1"></i>
                                            @else
                                                <i class="fa-solid fa-sort float-right mt-1"></i>
                                            @endif
                                        </th>
                                        @break
                                    @case('estado')
                                        <th class="py-3 px-6">{{ __('Estado') }}</th>
                                        @break
                                @endswitch
                            @endforeach
                            <th class="py-3 px-6">{{ __('Acción') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($items as $item)
                            <tr wire:key="{{ $item->id }}">
                                @foreach ($this->columnas as $clave)
                                    @switch($clave)
                                        @case('nombre')
                                            <td class="px-6 py-4">{{ $item->nombre }}</td>
                                            @break
                                        @case('modulo')
                                            <td class="px-6 py-4">{{ $item->modulo?->nombre }}</td>
                                            @break
                                        @case('aula')
                                            <td class="px-6 py-4">{{ $item->aula }}</td>
                                            @break
                                        @case('estado')
                                            <td class="px-6 py-4">
                                                <span class="mayusculas">{{ $item->estado?->descripcion }}</span>
                                                @if ($item->historial_estados_count > 1)
                                                    <button type="button" wire:click="verHistorial({{ $item->id }})"
                                                        class="ml-2 text-gray-500 hover:text-gray-800" title="{{ __('Historial de estados') }}">
                                                        <i class="fa-solid fa-clock-rotate-left"></i>
                                                    </button>
                                                @endif
                                            </td>
                                            @break
                                    @endswitch
                                @endforeach
                                <td class="px-4 whitespace-nowrap">
                                    {{-- Seis botones por fila eran demasiados: a la vista quedan los de clase
                                         (pruebas, unidades, agenda) y el resto va al menú de los tres puntos. --}}
                                    @if ($conAlumnos)
                                        <a href="{{ route('asignaturas.pruebas', $item->id) }}" wire:navigate
                                            id="btn-pruebas-asignatura-{{ $item->id }}" title="{{ __('Pruebas evaluables') }}"
                                            class="inline-flex items-center px-4 py-2 mr-1 bg-indigo-600 hover:bg-indigo-700 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest transition ease-in-out duration-150">
                                            <i class="fa-solid fa-clipboard-check"> </i>
                                        </a>
                                        <a href="{{ route('asignaturas.unidades', $item->id) }}" wire:navigate
                                            id="btn-unidades-asignatura-{{ $item->id }}" title="{{ __('Unidades didácticas') }}"
                                            class="inline-flex items-center px-4 py-2 mr-1 bg-indigo-600 hover:bg-indigo-700 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest transition ease-in-out duration-150">
                                            <i class="fa-solid fa-layer-group"> </i>
                                        </a>
                                        <a href="{{ route('asignaturas.agenda', $item->id) }}" wire:navigate
                                            id="btn-agenda-asignatura-{{ $item->id }}" title="{{ __('Agenda') }}"
                                            class="inline-flex items-center px-4 py-2 mr-1 bg-indigo-600 hover:bg-indigo-700 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest transition ease-in-out duration-150">
                                            <i class="fa-solid fa-book-open"> </i>
                                        </a>
                                    @endif
                                    <span class="inline-block align-middle">
                                        <x-dropdown align="right" width="48">
                                            <x-slot name="trigger">
                                                <button type="button" id="btn-menu-asignatura-{{ $item->id }}" title="{{ __('Más opciones') }}"
                                                    class="p-2 rounded-lg text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white hover:bg-zinc-800/5 dark:hover:bg-white/10">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                            </x-slot>
                                            <x-slot name="content">
                                                @if ($conAlumnos)
                                                    <x-dropdown-link href="{{ route('asignaturas.alumnos', $item->id) }}" wire:navigate
                                                        id="btn-alumnos-asignatura-{{ $item->id }}">
                                                        <i class="fa-solid fa-users mr-1"></i>{{ __('Alumnos') }}
                                                    </x-dropdown-link>
                                                    <x-dropdown-link href="#" id="btn-sesiones-asignatura-{{ $item->id }}"
                                                        wire:click="$dispatch('abrir-informe-sesiones', {id: {{ $item->id }}})">
                                                        <i class="fa-solid fa-calendar-check mr-1"></i>{{ __('Sesiones') }}
                                                    </x-dropdown-link>
                                                @endif
                                                <x-dropdown-link href="#" id="btn-editar-asignatura-{{ $item->id }}"
                                                    wire:click="$dispatch('asignatura-editar', {id: {{ $item->id }}})">
                                                    <i class="fa-solid fa-pen mr-1"></i>{{ __('Modificar') }}
                                                </x-dropdown-link>
                                                @if ($item->estado_id == \App\Models\Asignatura::ESTADO_ACTIVO)
                                                    <x-dropdown-link href="#" wire:click="confirmarBaja({{ $item->id }})">
                                                        <i class="fa-solid fa-ban mr-1"></i>{{ __('Dar de baja') }}
                                                    </x-dropdown-link>
                                                @else
                                                    <x-dropdown-link href="#" wire:click="confirmarReactivar({{ $item->id }})">
                                                        <i class="fa-solid fa-arrow-rotate-left mr-1"></i>{{ __('Reactivar') }}
                                                    </x-dropdown-link>
                                                @endif
                                            </x-slot>
                                        </x-dropdown>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($items->hasPages())
                    <div class="px-6 py-3">
                        {{ $items->links() }}
                    </div>
                @endif
            @else
                <div class="py-3 px-6">{{ __('No se encontraron resultados.') }}</div>
            @endif
        </x-dosl.tabla>

        @livewire('asignaturas.formulario')
        @if ($conAlumnos)
            @livewire('asignaturas.informe-sesiones')
        @endif
        @include('livewire.parciales.modal-historial-estado')
    </x-slot>
</x-botonera-page>

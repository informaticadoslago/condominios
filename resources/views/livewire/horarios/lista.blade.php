<x-botonera-page>
    <x-slot name="title">
        {{ __('Horarios') }}
    </x-slot>
    <x-slot name="subtitulo">
        {{ __('Horarios disponibles') }}
    </x-slot>
    <x-slot name="botonera">
        <x-button type="button" class="btn btn-nuevo" id="btn-nuevo-horario"
            wire:click="$dispatch('abrir-crear-horario')" title="{{ __('Nuevo') }}">
            <i class="fa-solid fa-plus"> </i>{{ __('Nuevo') }}
        </x-button>
        @include('livewire.parciales.boton-acceso-directo')
    </x-slot>

    <x-slot name="content">
        <x-dosl.tabla>
            <x-slot name="botonera">
                <x-secondary-button type="button" id="btn-importar-horario"
                    wire:click="$dispatch('abrir-importar-horario')" title="{{ __('Importar') }}">
                    <i class="fa-solid fa-file-import mr-1"></i>{{ __('Importar') }}
                </x-secondary-button>
            </x-slot>

            <div class="py-3 px-6 flex items-center">
                @include('livewire.parciales.lineas_x_pagina')
                @include('livewire.parciales.buscador', ['placeholder' => "Nombre"])
            </div>
            @if (count($items))
                <table class="table-striped w-full table-auto text-sm text-left">
                    <thead class="font-medium border-b">
                        <tr>
                            <th class="cursor-pointer py-3 px-6" wire:click="ordenar('nombre')">
                                {{ __('Nombre') }}
                                @if ($sort == 'nombre')
                                    <i class="fa-solid fa-sort-{{ $direction == 'asc' ? 'up' : 'down' }} float-right mt-1"></i>
                                @else
                                    <i class="fa-solid fa-sort float-right mt-1"></i>
                                @endif
                            </th>
                            <th class="py-3 px-6">{{ __('Tipo') }}</th>
                            <th class="py-3 px-6">{{ __('Acción') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($items as $item)
                            <tr wire:key="{{ $item->id }}">
                                <td class="px-6 py-4">{{ $item->nombre }}</td>
                                <td class="px-6 py-4">{{ $item->tipoHorario?->descripcion }}</td>
                                <td class="px-4 whitespace-nowrap">
                                    <x-button type="button" class="btn-editar" id="btn-editar-horario-{{ $item->id }}"
                                        wire:click="$dispatch('horario-editar', {id: {{ $item->id }}})"
                                        title="{{ __('Modificar') }}">
                                        <i class="fa-solid fa-pen"> </i>
                                    </x-button>
                                    @if (in_array($item->id, $idsAccesibles))
                                        @include('livewire.parciales.boton-ficha-inicio', [
                                            'id'  => $item->id,
                                            'url' => route('horario.entrar', $item, false),
                                        ])
                                    @endif
                                    <x-button type="button" class="bg-red-600 hover:bg-red-700 text-white ml-1"
                                        wire:click="confirmarBorrar({{ $item->id }})" title="{{ __('Borrar') }}">
                                        <i class="fa-solid fa-trash"> </i>
                                    </x-button>
                                    {{-- El menú solo lleva Exportar: sin el permiso o en un horario ajeno saldría vacío. --}}
                                    @can('horario-exportar')
                                        @if (in_array($item->id, $idsAccesibles))
                                            <span class="ml-1 inline-block align-middle">
                                                <x-dropdown align="right" width="48">
                                                    <x-slot name="trigger">
                                                        <button type="button" id="btn-menu-horario-{{ $item->id }}" title="{{ __('Más opciones') }}"
                                                            class="p-2 rounded-lg text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white hover:bg-zinc-800/5 dark:hover:bg-white/10">
                                                            <i class="fa-solid fa-ellipsis-vertical"></i>
                                                        </button>
                                                    </x-slot>
                                                    <x-slot name="content">
                                                        <x-dropdown-link href="#" id="btn-exportar-horario-{{ $item->id }}"
                                                            wire:click="$dispatch('abrir-exportar-horario', {id: {{ $item->id }}})">
                                                            <i class="fa-solid fa-file-export mr-1"></i>{{ __('Exportar') }}
                                                        </x-dropdown-link>
                                                    </x-slot>
                                                </x-dropdown>
                                            </span>
                                        @endif
                                    @endcan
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

        @livewire('horarios.formulario')
        @livewire('horarios.importar-zip')
        @can('horario-exportar')
            @livewire('horarios.exportar-zip')
        @endcan
    </x-slot>
</x-botonera-page>

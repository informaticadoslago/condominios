@props(['columna', 'fijas'])
{{-- Chincheta de la cabecera de una rejilla con columnas fijas: en una columna suelta, la fija
     con las de su izquierda; en una fija (oscura), la suelta con las de su derecha. --}}
@php($fija = $columna < $fijas)
<button type="button" tabindex="-1" id="btn-fijar-{{ $columna }}" wire:click="fijar({{ $columna }})"
    @class(['ml-1', 'text-gray-800 dark:text-gray-100' => $fija, 'text-gray-400 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-100' => ! $fija])
    title="{{ $fija ? __('Soltar esta columna y las de su derecha') : __('Fijar esta columna y las de su izquierda') }}">
    <i class="fa-solid fa-thumbtack text-xs"></i>
</button>

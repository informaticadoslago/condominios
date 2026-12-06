@php($M = \App\Livewire\Pruebas\Moodle::class)
<x-dosl.dialog-modal wire:model.live="abrir" class="backdrop-blur" maxWidth="5xl">
    <x-slot name="title">
        {{ $modo === $M::MODO_EXPORTAR ? __('Exportar a Moodle') : __('Importar de Moodle') }}
    </x-slot>
    <x-slot name="subtitulo">
        {{ $prueba->nombre }}
    </x-slot>

    <x-slot name="content">
        @if ($modo === $M::MODO_EXPORTAR)
            @if ($exportacion)
                <p class="mb-3 text-sm" id="resumen-exportar-moodle">
                    {{ __('Se descarga la hoja importada (:fichero) con las notas de la prueba:', ['fichero' => $exportacion['fichero']]) }}
                    <strong>{{ trans_choice(':n alumno con nota|:n alumnos con nota', $cuantos[$M::VA_NOTA] ?? 0, ['n' => $cuantos[$M::VA_NOTA] ?? 0]) }}</strong>
                    {{ __('(con su comentario, si lo tiene)') }}.
                    @if ($cuantos[$M::VA_NP] ?? 0)
                        {{ trans_choice(':n con NP no va en la hoja.|:n con NP no van en la hoja.', $cuantos[$M::VA_NP], ['n' => $cuantos[$M::VA_NP]]) }}
                    @endif
                    @if ($sinCambio = ($cuantos[$M::VA_SIN_NOTA] ?? 0) + ($cuantos[$M::VA_SIN_EMPAREJAR] ?? 0) + ($cuantos[$M::VA_SIN_MAXIMA] ?? 0))
                        {{ trans_choice(':n línea se queda como vino de Moodle.|:n líneas se quedan como vinieron de Moodle.', $sinCambio, ['n' => $sinCambio]) }}
                    @endif
                </p>
                <div class="max-h-[60vh] overflow-auto">
                    <table class="w-full table-auto text-sm text-left">
                        <thead class="font-medium border-b">
                            <tr>
                                <th class="py-2 px-3">{{ __('Participante') }}</th>
                                <th class="py-2 px-3">{{ __('Alumno') }}</th>
                                <th class="py-2 px-3">{{ __('Nota que va') }}</th>
                                <th class="py-2 px-3 text-center">{{ __('Comentario') }}</th>
                                <th class="py-2 px-3">{{ __('En la hoja') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($exportacion['filas'] as $fila)
                                <tr wire:key="exportar-moodle-{{ $fila['participante'] }}" @class(['text-gray-500' => $fila['va'] !== $M::VA_NOTA])>
                                    <td class="py-2 px-3">
                                        {{ $fila['nombre'] }}
                                        <div class="text-xs text-gray-500">{{ $fila['participante'] }}</div>
                                    </td>
                                    <td class="py-2 px-3">{{ $fila['alumno'] }}</td>
                                    <td class="py-2 px-3 whitespace-nowrap">
                                        @if ($fila['nota'] !== null)
                                            {{ \App\Models\Prueba::numero($fila['nota']) }}
                                            <span class="text-xs text-gray-500">/ {{ \App\Models\Prueba::numero($fila['maxima']) }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 px-3 text-center">
                                        @if ($fila['comentario'] !== '')
                                            <i class="fa-solid fa-comment text-green-600" title="{{ Str::limit($fila['comentario'], 300) }}"></i>
                                        @endif
                                    </td>
                                    <td class="py-2 px-3">
                                        {{ match ($fila['va']) {
                                            $M::VA_NOTA          => __('Con la nota de la prueba'),
                                            $M::VA_NP            => __('NP: no va'),
                                            $M::VA_SIN_NOTA      => __('Sin nota: no cambia'),
                                            $M::VA_SIN_MAXIMA    => __('La tarea no se califica con puntos: no cambia'),
                                            default              => __('Sin emparejar: no cambia'),
                                        } }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm">{{ __('La prueba no tiene ninguna hoja de Moodle importada.') }}</p>
            @endif
        @elseif (! $filas)
            <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">
                {{ __('Descarga de la tarea de Moodle su hoja de calificaciones (CSV) y súbela aquí. Se traerán a la prueba las notas y comentarios que tenga, y la hoja se guarda para exportarla después rellena con los de la prueba.') }}
            </p>

            <label for="fichero-moodle"
                x-data="{ arrastrando: false }"
                x-on:dragover.prevent="arrastrando = true"
                x-on:dragleave.prevent="arrastrando = false"
                x-on:drop.prevent="arrastrando = false; $wire.upload('fichero', $event.dataTransfer.files[0])"
                :class="arrastrando ? 'border-blue-500 bg-blue-50 dark:bg-blue-950' : 'border-gray-300 dark:border-gray-600'"
                class="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed rounded-lg cursor-pointer transition-colors">
                <i class="fa-solid fa-file-csv text-3xl text-gray-400 mb-2"></i>
                <span class="text-sm text-gray-500 dark:text-gray-400 text-center px-4">
                    {{ __('Arrastra aquí la hoja de calificaciones o haz clic para buscarla') }}
                </span>
                <input type="file" id="fichero-moodle" wire:model="fichero" accept=".csv,.txt" class="hidden" />
            </label>

            <div wire:loading wire:target="fichero" class="text-sm text-gray-500 mt-2">
                {{ __('Cargando...') }}
            </div>

            <x-input-error for="fichero" class="mt-2" />
        @else
            <p class="mb-3 text-sm">
                {{ __(':validos de :total participantes emparejados con un alumno.', ['validos' => $validos, 'total' => count($filas)]) }}
                @if ($validos < count($filas))
                    <span class="text-red-600">{{ __('Los marcados en rojo no se tocan.') }}</span>
                @endif
                {{ __('Marca las filas que quieres importar de Moodle; las que no, mantienen lo que hay en la prueba. De entrada salen sin marcar las que pisarían una nota o un comentario distinto de la prueba (en ámbar). Sin nota o sin comentario en Moodle, no se toca lo de la prueba.') }}
            </p>
            @php($conCambio = collect($filas)->where('cambia', true))
            @php($todas = $conCambio->isNotEmpty() && $conCambio->every(fn ($f) => ($importarFila[$f['participante']] ?? false) === true))
            <div class="max-h-[60vh] overflow-auto">
                <table class="w-full table-auto text-sm text-left">
                    <thead class="font-medium border-b">
                        <tr>
                            <th class="py-2 px-3 text-center">
                                @if ($conCambio->isNotEmpty())
                                    {{-- La clave cambia con el estado: la casilla se crea de nuevo y no se queda
                                         marcada (o sin marcar) por el clic cuando las de las filas dicen otra cosa. --}}
                                    <input type="checkbox" id="chk-importar-todas" class="rounded" @checked($todas)
                                        wire:key="chk-importar-todas-{{ $todas ? 'si' : 'no' }}"
                                        wire:click="marcarTodas({{ $todas ? 'false' : 'true' }})"
                                        title="{{ $todas ? __('Desmarcar todas: mantener lo de la prueba') : __('Marcar todas: importar de Moodle') }}" />
                                @endif
                            </th>
                            <th class="py-2 px-3">{{ __('Participante') }}</th>
                            <th class="py-2 px-3">{{ __('Alumno') }}</th>
                            <th class="py-2 px-3">{{ __('Nota en Moodle') }}</th>
                            <th class="py-2 px-3">{{ __('Nota sobre') }} {{ \App\Models\Prueba::numero($prueba->puntuacion_maxima) }}</th>
                            <th class="py-2 px-3 text-center">{{ __('Coment. Moodle') }}</th>
                            <th class="py-2 px-3 text-center">{{ __('Coment. prueba') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($filas as $fila)
                            <tr wire:key="moodle-{{ $fila['participante'] }}" @class(['text-red-600' => $fila['error']])>
                                <td class="py-2 px-3 text-center">
                                    @if ($fila['cambia'])
                                        <input type="checkbox" id="chk-importar-{{ $fila['participante'] }}" class="rounded"
                                            wire:model.live="importarFila.{{ $fila['participante'] }}"
                                            title="{{ __('Marcada, se importa de Moodle; sin marcar, se mantiene lo de la prueba') }}" />
                                    @endif
                                </td>
                                <td class="py-2 px-3">
                                    {{ $fila['nombre'] }}
                                    <div class="text-xs text-gray-500">{{ $fila['participante'] }}</div>
                                </td>
                                <td class="py-2 px-3">
                                    <x-select id="moodle-alumno-{{ $fila['participante'] }}" class="py-1 text-sm"
                                        wire:model.live="elegidos.{{ $fila['participante'] }}">
                                        <option value="">{{ __('-- Ninguno --') }}</option>
                                        @foreach ($alumnos as $apunte)
                                            <option value="{{ $apunte->id }}">
                                                {{ $apunte->alumno->nombreCompleto }} ({{ $apunte->grupo }}){{ $apunte->estado_id != \App\Models\AsignaturaAlumno::ESTADO_ACTIVO ? ' · '.__('baja') : '' }}
                                            </option>
                                        @endforeach
                                    </x-select>
                                    @if ($fila['error'])
                                        <div class="text-xs mt-1">{{ $fila['error'] }}</div>
                                    @endif
                                </td>
                                <td class="py-2 px-3 whitespace-nowrap">
                                    @if ($fila['nota_moodle'] !== null)
                                        {{ \App\Models\Prueba::numero($fila['nota_moodle']) }}
                                        @if ($fila['maxima'])
                                            <span class="text-xs text-gray-500">/ {{ \App\Models\Prueba::numero($fila['maxima']) }}</span>
                                        @endif
                                    @endif
                                </td>
                                <td @class(['py-2 px-3', 'bg-amber-100 dark:bg-amber-900' => $fila['pisa_nota']])
                                    @if ($fila['pisa_nota']) title="{{ __('Importar pisa esta nota') }}" @endif>{{ \App\Models\Prueba::nota($fila['nota_actual']) }}</td>
                                <td class="py-2 px-3 text-center">
                                    @if ($fila['comentario_moodle'] !== '')
                                        <i class="fa-solid fa-comment text-green-600" title="{{ Str::limit($fila['comentario_moodle'], 300) }}"></i>
                                    @endif
                                </td>
                                <td @class(['py-2 px-3 text-center', 'bg-amber-100 dark:bg-amber-900' => $fila['pisa_comentario']])>
                                    @if ($fila['comentario_actual'] !== '')
                                        <i class="fa-solid fa-comment text-green-600" title="{{ $fila['pisa_comentario'] ? __('Importar pisa este comentario').': ' : '' }}{{ Str::limit($fila['comentario_actual'], 300) }}"></i>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-slot>

    <x-slot name="footer">
        <x-dosl.boton-cerrar />
        @if ($modo === $M::MODO_EXPORTAR)
            @if ($exportacion)
                <button type="button" class="btn btn-guardar px-2" id="btn-descargar-moodle" wire:click="descargar"
                    wire:loading.attr="disabled" title="{{ __('Descargar la hoja para subirla a Moodle') }}">
                    <i class="fa-solid fa-file-export mr-1"></i>{{ __('Descargar') }}
                </button>
            @endif
        @elseif ($filas)
            <x-dosl.boton-cerrar accion="volver">{{ __('Otra hoja') }}</x-dosl.boton-cerrar>
            @if ($validos)
                <button type="button" class="btn btn-guardar px-2" id="btn-importar-moodle" wire:click="importar"
                    wire:loading.attr="disabled" title="{{ __('Traer a la prueba las notas y comentarios de Moodle y guardar la hoja') }}">
                    <i class="fa-solid fa-file-import mr-1"></i>{{ __('Importar') }}
                </button>
            @endif
        @endif
    </x-slot>
</x-dosl.dialog-modal>

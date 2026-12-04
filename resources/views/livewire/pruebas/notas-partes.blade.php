<x-botonera-page>
    <x-slot name="title">
        {{ __('Notas') }}: {{ $prueba->nombre }}
    </x-slot>
    <x-slot name="subtitulo">
        {{ $prueba->asignatura->nombreConModulo() }} · {{ $prueba->evaluacion->curso->nombre }} · {{ $prueba->evaluacion->nombre }}
        · {{ __('peso') }} {{ \App\Models\Prueba::numero($prueba->peso) }} %
    </x-slot>
    <x-slot name="botonera">
        {{-- Mismas clases de caja que x-button, para que mida lo mismo que los demás botones de cabecera. --}}
        <a href="{{ route('asignaturas.pruebas', $prueba->asignatura_id) }}" wire:navigate id="btn-volver-pruebas"
            class="inline-flex items-center px-4 py-2 border border-transparent rounded-md font-semibold text-xs uppercase tracking-widest btn btn-cerrar"
            title="{{ __('Volver a pruebas') }}">
            <i class="fa-solid fa-arrow-left mr-1"></i>{{ __('Pruebas') }}
        </a>
    </x-slot>

    <x-slot name="content">
        <x-dosl.tabla>
            @if (! count($partes))
                <div class="py-3 px-6">{{ __('Esta prueba todavía no tiene partes.') }}</div>
            @elseif (! count($apuntes))
                <div class="py-3 px-6">{{ __('La asignatura no tiene alumnos.') }}</div>
            @else
                <p class="py-3 px-6 text-sm border-b">
                    {{ __('La nota de cada parte se pone en la propia parte (pulsa su nombre). La nota final es la media según el peso de cada parte, y se puede retocar a mano o con las flechas.') }}
                    @if ($prueba->nota_minima > 0)
                        {{ __('Con alguna parte por debajo de :minima, una media aprobada se queda en :tope.', ['minima' => \App\Models\Prueba::numero($prueba->nota_minima), 'tope' => \App\Models\Prueba::NOTA_CON_PARTE_SUSPENSA]) }}
                    @endif
                    @if (count($repescas))
                        {{ __('La nota con repesca es la que cuenta en la evaluación: en cada parte, la más alta de las dos; si en la repesca está vacía, la de la prueba, y si es NP, cuenta 0. Quien no ha hecho la repesca se queda con la nota final.') }}
                    @endif
                </p>
                {{-- Las partes tienen que sumar 100; mientras no, la media se reparte entre lo que hay. --}}
                @if (abs($sumaPartes - 100) > 0.001)
                    <p class="py-2 px-6 text-sm border-b" id="aviso-suma-partes">
                        {{ __('Las partes suman') }}
                        <span class="font-semibold text-red-600">{{ \App\Models\Prueba::numero($sumaPartes) }} %</span>:
                        {{ __('la media se calcula con el peso que hay.') }}
                    </p>
                @endif
                <x-dosl.caja-rejilla id="caja-rejilla">
                <table class="table-striped w-full table-auto text-sm text-left">
                    {{-- Fija arriba al bajar por la caja; con fondo, para que no se vean las filas por debajo. --}}
                    <thead class="sticky top-0 z-10 font-medium border-b bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="py-3 px-6">{{ __('Alumno') }}</th>
                            <th class="py-3 px-6">{{ __('Grupo') }}</th>
                            @foreach ($partes as $parte)
                                <th class="py-3 px-6 text-right">
                                    <a href="{{ route('asignaturas.pruebas.notas', [$prueba->asignatura_id, $parte->id]) }}" wire:navigate
                                        class="underline" title="{{ __('Poner las notas de esta parte') }}">{{ $parte->nombre }}</a>
                                    <span class="font-normal">({{ \App\Models\Prueba::numero($parte->peso) }} %)</span>
                                </th>
                            @endforeach
                            <th class="py-3 px-6">{{ __('Nota final') }}</th>
                            @if (count($repescas))
                                @foreach ($repescas as $repescaParte)
                                    <th class="py-3 px-6 text-right">
                                        <a href="{{ route('asignaturas.pruebas.notas', [$prueba->asignatura_id, $repescaParte->id]) }}" wire:navigate
                                            class="underline" title="{{ __('Poner las notas de esta parte') }}">{{ $repescaParte->nombre }}</a>
                                        <span class="font-normal">({{ \App\Models\Prueba::numero($repescaParte->peso) }} %)</span>
                                    </th>
                                @endforeach
                                <th class="py-3 px-6 text-right">{{ __(':prueba con repesca', ['prueba' => $prueba->nombre]) }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($apuntes as $apunte)
                            @php($delAlumno = $notas[$apunte->id] ?? null)
                            {{-- El mínimo solo se mira si hay media de verdad (ni vacía ni NP). --}}
                            @php($conMinimo = $delAlumno && $prueba->nota_minima > 0 && $delAlumno['calculada'] !== null && ! \App\Models\Prueba::esNp($delAlumno['calculada']))
                            @php($conMinimoRepesca = $delAlumno && $prueba->nota_minima > 0 && $delAlumno['conRepesca'] !== null && ! \App\Models\Prueba::esNp($delAlumno['conRepesca']))
                            <tr wire:key="final-{{ $apunte->id }}">
                                <td class="px-6 py-2">
                                    {{ $apunte->alumno->nombreCompleto }}
                                    @if ($apunte->estado_id != \App\Models\AsignaturaAlumno::ESTADO_ACTIVO)
                                        <span class="text-xs text-gray-500">({{ __('baja') }})</span>
                                    @endif
                                </td>
                                <td class="px-6 py-2">{{ $apunte->grupo }}</td>
                                @foreach ($partes as $parte)
                                    @php($nota = $delAlumno['partes'][$parte->id] ?? null)
                                    {{-- En rojo, la que no llega al mínimo (también la que falta y la NP, que cuentan como 0); la de peso 0 no cuenta. --}}
                                    <td @class(['px-6 py-2 text-right', 'text-red-600' => $conMinimo && $parte->peso > 0 && \App\Models\Prueba::valorEnMedia($nota) < $prueba->nota_minima])>
                                        {{-- La parte que no es numérica, con su palabra; sin calificar, vacía (aunque cuente como 0). --}}
                                        {{ $delAlumno ? $parte->notaVisible($parte->esNumerica() ? ($nota ?? 0) : $nota) : '' }}
                                    </td>
                                @endforeach
                                <td class="px-6 py-2">
                                    @if ($delAlumno)
                                        <div class="flex items-center gap-1">
                                            <x-input id="final-{{ $apunte->id }}" type="text" inputmode="decimal" class="w-24 !h-10 !px-3 !text-base"
                                                wire:model.live.blur="finales.{{ $apunte->id }}" />
                                            {{-- Sobre un NP no hay entero al que ir. --}}
                                            @unless (\App\Models\Prueba::esNp($delAlumno['final']))
                                                <button type="button" tabindex="-1" id="btn-subir-final-{{ $apunte->id }}"
                                                    wire:click="redondear({{ $apunte->id }}, 1)"
                                                    class="px-2 text-gray-500 hover:text-gray-800" title="{{ __('Al entero siguiente') }}">
                                                    <i class="fa-solid fa-caret-up"></i>
                                                </button>
                                                <button type="button" tabindex="-1" id="btn-bajar-final-{{ $apunte->id }}"
                                                    wire:click="redondear({{ $apunte->id }}, -1)"
                                                    class="px-2 text-gray-500 hover:text-gray-800" title="{{ __('Al entero anterior') }}">
                                                    <i class="fa-solid fa-caret-down"></i>
                                                </button>
                                            @endunless
                                            @if ($delAlumno['retocada'])
                                                <span class="text-xs text-gray-500" title="{{ __('Retocada a mano') }}">({{ __('media') }} {{ \App\Models\Prueba::nota($delAlumno['calculada']) }})</span>
                                            @endif
                                        </div>
                                        <x-input-error for="finales.{{ $apunte->id }}" class="mt-1" />
                                    @endif
                                </td>
                                @if (count($repescas))
                                    @foreach ($repescas as $parteId => $repescaParte)
                                        @php($nota = $delAlumno['repesca'][$parteId] ?? null)
                                        {{-- Vacía, no se ha presentado: cuenta la de la prueba. En rojo, si con ella la parte no llega al mínimo. --}}
                                        <td @class(['px-6 py-2 text-right', 'text-red-600' => $conMinimoRepesca && $nota !== null
                                            && $partes->firstWhere('id', $parteId)->peso > 0
                                            && \App\Models\Prueba::valorEnMedia($delAlumno['quedan'][$parteId] ?? null) < $prueba->nota_minima])>
                                            {{ $nota === null ? '' : $repescaParte->notaVisible($nota) }}
                                        </td>
                                    @endforeach
                                    <td class="px-6 py-2 text-right" id="con-repesca-{{ $apunte->id }}">{{ $delAlumno ? \App\Models\Prueba::nota($delAlumno['conRepesca']) : '' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </x-dosl.caja-rejilla>
            @endif
        </x-dosl.tabla>
    </x-slot>
</x-botonera-page>

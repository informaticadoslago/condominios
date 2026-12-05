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
                {{-- Columnas, desde 0, para las chinchetas: con repesca, detrás de las partes van la nota
                     de la UD, las partes de la repesca, la nota con repesca y la final; sin ella, la final. --}}
                @php($colUd = count($partes) + 2)
                @php($colConRepesca = $colUd + 1 + count($repescas))
                @php($colFinal = count($repescas) ? $colConRepesca + 1 : $colUd)
                <p class="py-3 px-6 text-sm border-b">
                    {{ __('La nota de cada parte se pone en la propia parte (pulsa su nombre).') }}
                    @if (count($repescas))
                        {{ __('La nota :prueba es la media según el peso de cada parte.', ['prueba' => $prueba->nombre]) }}
                    @else
                        {{ __('La nota final es la media según el peso de cada parte, y se puede retocar a mano o con las flechas.') }}
                    @endif
                    @if ($prueba->nota_minima > 0)
                        {{ __('Con alguna parte por debajo de :minima, una media aprobada se queda en :tope.', ['minima' => \App\Models\Prueba::numero($prueba->nota_minima), 'tope' => \App\Models\Prueba::NOTA_CON_PARTE_SUSPENSA]) }}
                    @endif
                    @if (count($repescas))
                        {{ __('La nota con repesca es la misma media con la más alta de las dos en cada parte: si en la repesca está vacía, la de la prueba, y si es NP, cuenta 0. La nota final parte de la nota con repesca, se puede retocar a mano o con las flechas y es la que cuenta en la evaluación.') }}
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
                        <tr class="bg-gray-50 dark:bg-gray-800">
                            <th class="py-3 px-6" style="{{ $this->estiloFija(0) }}">{{ __('Alumno') }}<x-dosl.chincheta :columna="0" :fijas="$fijas" /></th>
                            <th class="py-3 px-6" style="{{ $this->estiloFija(1) }}">{{ __('Grupo') }}<x-dosl.chincheta :columna="1" :fijas="$fijas" /></th>
                            @foreach ($partes as $parte)
                                <th class="py-3 px-6 text-right" style="{{ $this->estiloFija(2 + $loop->index) }}">
                                    <a href="{{ route('asignaturas.pruebas.notas', [$prueba->asignatura_id, $parte->id]) }}" wire:navigate
                                        class="underline" title="{{ __('Poner las notas de esta parte') }}">{{ $parte->nombre }}</a>
                                    <span class="font-normal">({{ \App\Models\Prueba::numero($parte->peso) }} %)</span>
                                    <x-dosl.chincheta :columna="2 + $loop->index" :fijas="$fijas" />
                                </th>
                            @endforeach
                            @if (count($repescas))
                                <th class="py-3 px-6 text-right" style="{{ $this->estiloFija($colUd) }}">
                                    {{ __('Nota :prueba', ['prueba' => $prueba->nombre]) }}<x-dosl.chincheta :columna="$colUd" :fijas="$fijas" />
                                </th>
                                @foreach ($repescas as $repescaParte)
                                    <th class="py-3 px-6 text-right" style="{{ $this->estiloFija($colUd + 1 + $loop->index) }}">
                                        <a href="{{ route('asignaturas.pruebas.notas', [$prueba->asignatura_id, $repescaParte->id]) }}" wire:navigate
                                            class="underline" title="{{ __('Poner las notas de esta parte') }}">{{ $repescaParte->nombre }}</a>
                                        <span class="font-normal">({{ \App\Models\Prueba::numero($repescaParte->peso) }} %)</span>
                                        <x-dosl.chincheta :columna="$colUd + 1 + $loop->index" :fijas="$fijas" />
                                    </th>
                                @endforeach
                                <th class="py-3 px-6 text-right" style="{{ $this->estiloFija($colConRepesca) }}">
                                    {{ __(':prueba con repesca', ['prueba' => $prueba->nombre]) }}<x-dosl.chincheta :columna="$colConRepesca" :fijas="$fijas" />
                                </th>
                            @endif
                            <th class="py-3 px-6" style="{{ $this->estiloFija($colFinal) }}">{{ __('Nota final') }}<x-dosl.chincheta :columna="$colFinal" :fijas="$fijas" /></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($apuntes as $apunte)
                            @php($delAlumno = $notas[$apunte->id] ?? null)
                            {{-- El mínimo solo se mira si hay media de verdad (ni vacía ni NP). --}}
                            @php($conMinimo = $delAlumno && $prueba->nota_minima > 0 && $delAlumno['calculada'] !== null && ! \App\Models\Prueba::esNp($delAlumno['calculada']))
                            @php($conMinimoRepesca = $delAlumno && $prueba->nota_minima > 0 && $delAlumno['conRepesca'] !== null && ! \App\Models\Prueba::esNp($delAlumno['conRepesca']))
                            <tr wire:key="final-{{ $apunte->id }}">
                                <td class="px-6 py-2" style="{{ $this->estiloFija(0) }}">
                                    {{ $apunte->alumno->nombreCompleto }}
                                    @if ($apunte->estado_id != \App\Models\AsignaturaAlumno::ESTADO_ACTIVO)
                                        <span class="text-xs text-gray-500">({{ __('baja') }})</span>
                                    @endif
                                </td>
                                <td class="px-6 py-2" style="{{ $this->estiloFija(1) }}">{{ $apunte->grupo }}</td>
                                @foreach ($partes as $parte)
                                    @php($nota = $delAlumno['partes'][$parte->id] ?? null)
                                    {{-- En rojo, la que no llega al mínimo (también la que falta y la NP, que cuentan como 0); la de peso 0 no cuenta. --}}
                                    <td @class(['px-6 py-2 text-right', 'text-red-600' => $conMinimo && $parte->peso > 0 && \App\Models\Prueba::valorEnMedia($nota) < $prueba->nota_minima])
                                        style="{{ $this->estiloFija(2 + $loop->index) }}">
                                        {{-- La parte que no es numérica, con su palabra; sin calificar, vacía (aunque cuente como 0). --}}
                                        {{ $delAlumno ? $parte->notaVisible($parte->esNumerica() ? ($nota ?? 0) : $nota) : '' }}
                                    </td>
                                @endforeach
                                @if (count($repescas))
                                    {{-- La media de las partes, sin la repesca: solo para ver. --}}
                                    <td class="px-6 py-2 text-right" id="nota-ud-{{ $apunte->id }}" style="{{ $this->estiloFija($colUd) }}">{{ $delAlumno ? \App\Models\Prueba::nota($delAlumno['calculada']) : '' }}</td>
                                    @foreach ($repescas as $parteId => $repescaParte)
                                        @php($nota = $delAlumno['repesca'][$parteId] ?? null)
                                        {{-- Vacía, no se ha presentado: cuenta la de la prueba. En rojo, si con ella la parte no llega al mínimo. --}}
                                        <td @class(['px-6 py-2 text-right', 'text-red-600' => $conMinimoRepesca && $nota !== null
                                            && $partes->firstWhere('id', $parteId)->peso > 0
                                            && \App\Models\Prueba::valorEnMedia($delAlumno['quedan'][$parteId] ?? null) < $prueba->nota_minima])
                                            style="{{ $this->estiloFija($colUd + 1 + $loop->index) }}">
                                            {{ $nota === null ? '' : $repescaParte->notaVisible($nota) }}
                                        </td>
                                    @endforeach
                                    {{-- La media con la repesca, de la que parte la nota final: solo para ver. --}}
                                    <td class="px-6 py-2 text-right" id="con-repesca-{{ $apunte->id }}" style="{{ $this->estiloFija($colConRepesca) }}">{{ $delAlumno ? \App\Models\Prueba::nota($delAlumno['conRepesca']) : '' }}</td>
                                @endif
                                <td class="px-6 py-2" style="{{ $this->estiloFija($colFinal) }}">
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
                                                <span class="text-xs text-gray-500" title="{{ __('Retocada a mano') }}">({{ __('media') }} {{ \App\Models\Prueba::nota($delAlumno['conRepesca']) }})</span>
                                            @endif
                                        </div>
                                        <x-input-error for="finales.{{ $apunte->id }}" class="mt-1" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </x-dosl.caja-rejilla>
            @endif
        </x-dosl.tabla>
    </x-slot>
</x-botonera-page>

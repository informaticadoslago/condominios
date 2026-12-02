<x-dosl.dialog-modal wire:model.live="abrir" class="backdrop-blur" maxWidth="4xl">
    <x-slot name="title">
        @if ($contenedoraId)
            {{ $itemId ? __('Modificar parte de :prueba', ['prueba' => $contenedoraNombre]) : __('Nueva parte de :prueba', ['prueba' => $contenedoraNombre]) }}
        @elseif ($repescaDeId)
            {{ $itemId ? __('Modificar repesca de :prueba', ['prueba' => $repescaDeNombre]) : __('Nueva repesca de :prueba', ['prueba' => $repescaDeNombre]) }}
        @else
            {{ $itemId ? __('Modificar prueba') : __('Nueva prueba') }}
        @endif
    </x-slot>

    <x-slot name="content">
        @if ($repescaDeId)
            <p class="mb-4 text-sm" id="pr-aviso-repesca">
                {{ __(':prueba conserva su nota, y con lo que saque cada alumno en la repesca sale «:prueba con repesca», que es la que cuenta en la evaluación: la más alta de las dos (en cada parte, si tiene partes); vacía, la de :prueba; NP (-1) cuenta 0. La repesca no tiene peso propio.', ['prueba' => $repescaDeNombre]) }}
            </p>
        @endif
        <div>
            <x-label for="pr-evaluacion" :value="__('Evaluación')" />
            {{-- La de una parte es la de su prueba, la de una repesca es la de su UD, y la de una
                 prueba con partes dentro o con repesca no se cambia. --}}
            <x-select id="pr-evaluacion" class="block mt-1 w-full py-3 disabled:opacity-50" wire:model="evaluacion_id"
                :disabled="$contenedoraId || $tienePartes || $esRepesca || $tieneRepesca">
                <option value="">{{ __('--') }}</option>
                @foreach ($evaluaciones as $evaluacion)
                    <option value="{{ $evaluacion->id }}">{{ $evaluacion->curso->nombre }} · {{ $evaluacion->nombre }}</option>
                @endforeach
            </x-select>
            <x-input-error for="evaluacion_id" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-label for="pr-nombre" :value="__('Nombre')" />
            <x-input id="pr-nombre" class="block mt-1 w-full" type="text" wire:model="nombre" maxlength="100" autofocus />
            <x-input-error for="nombre" class="mt-2" />
        </div>
        {{-- Un test es una prueba con número y sin partes. Con notas de palabras ya puestas no
             se marca: dejaría de calificarse con ellas. --}}
        @unless ($con_partes)
            <div class="mt-4">
                <label class="flex items-center gap-2 text-sm cursor-pointer" for="pr-es-test">
                    <input type="checkbox" id="pr-es-test" wire:model.live="es_test" class="rounded disabled:opacity-50"
                        @disabled($tieneNotas && (int) $tipo_calificacion !== \App\Models\Prueba::CALIFICACION_NUMERICA) />
                    {{ __('Prueba tipo test: la nota sale de las preguntas bien y mal de cada alumno') }}
                </label>
                <x-input-error for="es_test" class="mt-2" />
            </div>
        @endunless
        {{-- La prueba con partes no lleva fecha: la llevan sus partes. Al crear la repesca de una
             con partes, sí: es la de sus partes. --}}
        @if (! $con_partes || ($repescaDeId && ! $itemId))
            <div class="mt-4">
                <x-label for="pr-fecha" :value="__('Fecha')" />
                <x-input id="pr-fecha" class="block mt-1 w-full" type="date" wire:model="fecha" />
                <x-input-error for="fecha" class="mt-2" />
            </div>
        @endif
        {{-- Una parte no lleva partes: la casilla solo sale en las pruebas sueltas. --}}
        @unless ($contenedoraId)
            <div class="mt-4">
                <label class="flex items-center gap-2 text-sm cursor-pointer" for="pr-con-partes">
                    <input type="checkbox" id="pr-con-partes" wire:model.live="con_partes" class="rounded disabled:opacity-50"
                        @disabled($tienePartes || $tieneNotas || $es_test || $esRepesca || $tieneRepesca) />
                    {{ __('Tiene partes (teoría, práctica…): su nota es la media de ellas') }}
                </label>
                <x-input-error for="con_partes" class="mt-2" />
            </div>
        @endunless
        {{-- En una repesca cuenta la nota mínima de su UD. --}}
        @if ($con_partes)
            @unless ($esRepesca)
                <div class="mt-4">
                    <x-label for="pr-minima" :value="__('Nota mínima en cada parte para hacer media (0 = sin mínimo)')" />
                    <x-input id="pr-minima" class="block mt-1 w-full" type="text" inputmode="decimal" wire:model="nota_minima" placeholder="5" />
                    <x-input-error for="nota_minima" class="mt-2" />
                </div>
            @endunless
        @elseif (! $es_test)
            <div class="mt-4">
                <x-label for="pr-calificacion" :value="__('Se califica con')" />
                <x-select id="pr-calificacion" class="block mt-1 w-full py-3 disabled:opacity-50" wire:model.live="tipo_calificacion"
                    :disabled="$tieneNotas">
                    @foreach (\App\Models\Prueba::tiposCalificacion() as $tipo => $nombreTipo)
                        <option value="{{ $tipo }}">{{ $nombreTipo }}</option>
                    @endforeach
                </x-select>
                <x-input-error for="tipo_calificacion" class="mt-2" />
            </div>
        @endif
        {{-- La que se califica con palabras no tiene puntuación máxima que escribir, y la de un
             test es el número de preguntas, que va debajo del peso. --}}
        @if (! $con_partes && ! $es_test && $numerica)
            <div class="mt-4">
                <x-label for="pr-maxima" :value="__('Nota sobre (puntuación máxima)')" />
                <x-input id="pr-maxima" class="block mt-1 w-full" type="text" inputmode="decimal" wire:model="puntuacion_maxima" placeholder="30" />
                <x-input-error for="puntuacion_maxima" class="mt-2" />
                @if ($tieneNotas)
                    <p class="mt-2 text-sm text-red-600">
                        {{ __('Esta prueba ya tiene notas: si cambias la puntuación máxima se recalculan todas las notas sobre 10 y se pierden las retocadas a mano.') }}
                    </p>
                @endif
            </div>
        @endif
        {{-- La repesca no tiene peso propio, y en sus partes cuenta el de las partes de su UD. --}}
        @unless ($esRepesca)
            <div class="mt-4">
                <x-label for="pr-peso" :value="$contenedoraId ? __('Peso dentro de :prueba (%)', ['prueba' => $contenedoraNombre]) : __('Peso en la evaluación (%)')" />
                <x-input id="pr-peso" class="block mt-1 w-full" type="text" inputmode="decimal" wire:model="peso" placeholder="20" />
                <x-input-error for="peso" class="mt-2" />
            </div>
        @endunless
        @if ($es_test && ! $con_partes)
            <div class="mt-4">
                <x-label for="pr-preguntas" :value="__('Preguntas en total')" />
                <x-input id="pr-preguntas" class="block mt-1 w-full" type="text" inputmode="numeric" wire:model="puntuacion_maxima" placeholder="40" />
                <x-input-error for="puntuacion_maxima" class="mt-2" />
            </div>
            <div class="mt-4">
                <x-label for="pr-incorrectas" :value="__('Cada cuántas incorrectas se quita una correcta (3 = cada incorrecta resta 1/3; 0 = no restan)')" />
                <x-input id="pr-incorrectas" class="block mt-1 w-full" type="text" inputmode="numeric" wire:model="incorrectas_por_correcta" placeholder="3" />
                <x-input-error for="incorrectas_por_correcta" class="mt-2" />
                @if ($tieneNotas)
                    <p class="mt-2 text-sm text-red-600">
                        {{ __('Esta prueba ya tiene notas: si cambias las preguntas o lo que resta cada incorrecta, se recalculan y se pierden las retocadas a mano.') }}
                    </p>
                @endif
            </div>
        @endif
        {{-- Lo que se va a guardar deja fuera alguna nota: se dice cuáles y se acepta borrarlas. --}}
        @if ($notasQueNoCaben)
            <div class="mt-4 p-3 rounded-md border border-red-300 bg-red-50 text-sm text-red-700" id="pr-notas-que-no-caben">
                <p>{{ $es_test
                    ? __('Con estos datos, estas notas no caben (más nota que preguntas, o más respuestas bien y mal que preguntas):')
                    : __('Con estos datos, estas notas no caben (son más altas que la puntuación máxima):') }}</p>
                <ul class="mt-2 list-disc pl-5">
                    @foreach ($notasQueNoCaben as $descripcion)
                        <li>{{ $descripcion }}</li>
                    @endforeach
                </ul>
                <p class="mt-2">{{ __('Si aceptas, se guarda el cambio y se borran esas notas. Si no, corrige los datos o cierra sin guardar.') }}</p>
            </div>
        @endif
    </x-slot>

    <x-slot name="footer">
        <x-dosl.boton-cerrar />
        @if ($notasQueNoCaben)
            <button type="button" class="btn btn-eliminar px-2" wire:click="guardar(true)" id="btn-guardar-borrando-notas"
                title="{{ __('Guardar y borrar esas notas') }}">{{ count($notasQueNoCaben) === 1 ? __('Aceptar y borrar la nota') : __('Aceptar y borrar :total notas', ['total' => count($notasQueNoCaben)]) }}</button>
        @else
            <button type="button" class="btn btn-guardar px-2" wire:click="guardar"
                title="{{ __('Guardar') }}">{{ __('Guardar') }}</button>
        @endif
    </x-slot>
</x-dosl.dialog-modal>

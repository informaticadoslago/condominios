<x-botonera-page>
    <x-slot name="title">
        {{ __('Notas') }}: {{ $prueba->nombre }}
    </x-slot>
    <x-slot name="subtitulo">
        {{ $prueba->asignatura->nombreConModulo() }} · {{ $prueba->evaluacion->curso->nombre }} · {{ $prueba->evaluacion->nombre }}
        @if ($prueba->es_test)
            · {{ __('test de :preguntas preguntas', ['preguntas' => \App\Models\Prueba::numero($prueba->puntuacion_maxima)]) }}
            · {{ $prueba->incorrectas_por_correcta > 0
                ? __('cada :n incorrectas quitan una correcta', ['n' => $prueba->incorrectas_por_correcta])
                : __('las incorrectas no restan') }}
        @elseif ($prueba->esNumerica())
            · {{ __('sobre') }} {{ \App\Models\Prueba::numero($prueba->puntuacion_maxima) }}
        @else
            · {{ \App\Models\Prueba::tiposCalificacion()[$prueba->tipo_calificacion] }}
        @endif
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
            @if (count($apuntes) && ! $prueba->esNumerica())
                {{-- Con palabras: se elige y se guarda al momento. --}}
                @php([$buena, $mala] = $prueba->palabras())
                <p class="py-3 px-6 text-sm border-b">
                    {{ $prueba->esDeEntrega()
                        ? __('Marca quién ha entregado; se guarda al momento. Quien no está marcado no ha entregado, y cuenta como 0.')
                        : __('Elige la calificación de cada alumno; se guarda al momento.') }}
                </p>
                <table class="table-striped w-full table-auto text-sm text-left">
                    <thead class="font-medium border-b">
                        <tr>
                            <th class="py-3 px-6">{{ __('Alumno') }}</th>
                            <th class="py-3 px-6">{{ __('Grupo') }}</th>
                            <th class="py-3 px-6">{{ __('Calificación') }}</th>
                            <th class="py-3 px-2 text-center">{{ __('Comentario') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($apuntes as $apunte)
                            <tr wire:key="nota-{{ $apunte->id }}">
                                <td class="px-6 py-2">
                                    {{ $apunte->alumno->nombreCompleto }}
                                    @if ($apunte->estado_id != \App\Models\AsignaturaAlumno::ESTADO_ACTIVO)
                                        <span class="text-xs text-gray-500">({{ __('baja') }})</span>
                                    @endif
                                </td>
                                <td class="px-6 py-2">{{ $apunte->grupo }}</td>
                                <td class="px-6 py-2">
                                    @if ($prueba->esDeEntrega())
                                        <label class="inline-flex items-center gap-2 py-2 cursor-pointer" for="valor-{{ $apunte->id }}">
                                            <input type="checkbox" id="valor-{{ $apunte->id }}" class="rounded"
                                                wire:model.live="notas.{{ $apunte->id }}.valor" />
                                            <span @class(['text-red-600' => ! ($notas[$apunte->id]['valor'] ?? false)])>
                                                {{ ($notas[$apunte->id]['valor'] ?? false) ? $buena : $mala }}
                                            </span>
                                        </label>
                                    @else
                                        <x-select id="valor-{{ $apunte->id }}" class="py-2"
                                            wire:model.live="notas.{{ $apunte->id }}.valor">
                                            <option value="">{{ __('--') }}</option>
                                            <option value="1">{{ $buena }}</option>
                                            <option value="0">{{ $mala }}</option>
                                        </x-select>
                                    @endif
                                </td>
                                <td class="px-2 py-2 text-center">
                                    {{-- Fuera del orden de tabulación: tabulando se va de nota en nota. --}}
                                    <button type="button" tabindex="-1" id="btn-comentario-{{ $apunte->id }}"
                                        wire:click="abrirComentario({{ $apunte->id }})"
                                        @class(['px-2', 'text-green-600 hover:text-green-800' => isset($comentados[$apunte->id]), 'text-gray-400 hover:text-gray-700' => ! isset($comentados[$apunte->id])])
                                        title="{{ isset($comentados[$apunte->id]) ? __('Ver o cambiar el comentario') : __('Escribir un comentario') }}">
                                        <i @class(['fa-comment', 'fa-solid' => isset($comentados[$apunte->id]), 'fa-regular' => ! isset($comentados[$apunte->id])])></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif (count($apuntes))
                {{-- La revisión de lo importado y la de Moodle son tablas de varias columnas: con
                     el móvil en vertical no caben, así que ahí no se ofrecen. --}}
                <x-slot name="botonera">
                    <x-secondary-button type="button" class="max-md:portrait:hidden" id="btn-importar-notas"
                        wire:click="$dispatch('abrir-importar-notas')" title="{{ __('Importar notas de un CSV') }}">
                        <i class="fa-solid fa-file-import mr-1"></i>{{ __('Importar') }}
                    </x-secondary-button>
                    {{-- Importar la hoja de calificaciones de Moodle, o exportarla rellena: solo si
                         ya se ha importado una. --}}
                    <span class="max-md:portrait:hidden">
                        <x-dropdown align="right" width="48">
                            <x-slot name="trigger">
                                <x-secondary-button type="button" id="btn-moodle" title="{{ __('Importar de Moodle o exportar a Moodle las notas y comentarios') }}">
                                    <i class="fa-solid fa-graduation-cap mr-1"></i>{{ __('Moodle') }}<i class="fa-solid fa-caret-down ml-2"></i>
                                </x-secondary-button>
                            </x-slot>
                            <x-slot name="content">
                                <x-dropdown-link href="#" id="opcion-moodle-importar"
                                    wire:click="$dispatch('abrir-moodle', { modo: 'importar' })">
                                    <i class="fa-solid fa-file-import mr-1"></i>{{ __('Importar') }}
                                </x-dropdown-link>
                                @if ($hojaMoodle)
                                    <x-dropdown-link href="#" id="opcion-moodle-exportar"
                                        wire:click="$dispatch('abrir-moodle', { modo: 'exportar' })">
                                        <i class="fa-solid fa-file-export mr-1"></i>{{ __('Exportar') }}
                                    </x-dropdown-link>
                                @else
                                    <span id="opcion-moodle-exportar" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-400 cursor-not-allowed"
                                        title="{{ __('Primero importa la hoja de calificaciones de Moodle') }}">
                                        <i class="fa-solid fa-file-export mr-1"></i>{{ __('Exportar') }}
                                    </span>
                                @endif
                            </x-slot>
                        </x-dropdown>
                    </span>
                </x-slot>

                {{-- saltarNota10: con la casilla marcada, el tabulador no para en la nota sobre 10 y va
                     de nota en nota. Solo vive en el navegador; no se guarda. --}}
                <div x-data="{ saltarNota10: false }">
                <label class="py-3 px-6 flex items-center gap-2 text-sm border-b cursor-pointer" for="chk-saltar-nota10">
                    <input type="checkbox" id="chk-saltar-nota10" x-model="saltarNota10" tabindex="-1" class="rounded" />
                    {{ __('El tabulador no para en la nota sobre 10') }}
                </label>
                <p class="py-3 px-6 text-sm border-b">
                    {{ __('Cada nota se guarda al salir de su casilla. Al escribir la nota sobre :maxima se calcula la de 10; la de 10 se puede retocar a mano o con las flechas.', ['maxima' => \App\Models\Prueba::numero($prueba->puntuacion_maxima)]) }}
                    {{ __('Quien no se ha presentado lleva -1, que sale como NP.') }}
                    @if ($prueba->es_test)
                        {{ __('Con el botón de la derecha de cada nota, o pulsando + en la casilla, se escriben las preguntas bien y mal, y la nota se calcula sola (si sale negativa, es 0).') }}
                    @endif
                </p>
                <table class="table-striped w-full table-auto text-sm text-left">
                    <thead class="font-medium border-b">
                        <tr>
                            <th class="py-3 px-6">{{ __('Alumno') }}</th>
                            <th class="py-3 px-6">{{ __('Grupo') }}</th>
                            <th class="py-3 px-6">{{ __('Nota sobre') }} {{ \App\Models\Prueba::numero($prueba->puntuacion_maxima) }}</th>
                            <th class="py-3 px-6">{{ __('Nota sobre 10') }}</th>
                            <th class="py-3 px-2 text-center">{{ __('Comentario') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($apuntes as $apunte)
                            <tr wire:key="nota-{{ $apunte->id }}">
                                <td class="px-6 py-2">
                                    {{ $apunte->alumno->nombreCompleto }}
                                    @if ($apunte->estado_id != \App\Models\AsignaturaAlumno::ESTADO_ACTIVO)
                                        <span class="text-xs text-gray-500">({{ __('baja') }})</span>
                                    @endif
                                </td>
                                <td class="px-6 py-2">{{ $apunte->grupo }}</td>
                                <td class="px-6 py-2">
                                    <div class="flex items-center gap-1">
                                        {{-- En un test, «+» en la casilla abre el diálogo de bien y mal (el «+»
                                             global de Nuevo no actúa mientras se escribe en un campo). --}}
                                        <x-input id="nota-{{ $apunte->id }}" type="text" inputmode="decimal" class="w-24 !h-10 !px-3 !text-base"
                                            wire:model.live.blur="notas.{{ $apunte->id }}.nota"
                                            :x-on:keydown="$prueba->es_test
                                                ? 'if ($event.key === \'+\' && ! $event.ctrlKey && ! $event.metaKey && ! $event.altKey) { $event.preventDefault(); $wire.abrirTest('.$apunte->id.') }'
                                                : null" />
                                        @if ($prueba->es_test)
                                            {{-- Fuera del orden de tabulación, como las flechas: tabulando se va de nota en nota. --}}
                                            <button type="button" tabindex="-1" id="btn-test-{{ $apunte->id }}"
                                                wire:click="abrirTest({{ $apunte->id }})"
                                                class="px-2 text-gray-500 hover:text-gray-800" title="{{ __('Preguntas bien y mal (+)') }}">
                                                <i class="fa-solid fa-list-check"></i>
                                            </button>
                                        @endif
                                    </div>
                                    <x-input-error for="notas.{{ $apunte->id }}.nota" class="mt-1" />
                                </td>
                                <td class="px-6 py-2">
                                    <div class="flex items-center gap-1">
                                        <x-input id="nota10-{{ $apunte->id }}" type="text" inputmode="decimal" class="w-24 !h-10 !px-3 !text-base"
                                            x-bind:tabindex="saltarNota10 ? -1 : 0"
                                            wire:model.live.blur="notas.{{ $apunte->id }}.nota10" />
                                        {{-- Sobre un NP no hay entero al que ir. --}}
                                        @if (! in_array($notas[$apunte->id]['nota10'] ?? '', ['', \App\Models\Prueba::nota(\App\Models\Prueba::NP)], true))
                                            {{-- Fuera del orden de tabulación: tabulando se va de nota en nota. --}}
                                            <button type="button" tabindex="-1" id="btn-subir-nota-{{ $apunte->id }}"
                                                wire:click="redondear({{ $apunte->id }}, 1)"
                                                class="px-2 text-gray-500 hover:text-gray-800" title="{{ __('Al entero siguiente') }}">
                                                <i class="fa-solid fa-caret-up"></i>
                                            </button>
                                            <button type="button" tabindex="-1" id="btn-bajar-nota-{{ $apunte->id }}"
                                                wire:click="redondear({{ $apunte->id }}, -1)"
                                                class="px-2 text-gray-500 hover:text-gray-800" title="{{ __('Al entero anterior') }}">
                                                <i class="fa-solid fa-caret-down"></i>
                                            </button>
                                        @endif
                                    </div>
                                    <x-input-error for="notas.{{ $apunte->id }}.nota10" class="mt-1" />
                                </td>
                                <td class="px-2 py-2 text-center">
                                    {{-- Fuera del orden de tabulación: tabulando se va de nota en nota. --}}
                                    <button type="button" tabindex="-1" id="btn-comentario-{{ $apunte->id }}"
                                        wire:click="abrirComentario({{ $apunte->id }})"
                                        @class(['px-2', 'text-green-600 hover:text-green-800' => isset($comentados[$apunte->id]), 'text-gray-400 hover:text-gray-700' => ! isset($comentados[$apunte->id])])
                                        title="{{ isset($comentados[$apunte->id]) ? __('Ver o cambiar el comentario') : __('Escribir un comentario') }}">
                                        <i @class(['fa-comment', 'fa-solid' => isset($comentados[$apunte->id]), 'fa-regular' => ! isset($comentados[$apunte->id])])></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @else
                <div class="py-3 px-6">{{ __('La asignatura no tiene alumnos.') }}</div>
            @endif
        </x-dosl.tabla>

        @if ($prueba->esNumerica())
            @livewire('pruebas.importar-notas', ['pruebaId' => $prueba->id])
            @livewire('pruebas.moodle', ['pruebaId' => $prueba->id])
        @endif

        {{-- Comentario de un alumno, con formato. El editor se crea de nuevo para cada alumno
             (wire:key) con el HTML que ya tenga, y Livewire no lo toca mientras se escribe
             (wire:ignore); lo escrito se manda al guardar. --}}
        <x-dosl.dialog-modal wire:model.live="dialogoComentario" class="backdrop-blur" maxWidth="4xl">
            <x-slot name="title">
                {{ __('Comentario') }}
            </x-slot>
            <x-slot name="subtitulo">
                {{ $alumnoComentario?->nombreCompleto }}
            </x-slot>

            <x-slot name="content">
                @if ($dialogoComentario)
                    <div wire:key="comentario-{{ $comentarioApunteId }}" wire:ignore x-data>
                        <input type="hidden" id="comentario-{{ $comentarioApunteId }}" value="{{ $comentario }}" />
                        <trix-editor input="comentario-{{ $comentarioApunteId }}" id="editor-comentario" autofocus
                            class="trix-content min-h-48 bg-white text-gray-900 rounded-md"
                            x-on:trix-change="$wire.$set('comentario', $event.target.value, false)"></trix-editor>
                    </div>
                @endif
            </x-slot>

            <x-slot name="footer">
                <x-dosl.boton-cerrar accion="cerrarComentario" />
                <button type="button" class="btn btn-guardar px-2" wire:click="guardarComentario" id="btn-guardar-comentario"
                    title="{{ __('Guardar') }}">{{ __('Guardar') }}</button>
            </x-slot>
        </x-dosl.dialog-modal>

        @if ($prueba->es_test)
            {{-- Bien y mal de un alumno: la nota va saliendo mientras se escribe. Intro, como en
                 el resto de la app, pasa de Bien a Mal, y en Mal guarda. --}}
            <x-dosl.dialog-modal wire:model.live="dialogoTest" class="backdrop-blur" maxWidth="2xl">
                <x-slot name="title">
                    {{ __('Preguntas bien y mal') }}
                </x-slot>
                <x-slot name="subtitulo">
                    {{ $alumnoTest?->nombreCompleto }}
                </x-slot>

                <x-slot name="content">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <x-label for="test-aciertos" :value="__('Bien')" />
                            <x-input id="test-aciertos" class="block mt-1 w-full" type="text" inputmode="numeric" autofocus
                                wire:model.live="aciertos" x-on:keydown.enter.prevent="document.getElementById('test-fallos').focus()" />
                            <x-input-error for="aciertos" class="mt-2" />
                        </div>
                        <div>
                            <x-label for="test-fallos" :value="__('Mal')" />
                            <x-input id="test-fallos" class="block mt-1 w-full" type="text" inputmode="numeric"
                                wire:model.live="fallos" wire:keydown.enter="guardarTest" />
                            <x-input-error for="fallos" class="mt-2" />
                        </div>
                    </div>
                    <p class="mt-4" id="test-resultado">
                        @if ($notaTest)
                            {{ __('En blanco: :blanco', ['blanco' => \App\Models\Prueba::numero($enBlanco)]) }}
                            · {{ __('Nota: :nota sobre :maxima', ['nota' => \App\Models\Prueba::numero($notaTest['nota']), 'maxima' => \App\Models\Prueba::numero($prueba->puntuacion_maxima)]) }}
                            · <strong>{{ __(':nota sobre 10', ['nota' => \App\Models\Prueba::numero($notaTest['nota_sobre_10'])]) }}</strong>
                        @else
                            {{ __('Escribe las bien y las mal (entre las dos, como mucho :preguntas).', ['preguntas' => \App\Models\Prueba::numero($prueba->puntuacion_maxima)]) }}
                        @endif
                    </p>
                </x-slot>

                <x-slot name="footer">
                    <x-dosl.boton-cerrar accion="cerrarTest" />
                    <button type="button" class="btn btn-guardar px-2" wire:click="guardarTest" id="btn-guardar-test"
                        title="{{ __('Guardar') }}">{{ __('Guardar') }}</button>
                </x-slot>
            </x-dosl.dialog-modal>
        @endif
    </x-slot>
</x-botonera-page>

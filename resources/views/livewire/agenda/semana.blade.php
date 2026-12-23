<x-botonera-page>
    <x-slot name="title">
        {{ __('Agenda') }}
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
            <x-slot name="botonera">
                <x-secondary-button type="button" id="btn-semana-anterior" wire:click="semanaAnterior" title="{{ __('Semana anterior') }}">
                    <i class="fa-solid fa-chevron-left"></i>
                </x-secondary-button>
                <x-secondary-button type="button" id="btn-semana-hoy" wire:click="hoy" title="{{ __('Esta semana') }}">
                    {{ __('Hoy') }}
                </x-secondary-button>
                <x-secondary-button type="button" id="btn-semana-siguiente" wire:click="semanaSiguiente" title="{{ __('Semana siguiente') }}">
                    <i class="fa-solid fa-chevron-right"></i>
                </x-secondary-button>
            </x-slot>

            {{-- Las sesiones de los días lectivos de la semana, y las que quedan de hoy (incluido) al
                 domingo: los días no lectivos no cuentan. --}}
            <div class="py-3 px-6 font-semibold border-b" id="agenda-cabecera">
                {{ __('Semana del :desde al :hasta', ['desde' => $desde->format('d/m/Y'), 'hasta' => $hasta->format('d/m/Y')]) }}
                · <span id="agenda-sesiones-semana">{{ trans_choice(':n sesión|:n sesiones', $sesionesSemana, ['n' => $sesionesSemana]) }}</span>
                · <span id="agenda-sesiones-quedan">{{ trans_choice('queda :n|quedan :n', $sesionesQuedan, ['n' => $sesionesQuedan]) }}</span>
            </div>

            @if (count($dias))
                {{-- Una fila por día de clase. En pantalla ancha, día, UD, previsto y realizado en
                     columnas; en el móvil, uno debajo de otro, cada uno con su etiqueta. Sin UD en
                     la asignatura no hay columna de UD. --}}
                @php($columnas = $unidades->isNotEmpty() ? 'md:grid-cols-[10rem_7rem_1fr_1fr]' : 'md:grid-cols-[10rem_1fr_1fr]')
                <div class="hidden md:grid {{ $columnas }} gap-4 px-6 py-3 font-medium border-b">
                    <div>{{ __('Día') }}</div>
                    @if ($unidades->isNotEmpty())
                        <div>{{ __('UD') }}</div>
                    @endif
                    <div>{{ __('Previsto') }}</div>
                    <div>{{ __('Realizado') }}</div>
                </div>
                <div class="divide-y">
                    @foreach ($dias as $fecha => $sesionesDia)
                        @php($dia = \Carbon\Carbon::parse($fecha))
                        @php($noLectivo = $noLectivos[$fecha] ?? null)
                        {{-- Un día no lectivo sale en gris (también si es hoy) y en vez de sus sesiones,
                             que no cuentan, dice por qué no hay clase; se puede apuntar en él igual. --}}
                        <div wire:key="agenda-dia-{{ $fecha }}" id="agenda-dia-{{ $fecha }}"
                            class="grid {{ $columnas }} gap-2 md:gap-4 px-6 py-3 {{ $noLectivo !== null ? 'bg-gray-100 dark:bg-gray-800' : ($fecha === $hoy ? 'bg-indigo-50 dark:bg-gray-700' : '') }}">
                            <div>
                                <div class="font-semibold">{{ ucfirst($dia->isoFormat('dddd D/MM')) }}</div>
                                @if ($noLectivo !== null)
                                    <div class="text-gray-500 dark:text-gray-400" id="agenda-no-lectivo-{{ $fecha }}">{{ __('No lectivo: :descripcion', ['descripcion' => $noLectivo]) }}</div>
                                @else
                                    <div class="text-gray-500 dark:text-gray-400">{{ trans_choice(':n sesión|:n sesiones', $sesionesDia, ['n' => $sesionesDia]) }}</div>
                                @endif
                            </div>
                            @if ($unidades->isNotEmpty())
                                <div>
                                    <label for="unidad-{{ $fecha }}" class="md:hidden block mb-1 font-medium">{{ __('UD') }}</label>
                                    <x-select id="unidad-{{ $fecha }}" class="w-full !h-10 !px-3 !text-base" wire:model.live="unidad.{{ $fecha }}">
                                        @foreach ($unidades as $unidadDidactica)
                                            <option value="{{ $unidadDidactica->id }}">{{ $unidadDidactica->nombre() }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                            @endif
                            <div>
                                <label for="previsto-{{ $fecha }}" class="md:hidden block mb-1 font-medium">{{ __('Previsto') }}</label>
                                <textarea id="previsto-{{ $fecha }}" rows="3" wire:model.live.blur="previsto.{{ $fecha }}"
                                    class="w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"></textarea>
                                <x-input-error for="previsto.{{ $fecha }}" class="mt-1" />
                            </div>
                            <div>
                                <label for="realizado-{{ $fecha }}" class="md:hidden block mb-1 font-medium">{{ __('Realizado') }}</label>
                                <textarea id="realizado-{{ $fecha }}" rows="3" wire:model.live.blur="realizado.{{ $fecha }}"
                                    class="w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"></textarea>
                                <x-input-error for="realizado.{{ $fecha }}" class="mt-1" />
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Por UD, las sesiones que se le dieron en su pestaña y las de los días con esa UD
                     y algo en Realizado, de todo el curso. --}}
                <div class="px-6 py-3 border-t space-y-1" id="agenda-unidades">
                    @forelse ($unidades as $unidadDidactica)
                        @php($impartidasUd = $impartidas[$unidadDidactica->id] ?? 0)
                        <p id="agenda-ud-{{ $unidadDidactica->numero }}">
                            <span class="font-semibold">{{ $unidadDidactica->nombre() }}:</span> {{ $unidadDidactica->sesiones === null ? __('sin sesiones previstas') : trans_choice(':n sesión prevista|:n sesiones previstas', $unidadDidactica->sesiones, ['n' => $unidadDidactica->sesiones]) }} · {{ trans_choice(':n impartida|:n impartidas', $impartidasUd, ['n' => $impartidasUd]) }}
                        </p>
                    @empty
                        <p>{{ __('Para marcar la UD de cada día, ponga cuántas unidades didácticas tiene en el formulario de la asignatura.') }}</p>
                    @endforelse
                </div>
            @else
                <p class="py-3 px-6">{{ __('Esta asignatura no tiene clase ningún día de la semana en el horario semanal.') }}</p>
            @endif
        </x-dosl.tabla>
    </x-slot>
</x-botonera-page>

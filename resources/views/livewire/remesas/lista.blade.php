<x-botonera-page>
    <x-slot name="title">
        {{ __('Remesas') }}
    </x-slot>
    <x-slot name="subtitulo">
        {{ __('Envíos de adeudos al banco') }}
    </x-slot>
    <x-slot name="botonera">
        <x-button type="button" class="btn btn-nuevo" wire:click="abrirNueva" title="{{ __('Nueva') }}">
            <i class="fa-solid fa-plus"> </i>{{ __('Nueva') }}
        </x-button>
        @include('livewire.parciales.boton-acceso-directo')
    </x-slot>

    <x-slot name="content">
        <x-dosl.tabla>
            <x-slot name="botonera">
                <x-secondary-button type="button" wire:click="borrarFiltro" title="{{ __('Borrar filtro') }}">
                    <i class="fa-solid fa-filter-circle-xmark mr-1"></i>{{ __('Borrar filtro') }}
                </x-secondary-button>
                @include('livewire.parciales.selector-columnas')
                <span class="ml-1 inline-block align-middle">
                    <x-dropdown align="right" width="60">
                        <x-slot name="trigger">
                            <button type="button" title="{{ __('Acciones') }}"
                                class="p-2 rounded-lg text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white hover:bg-zinc-800/5 dark:hover:bg-white/10">
                                <i class="fa-solid fa-ellipsis-vertical"></i>
                            </button>
                        </x-slot>
                        <x-slot name="content">
                            {{-- Solo si está puesta ENVIAR_EMAIL_TRANSFERENCIAS. Aquí y no en
                                 cada remesa: los que pagan por transferencia no salen en
                                 ninguna remesa. --}}
                            @if ($avisoTransferenciaActivo)
                                <x-dropdown-link href="#" wire:click="abrirAvisoTransferencia">
                                    <i class="fa-solid fa-envelope mr-1"></i>{{ __('Avisar transferencias') }}
                                </x-dropdown-link>
                            @endif
                            <x-dropdown-link href="#" wire:click="abrirImportar">
                                <i class="fa-solid fa-file-import mr-1"></i>{{ __('Importar remesa') }}
                            </x-dropdown-link>
                        </x-slot>
                    </x-dropdown>
                </span>
            </x-slot>

            <div class="py-3 px-6 flex items-center">
                @include('livewire.parciales.lineas_x_pagina')
                @include('livewire.parciales.buscador', ['placeholder' => 'Referencia'])
            </div>
            @include('livewire.parciales.filtros')

            @if (count($items))
                <table class="table-striped w-full table-auto text-sm text-left">
                    <thead class="font-medium border-b">
                        <tr>
                            @foreach ($this->columnas as $clave)
                                @switch($clave)
                                    @case('referencia')
                                        <th class="cursor-pointer py-3 px-6" wire:click="ordenar('referencia')">
                                            {{ __('Referencia') }}
                                            @if ($sort == 'referencia')
                                                <i class="fa-solid fa-sort-{{ $direction == 'asc' ? 'up' : 'down' }} float-right mt-1"></i>
                                            @else
                                                <i class="fa-solid fa-sort float-right mt-1"></i>
                                            @endif
                                        </th>
                                        @break
                                    @case('fecha_cargo')
                                        <th class="cursor-pointer py-3 px-6" wire:click="ordenar('fecha_cargo')">
                                            {{ __('Fecha de cargo') }}
                                            @if ($sort == 'fecha_cargo')
                                                <i class="fa-solid fa-sort-{{ $direction == 'asc' ? 'up' : 'down' }} float-right mt-1"></i>
                                            @else
                                                <i class="fa-solid fa-sort float-right mt-1"></i>
                                            @endif
                                        </th>
                                        @break
                                    @case('cuenta')
                                        <th class="py-3 px-6">{{ __('Cuenta de abono') }}</th>
                                        @break
                                    @case('recibos')
                                        <th class="py-3 px-6 text-right">{{ __('Recibos') }}</th>
                                        @break
                                    @case('importe')
                                        <th class="py-3 px-6 text-right">{{ __('Importe') }}</th>
                                        @break
                                    @case('devueltos')
                                        <th class="py-3 px-6 text-right">{{ __('Devueltos') }}</th>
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
                                        @case('referencia')
                                            <td class="px-6 py-4 whitespace-nowrap">{{ $item->referencia }}</td>
                                            @break
                                        @case('fecha_cargo')
                                            <td class="px-6 py-4 whitespace-nowrap">{{ $item->fecha_cargo?->format('d/m/Y') }}</td>
                                            @break
                                        @case('cuenta')
                                            <td class="px-6 py-4">{{ $item->cuentaBancaria?->iban }}</td>
                                            @break
                                        @case('recibos')
                                            <td class="px-6 py-4 text-right">{{ $item->lineas_count }}</td>
                                            @break
                                        @case('importe')
                                            <td class="px-6 py-4 text-right">
                                                {{ number_format((float) $item->lineas_sum_importe, 2, ',', '.') }}
                                            </td>
                                            @break
                                        @case('devueltos')
                                            <td class="px-6 py-4 text-right">
                                                @if ($item->lineas_devueltas_count)
                                                    <span class="text-red-700 dark:text-red-400">{{ $item->lineas_devueltas_count }}</span>
                                                    <div class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                                        {{ number_format((float) $item->lineas_devueltas_importe_sum, 2, ',', '.') }} €
                                                    </div>
                                                    @if ((float) $item->comision_devolucion_sum > 0)
                                                        <div class="text-xs text-amber-600 dark:text-amber-400 whitespace-nowrap">
                                                            {{ number_format((float) $item->comision_devolucion_sum, 2, ',', '.') }} € {{ __('gastos') }}
                                                        </div>
                                                    @endif
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            @break
                                    @endswitch
                                @endforeach
                                <td class="px-4 whitespace-nowrap">
                                    <x-button type="button" class="bg-gray-500 hover:bg-gray-600 text-white"
                                        wire:click="verDetalle({{ $item->id }})"
                                        title="{{ __('Ver los recibos de la remesa') }}">
                                        <i class="fa-solid fa-eye"> </i>
                                    </x-button>
                                    {{-- Enlace normal y no wire:navigate: es una descarga, no una página. --}}
                                    <a href="{{ route('remesas.fichero', $item) }}" class="btn-editar ml-1"
                                        title="{{ __('Descargar el fichero para el banco') }}">
                                        <i class="fa-solid fa-download"> </i>
                                    </a>
                                    {{-- Mientras quede algo en vuelo sin cobrar: dar por
                                         cobrado lo que el banco no devolvió, y marcar las
                                         devoluciones que van llegando por tandas. --}}
                                    @if ($item->lineas_pendientes_count)
                                        <x-button type="button" class="bg-green-600 hover:bg-green-700 text-white ml-1"
                                            wire:click="abrirCobro({{ $item->id }})"
                                            title="{{ __('Dar por cobrada') }}">
                                            <i class="fa-solid fa-hand-holding-dollar"> </i>
                                        </x-button>
                                    @endif
                                    {{-- Solo si está puesta ENVIAR_EMAIL_AL_ENVIAR_REMESA:
                                         el aviso nunca sale solo, hay que pulsarlo. --}}
                                    @if ($avisoRemesaActivo)
                                        <x-button type="button" class="bg-blue-600 hover:bg-blue-700 text-white ml-1"
                                            wire:click="abrirAvisoRemesa({{ $item->id }})"
                                            title="{{ __('Avisar por correo del cargo') }}">
                                            <i class="fa-solid fa-envelope"> </i>
                                        </x-button>
                                    @endif
                                    {{-- Devoluciones solo de lo ya cobrado: el banco no puede
                                         devolver un cargo que todavía no se ha dado por hecho. --}}
                                    @if ($item->lineas_devolvibles_count)
                                        <x-button type="button" class="bg-red-600 hover:bg-red-700 text-white ml-1"
                                            wire:click="abrirDevolucion({{ $item->id }})"
                                            title="{{ __('Marcar devoluciones') }}">
                                            <i class="fa-solid fa-rotate-left"> </i>
                                        </x-button>
                                    @endif
                                    {{-- Avisa por correo de lo devuelto: un correo por
                                         destinatario, juntando varios inmuebles si comparten
                                         mandato y se devolvieron en la misma tanda. --}}
                                    @if ($item->lineas_devueltas_count)
                                        <x-button type="button" class="bg-gray-600 hover:bg-gray-700 text-white ml-1"
                                            wire:click="abrirAvisoDevolucion({{ $item->id }})"
                                            title="{{ __('Avisar por correo de la devolución') }}">
                                            <i class="fa-solid fa-envelope text-red-500"> </i>
                                        </x-button>
                                    @endif
                                    {{-- Deshace TODA la tanda de devoluciones de la remesa,
                                         para corregir fecha/motivo/comisión mal tecleados. --}}
                                    @if ($item->lineas_devueltas_count)
                                        <x-button type="button" class="bg-gray-600 hover:bg-gray-700 text-white ml-1"
                                            wire:click="confirmarDeshacerDevoluciones({{ $item->id }})"
                                            title="{{ __('Deshacer las devoluciones') }}">
                                            <i class="fa-solid fa-clock-rotate-left"> </i>
                                        </x-button>
                                    @endif
                                    {{-- Comisión real que carga el banco por cada devolución,
                                         con su FRA e IVA: se lee del extracto y queda
                                         asociada a esta remesa para repartirla luego. --}}
                                    @if ($item->lineas_devueltas_count)
                                        <x-button type="button" class="bg-yellow-600 hover:bg-yellow-700 text-white ml-1"
                                            wire:click="abrirImportarComisionDevolucion({{ $item->id }})"
                                            title="{{ __('Importar comisión bancaria de devolución') }}">
                                            <i class="fa-solid fa-file-invoice-dollar"> </i>
                                        </x-button>
                                    @endif
                                    {{-- Emisión, cobros y devoluciones de esta remesa que
                                         sigan sin enlazar, sin tener que ir a Recibos. --}}
                                    @if ($item->lineas_pendientes_enlazar_count)
                                        <x-button type="button" class="bg-teal-600 hover:bg-teal-700 text-white ml-1"
                                            wire:click="enlazarContabilidadRemesa({{ $item->id }})"
                                            title="{{ __('Enlazar contabilidad') }}">
                                            <i class="fa-solid fa-link"> </i>
                                        </x-button>
                                    @endif
                                    {{-- Solo mientras no haya ningún cobro: la remesa que se
                                         generó mal y no se llegó a mandar al banco. --}}
                                    @unless ($item->lineas_cobradas_count)
                                        <x-button type="button" class="bg-gray-600 hover:bg-gray-700 text-white ml-1"
                                            wire:click="confirmarDeshacer({{ $item->id }})"
                                            title="{{ __('Deshacer la remesa') }}">
                                            <i class="fa-solid fa-trash"> </i>
                                        </x-button>
                                    @endunless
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

        {{-- Nueva remesa en dos pasos: primero las fechas, y después el repaso de lo que
             va a entrar, para poder dejar fuera a alguno antes de presentarla. --}}
        <x-dosl.dialog-modal wire:model.live="nuevaAbierta" :maxWidth="$nuevaPaso === 1 ? 'lg' : '4xl'">
            <x-slot name="title">
                {{ $nuevaPaso === 1 ? __('Nueva remesa') : __('Recibos que van a entrar') }}
            </x-slot>

            <x-slot name="content">
                @if ($nuevaPaso === 1)
                    <div class="mb-4">
                        <x-label for="nuevaVencimiento">{{ __('Vencimiento que se cobra') }}:</x-label>
                        <x-input class="block mt-1 w-full" type="date" id="nuevaVencimiento" wire:model="nuevaVencimiento" />
                        <x-input-error for="nuevaVencimiento" class="mt-1" />
                        <p class="mt-1 text-sm text-gray-500">
                            {{ __('Entran los recibos domiciliados de esa fecha que sigan pendientes y no estén ya presentados.') }}
                            {{ __('Los pendientes de vencimientos anteriores saldrán en el paso siguiente, sin marcar.') }}
                        </p>
                    </div>

                    <div>
                        <x-label for="nuevaFechaCargo">{{ __('Fecha de cargo') }}:</x-label>
                        <x-input class="block mt-1 w-full" type="date" id="nuevaFechaCargo" wire:model="nuevaFechaCargo" />
                        <x-input-error for="nuevaFechaCargo" class="mt-1" />
                        <p class="mt-1 text-sm text-gray-500">
                            {{ __('El día en que el banco carga los adeudos en la cuenta de cada propietario.') }}
                        </p>
                    </div>
                @else
                    <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">
                        {{ __('Vencimiento :vencimiento, con cargo el :cargo. Desmarca los que no quieras presentar.', [
                            'vencimiento' => \Carbon\Carbon::parse($nuevaVencimiento)->format('d/m/Y'),
                            'cargo'       => \Carbon\Carbon::parse($nuevaFechaCargo)->format('d/m/Y'),
                        ]) }}
                        @if ($recibosAremesar->contains(fn ($recibo) => $recibo->fecha_vencimiento->toDateString() < $nuevaVencimiento))
                            {{ __('Los de vencimientos anteriores salen sin marcar: marca los que quieras añadir.') }}
                        @endif
                    </p>

                    {{-- Al cambiarla se repinta la tabla tal y como irá al banco: los recibos
                         de cada propietario y cuenta, debajo de la fila de su cargo. --}}
                    <label class="inline-flex items-center gap-2 mb-3 text-sm">
                        <input type="checkbox" wire:model.live="nuevaJuntar" />
                        {{ __('Juntar en un solo cargo los recibos de cada propietario') }}
                    </label>

                    <div class="max-h-96 overflow-y-auto border rounded-lg">
                        <table class="table-striped w-full table-auto text-sm text-left">
                            <thead class="font-medium border-b">
                                <tr>
                                    <th class="py-2 px-3 w-px"></th>
                                    <th class="py-2 px-3">{{ __('Inmueble') }}</th>
                                    <th class="py-2 px-3">{{ __('Propietario') }}</th>
                                    <th class="py-2 px-3">{{ __('Cuenta') }}</th>
                                    <th class="py-2 px-3">{{ __('Vencimiento') }}</th>
                                    <th class="py-2 px-3 text-right">{{ __('Importe') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach ($cargosAremesar as $cargo)
                                    @php
                                        $junto    = $cargo->count() > 1;
                                        $clave    = $junto ? \App\Services\Recibos\GeneradorRemesa::claveCargo($cargo->first()) : null;
                                        $separado = $junto && in_array($clave, $nuevaSeparados, true);
                                    @endphp
                                    @if ($junto)
                                        {{-- Desmarcando su casilla, sus recibos van cada uno en su cargo; la
                                             fila se queda para poder volver a juntarlos. El cargo suma solo
                                             lo marcado: lo desmarcado no va al banco. --}}
                                        <tr wire:key="remesar-cargo-{{ $cargo->first()->id }}" @class(['is-active' => ! $separado])>
                                            <td class="py-2 px-3 text-center"><i class="fa-solid fa-layer-group"></i></td>
                                            <td class="py-2 px-3 whitespace-nowrap">
                                                <label class="inline-flex items-center gap-2">
                                                    <input type="checkbox" wire:click="alternarSeparado('{{ $clave }}')" @checked(! $separado) />
                                                    {{ __('Un cargo de :count recibos', ['count' => $cargo->count()]) }}
                                                </label>
                                            </td>
                                            <td class="py-2 px-3 mayusculas">{{ $cargo->first()->propietario?->persona?->nombreCompleto }}</td>
                                            <td class="py-2 px-3">{{ $cargo->first()->cuentaBancaria?->iban }}</td>
                                            <td class="py-2 px-3"></td>
                                            <td class="py-2 px-3 text-right">
                                                @unless ($separado)
                                                    {{ number_format($cargo->whereIn('id', $nuevaSeleccion)->sum('saldo'), 2, ',', '.') }}
                                                @endunless
                                            </td>
                                        </tr>
                                    @endif
                                    @foreach ($cargo as $recibo)
                                        <tr wire:key="remesar-{{ $recibo->id }}">
                                            <td class="py-2 px-3">
                                                <input type="checkbox" wire:model.live="nuevaSeleccion" value="{{ $recibo->id }}" />
                                            </td>
                                            <td @class(['py-2 px-3 whitespace-nowrap', 'pl-8' => $junto])>
                                                {{ $recibo->inmueble?->tipoInmueble?->descripcion }}
                                                {{ $recibo->inmueble?->planta }} {{ $recibo->inmueble?->puerta }}
                                            </td>
                                            <td class="py-2 px-3 mayusculas">{{ $junto ? '' : $recibo->propietario?->persona?->nombreCompleto }}</td>
                                            <td class="py-2 px-3">{{ $junto ? '' : $recibo->cuentaBancaria?->iban }}</td>
                                            <td class="py-2 px-3 whitespace-nowrap">{{ $recibo->fecha_vencimiento->format('d/m/Y') }}</td>
                                            <td class="py-2 px-3 text-right">{{ number_format((float) $recibo->saldo, 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <p class="mt-3 font-medium">
                        {{ __('Marcados') }}: {{ count($nuevaSeleccion) }} {{ __('de') }} {{ count($recibosAremesar) }}
                        @if ($nuevaJuntar)
                            {{ __('en :count cargos', ['count' => $cargosQueVan]) }}
                        @endif
                        —
                        {{ number_format($recibosAremesar->whereIn('id', $nuevaSeleccion)->sum('saldo'), 2, ',', '.') }}
                    </p>
                @endif
            </x-slot>

            <x-slot name="footer">
                @if ($nuevaPaso === 1)
                    <x-secondary-button type="button" wire:click="$set('nuevaAbierta', false)">
                        {{ __('Cancelar') }}
                    </x-secondary-button>
                    <x-button type="button" class="ml-2" wire:click="repasarRemesa">
                        {{ __('Continuar') }}
                    </x-button>
                @else
                    <x-secondary-button type="button" wire:click="volverAFechas">
                        {{ __('Atrás') }}
                    </x-secondary-button>
                    <x-button type="button" class="ml-2" wire:click="generar">
                        {{ __('Generar remesa') }}
                    </x-button>
                @endif
            </x-slot>
        </x-dosl.dialog-modal>

        {{-- Dar por cobrada: lo que no volvió devuelto. --}}
        <x-dosl.dialog-modal wire:model.live="cobroAbierto" maxWidth="lg">
            <x-slot name="title">
                {{ __('Dar la remesa por cobrada') }}
            </x-slot>

            <x-slot name="content">
                <p class="mb-4 text-sm text-gray-600 dark:text-gray-400">
                    {{ __('Se dan por cobrados todos los recibos de la remesa que no estén marcados como devueltos. Los que ya estén cobrados se quedan como están.') }}
                </p>

                <x-label for="cobroFecha">{{ __('Fecha del cobro') }}:</x-label>
                <x-input class="block mt-1 w-full" type="date" id="cobroFecha" wire:model="cobroFecha" />
                <x-input-error for="cobroFecha" class="mt-1" />
                <p class="mt-1 text-sm text-gray-500">
                    {{ __('Viene puesta la fecha de cargo de la remesa, que es cuando el banco movió el dinero.') }}
                </p>
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button type="button" wire:click="$set('cobroAbierto', false)">
                    {{ __('Cancelar') }}
                </x-secondary-button>
                <x-button type="button" class="ml-2" wire:click="cobrarRemesa">
                    {{ __('Sí, dar por cobrada') }}
                </x-button>
            </x-slot>
        </x-dosl.dialog-modal>

        {{-- Devoluciones: solo lo que sigue en vuelo. Se abre tantas veces como tandas
             mande el banco. --}}
        <x-dosl.dialog-modal wire:model.live="devolucionAbierta" maxWidth="4xl">
            <x-slot name="title">
                {{ __('Marcar devoluciones') }}
            </x-slot>

            <x-slot name="content">
                <div class="flex gap-4 mb-4">
                    <div class="w-1/3">
                        <x-label for="devolucionFecha">{{ __('Fecha de la devolución') }}:</x-label>
                        <x-input class="block mt-1 w-full" type="date" id="devolucionFecha" wire:model="devolucionFecha" />
                        <x-input-error for="devolucionFecha" class="mt-1" />
                    </div>
                    <div class="flex-1">
                        <x-label for="devolucionMotivo">{{ __('Motivo') }}:</x-label>
                        <x-input class="block mt-1 w-full" type="text" id="devolucionMotivo"
                            wire:model="devolucionMotivo" placeholder="{{ __('Sin fondos, cuenta cancelada…') }}" />
                        <x-input-error for="devolucionMotivo" class="mt-1" />
                    </div>
                    <div class="w-1/5">
                        <x-label for="devolucionGastos">{{ __('Comisión por devolución') }}:</x-label>
                        <x-input class="block mt-1 w-full text-right" type="number" step="0.01" min="0"
                            id="devolucionGastos" wire:model="devolucionGastos" placeholder="0,00" />
                        <x-input-error for="devolucionGastos" class="mt-1" />
                    </div>
                </div>

                {{-- El fichero del banco solo marca las casillas; aplicar sigue siendo un
                     acto aparte, porque puede traer líneas de otra remesa. --}}
                <div class="flex items-end gap-3 mb-4 p-3 border rounded-lg bg-gray-50 dark:bg-zinc-800">
                    <div class="flex-1">
                        <x-label for="devolucionFichero">{{ __('Fichero de devoluciones del banco') }} (pain.002):</x-label>
                        <input class="block mt-1 w-full text-sm" type="file" id="devolucionFichero"
                            accept=".xml,text/xml,application/xml" wire:model="devolucionFichero" />
                        <x-input-error for="devolucionFichero" class="mt-1" />
                    </div>
                    <x-secondary-button type="button" wire:click="cargarFicheroDevoluciones"
                        wire:loading.attr="disabled" wire:target="devolucionFichero,cargarFicheroDevoluciones">
                        {{ __('Marcar las del fichero') }}
                    </x-secondary-button>
                </div>

                @if ($devolucionSinCasar)
                    <div class="mb-4 p-3 border border-amber-400 rounded-lg text-sm">
                        <p class="font-medium text-amber-700 dark:text-amber-400">
                            {{ __('Del fichero se han quedado fuera :count, por no ser de esta remesa o constar ya devueltas:', ['count' => count($devolucionSinCasar)]) }}
                        </p>
                        <ul class="mt-1 list-disc list-inside">
                            @foreach ($devolucionSinCasar as $suelta)
                                <li>
                                    <span class="mayusculas">{{ $suelta['deudor'] }}</span>
                                    — {{ number_format((float) $suelta['importe'], 2, ',', '.') }} €
                                    <span class="text-gray-500">({{ $suelta['referencia'] }})</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="max-h-96 overflow-y-auto border rounded-lg">
                    <table class="table-striped w-full table-auto text-sm text-left">
                        <thead class="font-medium border-b">
                            <tr>
                                <th class="py-2 px-3 w-px"></th>
                                <th class="py-2 px-3">{{ __('Inmueble') }}</th>
                                <th class="py-2 px-3">{{ __('Propietario') }}</th>
                                <th class="py-2 px-3">{{ __('Cuenta') }}</th>
                                <th class="py-2 px-3 text-right">{{ __('Importe') }}</th>
                                <th class="py-2 px-3">{{ __('Devuelto') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($cargosDevolucion as $cargo)
                                @php
                                    $junto = $cargo->count() > 1;
                                    // Una casilla por cargo: el banco devuelve el adeudo
                                    // entero. Las ya devueltas se ven, pero sin casilla: no
                                    // se vuelven a marcar. Tampoco las que no llegaron a
                                    // cobrarse, que no tienen nada que devolver.
                                    $devolvible = in_array($cargo->first()->id, $cabezasDevolucion, true);
                                @endphp
                                @if ($junto)
                                    <tr wire:key="devolver-cargo-{{ $cargo->first()->id }}" class="is-active">
                                        <td class="py-2 px-3">
                                            @if ($devolvible)
                                                <input type="checkbox" wire:model.live="devolucionSeleccion" value="{{ $cargo->first()->id }}" />
                                            @endif
                                        </td>
                                        <td class="py-2 px-3 whitespace-nowrap">
                                            {{ __('Un cargo de :count recibos', ['count' => $cargo->count()]) }}
                                        </td>
                                        <td class="py-2 px-3 mayusculas">{{ $cargo->first()->recibo?->propietario?->persona?->nombreCompleto }}</td>
                                        <td class="py-2 px-3">{{ $cargo->first()->iban }}</td>
                                        <td class="py-2 px-3 text-right">{{ number_format((float) $cargo->sum('importe'), 2, ',', '.') }}</td>
                                        <td class="py-2 px-3"></td>
                                    </tr>
                                @endif
                                @foreach ($cargo as $linea)
                                    <tr wire:key="devolver-{{ $linea->id }}"
                                        @class(['opacity-60' => $linea->estaDevuelta()])>
                                        <td class="py-2 px-3">
                                            @if (! $junto && $devolvible)
                                                <input type="checkbox" wire:model.live="devolucionSeleccion" value="{{ $linea->id }}" />
                                            @endif
                                        </td>
                                        <td @class(['py-2 px-3 whitespace-nowrap', 'pl-8' => $junto])>
                                            {{ $linea->recibo?->inmueble?->tipoInmueble?->descripcion }}
                                            {{ $linea->recibo?->inmueble?->planta }} {{ $linea->recibo?->inmueble?->puerta }}
                                        </td>
                                        <td class="py-2 px-3 mayusculas">{{ $junto ? '' : $linea->recibo?->propietario?->persona?->nombreCompleto }}</td>
                                        <td class="py-2 px-3">{{ $junto ? '' : $linea->iban }}</td>
                                        <td class="py-2 px-3 text-right">{{ number_format((float) $linea->importe, 2, ',', '.') }}</td>
                                        <td class="py-2 px-3 whitespace-nowrap">
                                            @if ($linea->estaDevuelta())
                                                <span class="text-red-700 dark:text-red-400">
                                                    <i class="fa-solid fa-rotate-left"></i>
                                                    {{ $linea->fecha_devolucion->format('d/m/Y') }}
                                                </span>
                                                @if ($linea->motivo_devolucion)
                                                    <span class="text-gray-500">— {{ $linea->motivo_devolucion }}</span>
                                                @endif
                                                @if ((float) $linea->gastos_devolucion > 0)
                                                    <span class="text-gray-500">
                                                        (+{{ number_format((float) $linea->gastos_devolucion, 2, ',', '.') }} €)
                                                    </span>
                                                @endif
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-input-error for="devolucionSeleccion" class="mt-2" />
                <p class="mt-3 font-medium">{{ __('Marcados') }}: {{ count($devolucionSeleccion) }}</p>
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button type="button" wire:click="$set('devolucionAbierta', false)">
                    {{ __('Cancelar') }}
                </x-secondary-button>
                <x-button type="button" class="ml-2 bg-red-600 hover:bg-red-700" wire:click="marcarDevueltos">
                    {{ __('Marcar como devueltos') }}
                </x-button>
            </x-slot>
        </x-dosl.dialog-modal>

        {{-- Alta de una remesa ya presentada por otro programa: se sube el pain.008 real
             y se casan sus líneas con recibos nuestros por IBAN e importe, para poder
             casar más tarde su devolución por el EndToEndId original. --}}
        <x-dosl.dialog-modal wire:model.live="importarAbierto" maxWidth="4xl">
            <x-slot name="title">
                {{ __('Importar remesa') }}
            </x-slot>

            <x-slot name="content">
                <div class="flex items-end gap-3 mb-4 p-3 border rounded-lg bg-gray-50 dark:bg-zinc-800">
                    <div class="flex-1">
                        <x-label for="importarFichero">{{ __('Fichero de la remesa presentada') }} (pain.008):</x-label>
                        <input class="block mt-1 w-full text-sm" type="file" id="importarFichero"
                            accept=".xml,text/xml,application/xml" wire:model="importarFichero" />
                        <x-input-error for="importarFichero" class="mt-1" />
                    </div>
                    <x-secondary-button type="button" wire:click="analizarFichero"
                        wire:loading.attr="disabled" wire:target="importarFichero,analizarFichero">
                        {{ __('Analizar fichero') }}
                    </x-secondary-button>
                </div>

                @if ($importarAnalisis)
                    <div class="mb-4">
                        <x-label for="importarFechaCargo">{{ __('Fecha de cargo') }}:</x-label>
                        <x-input class="block mt-1 w-1/3" type="date" id="importarFechaCargo" wire:model="importarFechaCargo" />
                        <x-input-error for="importarFechaCargo" class="mt-1" />
                    </div>

                    @if ($importarAnalisis['yaImportadas'])
                        <div class="mb-4 p-3 border rounded-lg text-sm text-gray-500">
                            {{ __('Ya estaban importadas (mismo EndToEndId): :count', ['count' => count($importarAnalisis['yaImportadas'])]) }}
                        </div>
                    @endif

                    @if ($importarAnalisis['sinCasar'])
                        <div class="mb-4 p-3 border border-amber-400 rounded-lg text-sm">
                            <p class="font-medium text-amber-700 dark:text-amber-400">
                                {{ __('No se han podido casar con ningún recibo:') }}
                            </p>
                            <ul class="mt-1 list-disc list-inside">
                                @foreach ($importarAnalisis['sinCasar'] as $suelta)
                                    <li>
                                        <span class="mayusculas">{{ $suelta['deudor'] }}</span>
                                        — {{ number_format((float) $suelta['importe'], 2, ',', '.') }} €
                                        <span class="text-gray-500">({{ $suelta['motivo'] }})</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="max-h-96 overflow-y-auto border rounded-lg">
                        <table class="table-striped w-full table-auto text-sm text-left">
                            <thead class="font-medium border-b">
                                <tr>
                                    <th class="py-2 px-3 w-px"></th>
                                    <th class="py-2 px-3">{{ __('Inmueble') }}</th>
                                    <th class="py-2 px-3">{{ __('Deudor') }}</th>
                                    <th class="py-2 px-3">{{ __('IBAN') }}</th>
                                    <th class="py-2 px-3 text-right">{{ __('Importe') }}</th>
                                    <th class="py-2 px-3">{{ __('Estado del recibo') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach ($importarAnalisis['candidatas'] as $indice => $candidata)
                                    <tr wire:key="importar-{{ $indice }}">
                                        <td class="py-2 px-3">
                                            <input type="checkbox" wire:model.live="importarSeleccion" value="{{ $indice }}" />
                                        </td>
                                        <td class="py-2 px-3 whitespace-nowrap">{{ $candidata['inmueble'] }}</td>
                                        <td class="py-2 px-3 mayusculas">{{ $candidata['deudor'] }}</td>
                                        <td class="py-2 px-3">{{ $candidata['iban'] }}</td>
                                        <td class="py-2 px-3 text-right">{{ number_format((float) $candidata['importe'], 2, ',', '.') }}</td>
                                        <td class="py-2 px-3">
                                            @if ($candidata['estado'] === \App\Models\TipoEstadoRecibo::COBRADO)
                                                <span class="text-amber-600 dark:text-amber-400">{{ __('Ya cobrado') }}</span>
                                            @else
                                                {{ __('Generado') }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <x-input-error for="importarSeleccion" class="mt-2" />
                    <p class="mt-3 font-medium">{{ __('Marcados') }}: {{ count($importarSeleccion) }}</p>
                @endif
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button type="button" wire:click="$set('importarAbierto', false)">
                    {{ __('Cancelar') }}
                </x-secondary-button>
                @if ($importarAnalisis && $importarAnalisis['candidatas'])
                    <x-button type="button" class="ml-2" wire:click="confirmarImportar">
                        {{ __('Importar remesa') }}
                    </x-button>
                @endif
            </x-slot>
        </x-dosl.dialog-modal>

        {{-- Lo que entró en la remesa. Solo lectura: una remesa presentada no se corrige,
             lo que venga después son devoluciones. --}}
        <x-dosl.dialog-modal wire:model.live="detalleAbierto" maxWidth="4xl">
            <x-slot name="title">
                {{ __('Recibos de la remesa') }} {{ $remesaDetalle?->referencia }}
            </x-slot>

            <x-slot name="content">
                @if (count($lineasDetalle))
                    <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">
                        {{ __('Cargo el :cargo — :count recibos, :importe', [
                            'cargo'   => $remesaDetalle?->fecha_cargo?->format('d/m/Y'),
                            'count'   => count($lineasDetalle),
                            'importe' => number_format((float) $lineasDetalle->sum('importe'), 2, ',', '.').' €',
                        ]) }}
                        @if (count($cargosDetalle) < count($lineasDetalle))
                            — {{ __('van al banco en :count cargos', ['count' => count($cargosDetalle)]) }}
                        @endif
                    </p>

                    <div class="max-h-96 overflow-y-auto border rounded-lg">
                        <table class="table-striped w-full table-auto text-sm text-left">
                            <thead class="font-medium border-b">
                                <tr>
                                    <th class="py-2 px-3">{{ __('Inmueble') }}</th>
                                    <th class="py-2 px-3">{{ __('Propietario') }}</th>
                                    <th class="py-2 px-3">{{ __('Cuenta') }}</th>
                                    <th class="py-2 px-3 text-right">{{ __('Importe') }}</th>
                                    <th class="py-2 px-3">{{ __('Situación') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach ($cargosDetalle as $cargo)
                                    @php
                                        $junto = $cargo->count() > 1;
                                    @endphp
                                    @if ($junto)
                                        <tr wire:key="detalle-cargo-{{ $cargo->first()->id }}" class="is-active">
                                            <td class="py-2 px-3 whitespace-nowrap">
                                                {{ __('Un cargo de :count recibos', ['count' => $cargo->count()]) }}
                                            </td>
                                            <td class="py-2 px-3 mayusculas">{{ $cargo->first()->recibo?->propietario?->persona?->nombreCompleto }}</td>
                                            <td class="py-2 px-3">{{ $cargo->first()->iban }}</td>
                                            <td class="py-2 px-3 text-right">{{ number_format((float) $cargo->sum('importe'), 2, ',', '.') }}</td>
                                            <td class="py-2 px-3"></td>
                                        </tr>
                                    @endif
                                    @foreach ($cargo as $linea)
                                        <tr wire:key="detalle-{{ $linea->id }}">
                                            <td @class(['py-2 px-3 whitespace-nowrap', 'pl-8' => $junto])>
                                                {{ $linea->recibo?->inmueble?->tipoInmueble?->descripcion }}
                                                {{ $linea->recibo?->inmueble?->planta }} {{ $linea->recibo?->inmueble?->puerta }}
                                            </td>
                                            <td class="py-2 px-3 mayusculas">{{ $junto ? '' : $linea->recibo?->propietario?->persona?->nombreCompleto }}</td>
                                            <td class="py-2 px-3">{{ $junto ? '' : $linea->iban }}</td>
                                            <td class="py-2 px-3 text-right">{{ number_format((float) $linea->importe, 2, ',', '.') }}</td>
                                            <td class="py-2 px-3 whitespace-nowrap">
                                                @if ($linea->fecha_devolucion)
                                                    <span class="text-red-600">
                                                        {{ __('Devuelto') }} {{ $linea->fecha_devolucion->format('d/m/Y') }}
                                                    </span>
                                                    @if ($linea->motivo_devolucion)
                                                        <div class="text-xs text-gray-500">{{ $linea->motivo_devolucion }}</div>
                                                    @endif
                                                @elseif ($linea->cobros_count)
                                                    <span class="text-green-600">{{ __('Cobrado') }}</span>
                                                @else
                                                    <span class="text-gray-500">{{ __('Presentado') }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-sm text-gray-500">{{ __('Esta remesa no tiene recibos.') }}</p>
                @endif
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button type="button" wire:click="$set('detalleAbierto', false)">
                    <i class="fa-solid fa-door-closed mr-1"></i> {{ __('Cerrar') }}
                </x-secondary-button>
                {{-- Cierra el modal y abre el PDF inline en otra pestaña; se imprime o
                     guarda desde el propio visor del navegador. El modal se renderiza
                     aunque esté cerrado, así que sin remesaDetalle no hay href que armar. --}}
                @if ($remesaDetalle)
                    <a href="{{ route('remesas.informe', $remesaDetalle) }}" target="_blank"
                        wire:click="$set('detalleAbierto', false)"
                        class="ml-2 inline-flex items-center px-4 py-2 bg-gray-800 dark:bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-white dark:text-gray-800 uppercase tracking-widest hover:bg-gray-700 dark:hover:bg-white focus:bg-gray-700 dark:focus:bg-white active:bg-gray-900 dark:active:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition ease-in-out duration-150">
                        <i class="fa-solid fa-print mr-1"></i> {{ __('Imprimir') }}
                    </a>
                @endif
            </x-slot>
        </x-dosl.dialog-modal>

        {{-- Aviso a los que pagan por transferencia. A diferencia de la remesa, aquí no
             hay nada que presentar al banco: solo se elige a quién se le recuerda que
             tiene que ingresar. Sale todo marcado y se desmarca lo que no toque. --}}
        <x-dosl.dialog-modal wire:model.live="avisoTransferenciaAbierto" maxWidth="4xl">
            <x-slot name="title">
                {{ __('Avisar a los que pagan por transferencia') }}
            </x-slot>

            <x-slot name="content">
                <div class="mb-3 w-64">
                    <x-label for="avisoVencimiento">{{ __('Vencimiento') }}:</x-label>
                    <x-input class="block mt-1 w-full" type="date" id="avisoVencimiento"
                        wire:model.live="avisoVencimiento" />
                </div>

                @if (count($recibosAavisar))
                    <div class="max-h-96 overflow-y-auto border rounded-lg">
                        <table class="table-striped w-full table-auto text-sm text-left">
                            <thead class="font-medium border-b">
                                <tr>
                                    <th class="py-2 px-3 w-px"></th>
                                    <th class="py-2 px-3">{{ __('Inmueble') }}</th>
                                    <th class="py-2 px-3">{{ __('Propietario') }}</th>
                                    <th class="py-2 px-3">{{ __('Correo') }}</th>
                                    <th class="py-2 px-3">{{ __('Último aviso') }}</th>
                                    <th class="py-2 px-3 text-right">{{ __('Pendiente') }}</th>
                                    <th class="py-2 px-3 w-px"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach ($recibosAavisar as $recibo)
                                    @php($correoRecibo = $recibo->propietario?->correo())
                                    <tr wire:key="avisar-{{ $recibo->id }}">
                                        <td class="py-2 px-3">
                                            <input type="checkbox" wire:model.live="avisoSeleccion" value="{{ $recibo->id }}" />
                                        </td>
                                        <td class="py-2 px-3 whitespace-nowrap">
                                            {{ $recibo->inmueble?->planta }} {{ $recibo->inmueble?->puerta }}
                                        </td>
                                        <td class="py-2 px-3 mayusculas">{{ $recibo->propietario?->persona?->nombreCompleto }}</td>
                                        <td class="py-2 px-3">
                                            @if ($correoRecibo)
                                                {{ $correoRecibo->valor }}
                                                @unless ($correoRecibo->estaValidado())
                                                    <i class="fa-solid fa-envelope text-red-500 ml-1"
                                                        title="{{ __('No validado') }}"></i>
                                                @endunless
                                            @else
                                                {{-- Sin dirección no se le puede avisar; se ve
                                                     aquí para no contarlo como enviado. --}}
                                                <span class="text-amber-600">{{ __('sin correo') }}</span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-3 whitespace-nowrap text-gray-500">
                                            {{ $recibo->avisos->first()?->enviado_at?->format('d/m/Y') ?? '—' }}
                                        </td>
                                        <td class="py-2 px-3 text-right">{{ number_format((float) $recibo->saldo, 2, ',', '.') }}</td>
                                        <td class="py-2 px-3">
                                            <button type="button" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                                                wire:click="toggleConCopiaTransferencia({{ $recibo->id }})"
                                                title="{{ __('Añadir CC/CCO') }}">
                                                <i class="fa-solid fa-plus"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    @if (in_array($recibo->id, $avisoConCopia))
                                        <tr wire:key="avisar-copia-{{ $recibo->id }}">
                                            <td></td>
                                            <td colspan="6" class="pb-2 px-3">
                                                <div class="flex gap-2">
                                                    <div class="flex-1">
                                                        <x-input class="block w-full text-xs" type="email" placeholder="CC"
                                                            wire:model.blur="avisoCc.{{ $recibo->id }}" />
                                                        <x-input-error for="avisoCc.{{ $recibo->id }}" class="mt-1" />
                                                    </div>
                                                    <div class="flex-1">
                                                        <x-input class="block w-full text-xs" type="email" placeholder="CCO"
                                                            wire:model.blur="avisoCco.{{ $recibo->id }}" />
                                                        <x-input-error for="avisoCco.{{ $recibo->id }}" class="mt-1" />
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <p class="mt-3 font-medium">
                        {{ __('Marcados') }}: {{ count($avisoSeleccion) }} {{ __('de') }} {{ count($recibosAavisar) }}
                    </p>
                @else
                    <p class="text-sm text-gray-500">
                        {{ __('No hay recibos por transferencia pendientes con ese vencimiento.') }}
                    </p>
                @endif
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button type="button" wire:click="$set('avisoTransferenciaAbierto', false)">
                    {{ __('Cancelar') }}
                </x-secondary-button>
                <x-button type="button" class="ml-2" wire:click="enviarAvisosTransferencia">
                    {{ __('Enviar avisos') }}
                </x-button>
            </x-slot>
        </x-dosl.dialog-modal>

        {{-- Avisar del cargo: un correo por cargo (un recibo, o los de un propietario si se
             juntaron), con casilla para dejar a alguien fuera y "+" para CC/CCO antes de
             mandar nada. --}}
        <x-dosl.dialog-modal wire:model.live="avisoRemesaAbierto" maxWidth="2xl">
            <x-slot name="title">
                {{ __('Avisar por correo del cargo') }}
            </x-slot>

            <x-slot name="content">
                <div class="max-h-96 overflow-y-auto border rounded-lg">
                    <table class="table-striped w-full table-auto text-sm text-left">
                        <thead class="font-medium border-b">
                            <tr>
                                <th class="py-2 px-3 w-px">
                                    <input type="checkbox" wire:click="toggleTodosAvisoRemesa"
                                        @checked(count($avisoRemesaSeleccion) === count($avisoRemesaLineas))
                                        title="{{ __('Marcar/desmarcar todos') }}" />
                                </th>
                                <th class="py-2 px-3">{{ __('Propietario') }}</th>
                                <th class="py-2 px-3">{{ __('Correo') }}</th>
                                <th class="py-2 px-3 text-right">{{ __('Importe') }}</th>
                                <th class="py-2 px-3 w-px"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($avisoRemesaLineas as $linea)
                                <tr wire:key="aviso-remesa-{{ $linea['linea_id'] }}">
                                    <td class="py-2 px-3">
                                        <input type="checkbox" wire:model.live="avisoRemesaSeleccion" value="{{ $linea['linea_id'] }}" />
                                    </td>
                                    <td class="py-2 px-3">
                                        <span class="mayusculas">{{ $linea['nombre'] }}</span>
                                        @if (($linea['recibos'] ?? 1) > 1)
                                            <span class="text-xs text-gray-500">
                                                — {{ __('un cargo de :count recibos', ['count' => $linea['recibos']]) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-2 px-3">
                                        {{ $linea['correo'] }}
                                        @unless ($linea['validado'])
                                            <i class="fa-solid fa-envelope text-red-500 ml-1"
                                                title="{{ __('No validado') }}"></i>
                                        @endunless
                                    </td>
                                    <td class="py-2 px-3 text-right">{{ number_format((float) $linea['importe'], 2, ',', '.') }}</td>
                                    <td class="py-2 px-3">
                                        <button type="button" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                                            wire:click="toggleConCopiaRemesa({{ $linea['linea_id'] }})"
                                            title="{{ __('Añadir CC/CCO') }}">
                                            <i class="fa-solid fa-plus"></i>
                                        </button>
                                    </td>
                                </tr>
                                @if (in_array($linea['linea_id'], $avisoRemesaConCopia))
                                    <tr wire:key="aviso-remesa-copia-{{ $linea['linea_id'] }}">
                                        <td></td>
                                        <td colspan="4" class="pb-2 px-3">
                                            <div class="flex gap-2">
                                                <div class="flex-1">
                                                    <x-input class="block w-full text-xs" type="email" placeholder="CC"
                                                        wire:model.blur="avisoRemesaCc.{{ $linea['linea_id'] }}" />
                                                    <x-input-error for="avisoRemesaCc.{{ $linea['linea_id'] }}" class="mt-1" />
                                                </div>
                                                <div class="flex-1">
                                                    <x-input class="block w-full text-xs" type="email" placeholder="CCO"
                                                        wire:model.blur="avisoRemesaCco.{{ $linea['linea_id'] }}" />
                                                    <x-input-error for="avisoRemesaCco.{{ $linea['linea_id'] }}" class="mt-1" />
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-3 font-medium">
                    {{ __('Marcados') }}: {{ count($avisoRemesaSeleccion) }} {{ __('de') }} {{ count($avisoRemesaLineas) }}
                </p>
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button type="button" wire:click="$set('avisoRemesaAbierto', false)">
                    {{ __('Cancelar') }}
                </x-secondary-button>
                <x-button type="button" class="ml-2" wire:click="enviarAvisoRemesa">
                    {{ __('Enviar') }}
                </x-button>
            </x-slot>
        </x-dosl.dialog-modal>

        {{-- Avisar de las devoluciones: un correo por destinatario (varios inmuebles del
             mismo propietario devueltos en la misma tanda van juntos), con su importe
             total y casilla para dejar a alguien fuera antes de mandar nada. --}}
        <x-dosl.dialog-modal wire:model.live="avisoDevolucionAbierto" maxWidth="2xl">
            <x-slot name="title">
                {{ __('Avisar de las devoluciones') }}
            </x-slot>

            <x-slot name="content">
                <div class="max-h-96 overflow-y-auto border rounded-lg">
                    <table class="table-striped w-full table-auto text-sm text-left">
                        <thead class="font-medium border-b">
                            <tr>
                                <th class="py-2 px-3 w-px"></th>
                                <th class="py-2 px-3">{{ __('Destinatario') }}</th>
                                <th class="py-2 px-3">{{ __('Correo') }}</th>
                                <th class="py-2 px-3 text-right">{{ __('Importe') }}</th>
                                <th class="py-2 px-3 w-px"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($avisoDevolucionGrupos as $indice => $grupo)
                                <tr wire:key="aviso-devolucion-{{ $indice }}">
                                    <td class="py-2 px-3">
                                        <input type="checkbox" wire:model.live="avisoDevolucionSeleccion" value="{{ $indice }}" />
                                    </td>
                                    <td class="py-2 px-3 mayusculas">{{ $grupo['nombre'] }}</td>
                                    <td class="py-2 px-3">
                                        {{ $grupo['correo'] }}
                                        @unless ($grupo['validado'])
                                            <i class="fa-solid fa-envelope text-red-500 ml-1"
                                                title="{{ __('No validado') }}"></i>
                                        @endunless
                                    </td>
                                    <td class="py-2 px-3 text-right">{{ number_format((float) $grupo['importe'], 2, ',', '.') }}</td>
                                    <td class="py-2 px-3">
                                        <button type="button" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                                            wire:click="toggleConCopiaDevolucion({{ $indice }})"
                                            title="{{ __('Añadir CC/CCO') }}">
                                            <i class="fa-solid fa-plus"></i>
                                        </button>
                                    </td>
                                </tr>
                                @if (in_array($indice, $avisoDevolucionConCopia))
                                    <tr wire:key="aviso-devolucion-copia-{{ $indice }}">
                                        <td></td>
                                        <td colspan="4" class="pb-2 px-3">
                                            <div class="flex gap-2">
                                                <div class="flex-1">
                                                    <x-input class="block w-full text-xs" type="email" placeholder="CC"
                                                        wire:model.blur="avisoDevolucionCc.{{ $indice }}" />
                                                    <x-input-error for="avisoDevolucionCc.{{ $indice }}" class="mt-1" />
                                                </div>
                                                <div class="flex-1">
                                                    <x-input class="block w-full text-xs" type="email" placeholder="CCO"
                                                        wire:model.blur="avisoDevolucionCco.{{ $indice }}" />
                                                    <x-input-error for="avisoDevolucionCco.{{ $indice }}" class="mt-1" />
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-3 font-medium">
                    {{ __('Marcados') }}: {{ count($avisoDevolucionSeleccion) }} {{ __('de') }} {{ count($avisoDevolucionGrupos) }}
                </p>
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button type="button" wire:click="$set('avisoDevolucionAbierto', false)">
                    {{ __('Cancelar') }}
                </x-secondary-button>
                <x-button type="button" class="ml-2" wire:click="enviarAvisoDevolucion">
                    {{ __('Enviar') }}
                </x-button>
            </x-slot>
        </x-dosl.dialog-modal>

        @livewire('comisiones-bancarias.importar-csv')
    </x-slot>
</x-botonera-page>

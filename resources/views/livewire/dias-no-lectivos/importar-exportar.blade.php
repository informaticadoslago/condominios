<div>
    {{-- Exportar: el JSON en un recuadro, para copiarlo o guardarlo en un fichero.
         copiar(): clipboard moderno cuando el navegador lo deja (hace falta https), y si no,
         el textarea de toda la vida. guardar(): el fichero lo hace el propio navegador. --}}
    <x-dosl.dialog-modal wire:model.live="verExportar" class="backdrop-blur" maxWidth="2xl">
        <x-slot name="title">
            {{ __('Exportar días no lectivos') }}
        </x-slot>

        <x-slot name="content">
            <div x-data="{
                    copiado: false,
                    copiar() {
                        const texto = this.$refs.exportado.value;
                        const hecho = () => { this.copiado = true; setTimeout(() => this.copiado = false, 2000) };
                        if (navigator.clipboard && window.isSecureContext) {
                            navigator.clipboard.writeText(texto).then(hecho);
                            return;
                        }
                        this.$refs.exportado.select();
                        document.execCommand('copy');
                        hecho();
                    },
                    guardar() {
                        const blob = new Blob([this.$refs.exportado.value], { type: 'application/json' });
                        const enlace = document.createElement('a');
                        enlace.href = URL.createObjectURL(blob);
                        enlace.download = $wire.nombreFichero;
                        document.body.appendChild(enlace);
                        enlace.click();
                        document.body.removeChild(enlace);
                        URL.revokeObjectURL(enlace.href);
                    }
                }">
                <textarea id="dnl-json-exportado" x-ref="exportado" readonly rows="14"
                    class="block w-full font-mono text-xs border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">{{ $jsonExportado }}</textarea>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <x-secondary-button type="button" id="btn-copiar-dias-no-lectivos" x-on:click="copiar()" title="{{ __('Copiar al portapapeles') }}">
                        <i class="fa-regular fa-copy mr-1"></i>{{ __('Copiar') }}
                    </x-secondary-button>
                    <x-secondary-button type="button" id="btn-guardar-dias-no-lectivos" x-on:click="guardar()" title="{{ __('Guardar en un fichero') }}">
                        <i class="fa-solid fa-download mr-1"></i>{{ __('Guardar') }}
                    </x-secondary-button>
                    <span x-show="copiado" x-transition class="text-sm text-green-700 dark:text-green-400">
                        {{ __('Copiado') }}
                    </span>
                </div>
            </div>
        </x-slot>

        <x-slot name="footer">
            <x-dosl.boton-cerrar />
        </x-slot>
    </x-dosl.dialog-modal>

    {{-- Importar, en dos pasos: el JSON se pega (o se lee de un fichero) en el recuadro,
         y «Importar» lo comprueba e importa. Si hay errores no se importa nada y se listan aquí.
         Al leer un fichero se escribe en el recuadro y se lanza su evento input, para que
         wire:model se entere como si se hubiera pegado. --}}
    <x-dosl.dialog-modal wire:model.live="verImportar" class="backdrop-blur" maxWidth="2xl">
        <x-slot name="title">
            {{ __('Importar días no lectivos') }}
        </x-slot>

        <x-slot name="content">
            <div x-data="{
                    leer(evento) {
                        const fichero = evento.target.files[0];
                        if (!fichero) return;
                        const lector = new FileReader();
                        lector.onload = () => {
                            this.$refs.texto.value = lector.result;
                            this.$refs.texto.dispatchEvent(new Event('input'));
                        };
                        lector.readAsText(fichero);
                        evento.target.value = '';
                    }
                }">
                <p class="text-sm">
                    {{ __('Pegue el JSON con los periodos o léalo de un fichero. Cada periodo lleva fecha_inicio y fecha_fin (aaaa-mm-dd) y descripcion.') }}
                </p>
                <textarea id="dnl-json-importar" x-ref="texto" wire:model="json" rows="12"
                    class="mt-2 block w-full font-mono text-xs border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm"
                    placeholder='[{"fecha_inicio": "2026-12-23", "fecha_fin": "2027-01-07", "descripcion": "Navidad"}]'></textarea>
                <input type="file" accept=".json,application/json" x-ref="fichero" class="hidden" x-on:change="leer($event)">
                <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2">
                    <x-secondary-button type="button" id="btn-leer-fichero-dias-no-lectivos" x-on:click="$refs.fichero.click()" title="{{ __('Leer un fichero JSON') }}">
                        <i class="fa-solid fa-file-import mr-1"></i>{{ __('Leer fichero') }}
                    </x-secondary-button>
                    <label class="inline-flex items-center gap-1">
                        <input type="radio" id="dnl-modo-combinar" wire:model="modo" value="{{ \App\Livewire\DiasNoLectivos\ImportarExportar::COMBINAR }}">
                        {{ __('Combinar con los que hay') }}
                    </label>
                    <label class="inline-flex items-center gap-1">
                        <input type="radio" id="dnl-modo-sustituir" wire:model="modo" value="{{ \App\Livewire\DiasNoLectivos\ImportarExportar::SUSTITUIR }}">
                        {{ __('Sustituir los que hay') }}
                    </label>
                </div>

                @if ($errores)
                    <div id="dnl-errores-importar" class="mt-4 text-sm text-red-600 dark:text-red-400">
                        <p class="font-semibold">{{ __('No se ha importado nada:') }}</p>
                        <ul class="mt-1 list-disc pl-5 space-y-1">
                            @foreach ($errores as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </x-slot>

        <x-slot name="footer">
            <x-dosl.boton-cerrar />
            <button type="button" id="btn-importar-dias-no-lectivos" class="btn btn-guardar px-2" wire:click="importar"
                title="{{ __('Importar') }}">{{ __('Importar') }}</button>
        </x-slot>
    </x-dosl.dialog-modal>
</div>

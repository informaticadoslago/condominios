{{-- Gráfica de evolución de un componente con el trait ConEvolucionPorTramos.
     Parámetros: $prefijoId (de los id de los botones) y $sinDatos (el aviso si no hay nada en el periodo).

     La gráfica (Chart.js) se crea una vez y después solo se le cambian los datos:
     por eso el canvas va en wire:ignore y se repinta cuando cambia $wire.serie. --}}
@php($total = array_sum($serie['importes']))
<div x-data="{
    pintar(serie) {
        if (! serie || ! window.Chart) return;

        const euros = v => new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(v);
        const oscuro = document.documentElement.classList.contains('dark');
        const texto = oscuro ? '#d1d5db' : '#374151';
        const rejilla = oscuro ? 'rgba(255,255,255,0.12)' : 'rgba(0,0,0,0.08)';
        let grafica = Chart.getChart(this.$refs.lienzo);

        if (! grafica) {
            grafica = new Chart(this.$refs.lienzo, {
                type: 'bar',
                data: { labels: [], datasets: [{ label: @js(__('Gasto')), data: [], backgroundColor: '#0066cc', borderRadius: 3 }] },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: c => euros(c.parsed.y) } },
                    },
                    scales: {
                        x: { ticks: { color: texto }, grid: { display: false } },
                        y: { beginAtZero: true, ticks: { color: texto, callback: v => euros(v) }, grid: { color: rejilla } },
                    },
                },
            });
        }

        grafica.data.labels = [...serie.etiquetas];
        grafica.data.datasets[0].data = [...serie.importes];
        grafica.update();
    }
}" x-effect="pintar($wire.serie)">
    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 mb-4">
        <div class="inline-flex rounded-md shadow-sm" role="group">
            @foreach (['1m' => __('1 mes'), '3m' => __('3 meses'), '6m' => __('6 meses'), '1a' => __('1 año'), 'todo' => __('Todo')] as $clave => $etiqueta)
                <button type="button" id="{{ $prefijoId }}-periodo-{{ $clave }}" wire:click="$set('periodo', '{{ $clave }}')"
                    @class([
                        'px-3 py-1.5 text-sm border border-gray-300 dark:border-gray-600 -ml-px first:ml-0 first:rounded-l-md last:rounded-r-md',
                        'bg-gray-800 text-white dark:bg-gray-200 dark:text-gray-900' => $periodo === $clave,
                        'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700' => $periodo !== $clave,
                    ])>
                    {{ $etiqueta }}
                </button>
            @endforeach
        </div>

        <div class="inline-flex rounded-md shadow-sm" role="group">
            @foreach (['dia' => __('Por día'), 'semana' => __('Por semana'), 'mes' => __('Por mes'), 'anio' => __('Por año')] as $clave => $etiqueta)
                <button type="button" id="{{ $prefijoId }}-agrupacion-{{ $clave }}" wire:click="$set('agrupacion', '{{ $clave }}')"
                    @class([
                        'px-3 py-1.5 text-sm border border-gray-300 dark:border-gray-600 -ml-px first:ml-0 first:rounded-l-md last:rounded-r-md',
                        'bg-gray-800 text-white dark:bg-gray-200 dark:text-gray-900' => $agrupacion === $clave,
                        'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700' => $agrupacion !== $clave,
                    ])>
                    {{ $etiqueta }}
                </button>
            @endforeach
        </div>

        <div class="ml-auto text-base text-gray-900 dark:text-gray-100">
            {{ __('Total') }}: <span class="font-semibold">{{ number_format($total, 2, ',', '.') }} €</span>
        </div>
    </div>

    @if (! count($serie['etiquetas']))
        <div class="py-2">{{ $sinDatos }}</div>
    @endif

    <div class="relative h-[28rem]" wire:ignore>
        <canvas x-ref="lienzo"></canvas>
    </div>
</div>

{{-- Caja con scroll propio para las rejillas anchas y largas (notas). Sin ella la tabla rueda a
     lo ancho, pero su barra sale debajo de la última fila y con muchos alumnos queda fuera de la
     pantalla. Aquí la caja llega hasta el borde de abajo de la ventana (como poco 300 px), así que
     las dos barras se ven siempre; el thead de la tabla lleva sticky top-0 para no perderse al
     bajar. wire:ignore.self: que Livewire, al repintar, no le quite el alto que le pone Alpine.
     Para las columnas fijas (ver ConColumnasFijas), la caja apunta dónde empieza cada columna
     (--izq-0, --izq-1…), midiendo la cabecera cada vez que cambia de ancho. --}}
<div wire:ignore.self
    x-data="{
        alto: null,
        init() {
            this.medir();
            this.medirColumnas();
            const observador = new ResizeObserver(() => this.medirColumnas());
            this.$el.querySelectorAll('thead tr:first-child > th').forEach((th) => observador.observe(th));
        },
        medir() {
            const arriba = this.$el.getBoundingClientRect().top + window.scrollY;
            this.alto = Math.max(300, window.innerHeight - arriba - 16);
        },
        medirColumnas() {
            let izquierda = 0;
            this.$el.querySelectorAll('thead tr:first-child > th').forEach((th, i) => {
                this.$el.style.setProperty('--izq-' + i, izquierda + 'px');
                izquierda += th.getBoundingClientRect().width;
            });
        },
    }"
    x-on:resize.window.debounce.150ms="medir(); medirColumnas()"
    :style="alto ? { maxHeight: alto + 'px' } : {}"
    {{ $attributes->merge(['class' => 'overflow-auto']) }}>
    {{ $slot }}
</div>

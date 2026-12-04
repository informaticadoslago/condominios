{{-- Caja con scroll propio para las rejillas anchas y largas (notas). Sin ella la tabla rueda a
     lo ancho, pero su barra sale debajo de la última fila y con muchos alumnos queda fuera de la
     pantalla. Aquí la caja llega hasta el borde de abajo de la ventana (como poco 300 px), así que
     las dos barras se ven siempre; el thead de la tabla lleva sticky top-0 para no perderse al
     bajar. wire:ignore.self: que Livewire, al repintar, no le quite el alto que le pone Alpine. --}}
<div wire:ignore.self
    x-data="{
        alto: null,
        medir() {
            const arriba = this.$el.getBoundingClientRect().top + window.scrollY;
            this.alto = Math.max(300, window.innerHeight - arriba - 16);
        },
    }"
    x-init="medir()" x-on:resize.window.debounce.150ms="medir()"
    :style="alto ? { maxHeight: alto + 'px' } : {}"
    {{ $attributes->merge(['class' => 'overflow-auto']) }}>
    {{ $slot }}
</div>

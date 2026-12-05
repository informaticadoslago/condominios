<?php

namespace App\Livewire\Traits;

use App\Models\PreferenciaLista;
use Livewire\Attributes\Locked;

/**
 * Columnas fijas a la izquierda en una rejilla ancha (la tabla va en x-dosl.caja-rejilla).
 * Cada cabecera lleva una chincheta (x-dosl.chincheta): en una columna suelta, la fija junto
 * con las de su izquierda; en una fija, la suelta junto con las de su derecha. Lo fijado se
 * recuerda por usuario y pantalla; de entrada, solo la primera (el alumno).
 *
 * Cada celda (cabecera, filas y pie) lleva style="{{ $this->estiloFija($columna) }}", con la
 * columna contada desde 0. La caja mide dónde empieza cada columna (--izq-0, --izq-1…).
 */
trait ConColumnasFijas
{
    /** Cuántas columnas, contando desde la izquierda, están fijas. */
    #[Locked]
    public int $fijas = 1;

    public function mountConColumnasFijas(): void
    {
        $this->fijas = max(0, (int) (PreferenciaLista::recordar($this->claveColumnasFijas())['fijas'] ?? 1));
    }

    public function fijar(int $columna): void
    {
        $this->fijas = max(0, $columna < $this->fijas ? $columna : $columna + 1);
        PreferenciaLista::guardar($this->claveColumnasFijas(), ['fijas' => $this->fijas]);
    }

    /**
     * El estilo de una celda de la columna $columna (desde 0): si es fija, pegada a la
     * izquierda donde empieza su columna y con el fondo de su fila, para que no se vea lo que
     * pasa por debajo; la última fija, con una raya a la derecha.
     */
    public function estiloFija(int $columna): string
    {
        if ($columna >= $this->fijas) {
            return '';
        }

        return "position: sticky; left: var(--izq-{$columna}, 0px); z-index: 1; background-color: inherit;"
            .($columna == $this->fijas - 1 ? ' box-shadow: inset -1px 0 0 var(--color-gray-300);' : '');
    }

    protected function claveColumnasFijas(): string
    {
        return $this->getName().'.columnas-fijas';
    }
}

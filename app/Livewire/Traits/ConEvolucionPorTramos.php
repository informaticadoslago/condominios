<?php

namespace App\Livewire\Traits;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Gráfica de evolución de unos importes (ventana con Chart.js): la suma por
 * día, semana, mes o año, del último mes, 3 meses, 6 meses, año o de todo.
 * Los tramos sin importes salen a cero. La vista es el parcial
 * livewire.parciales.evolucion-gasto, que pinta lo que hay en $serie.
 *
 * El componente que lo use debe implementar:
 *   protected function importesPorDia(?CarbonImmutable $desde): Collection  // 'Y-m-d' => importe, por día ascendente
 *
 * y abrirla con abrirEvolucion(). importesPorDia() se llama en cada cambio de
 * periodo o agrupación: es la que tiene que limitarse a lo que el usuario puede
 * ver (la comunidad activa...). Si se abre con otro periodo que el último mes,
 * redefinir periodoInicial().
 */
trait ConEvolucionPorTramos
{
    /** Periodo => meses hacia atrás desde hoy (null: todo). */
    const PERIODOS = ['1m' => 1, '3m' => 3, '6m' => 6, '1a' => 12, 'todo' => null];

    /** Agrupación con la que se abre cada periodo. */
    const AGRUPACION_DE = ['1m' => 'dia', '3m' => 'semana', '6m' => 'semana', '1a' => 'mes', 'todo' => 'anio'];

    const AGRUPACIONES = ['dia', 'semana', 'mes', 'anio'];

    public bool $abrir = false;

    public string $periodo = '1m';

    public string $agrupacion = 'dia';

    /** Lo que se pinta: ['etiquetas' => [...], 'importes' => [...]], un elemento por tramo. */
    #[Locked]
    public array $serie = ['etiquetas' => [], 'importes' => []];

    /** Sumados por día en la base de datos; los días se reparten aquí en sus tramos. */
    abstract protected function importesPorDia(?CarbonImmutable $desde): Collection;

    protected function periodoInicial(): string
    {
        return '1m';
    }

    protected function abrirEvolucion(): void
    {
        $this->periodo    = $this->periodoInicial();
        $this->agrupacion = self::AGRUPACION_DE[$this->periodo];
        $this->calcular();
        $this->abrir = true;
    }

    /** Cada periodo se abre con su agrupación; después se puede cambiar. */
    public function updatedPeriodo()
    {
        if (! array_key_exists($this->periodo, self::PERIODOS)) {
            $this->periodo = $this->periodoInicial();
        }
        $this->agrupacion = self::AGRUPACION_DE[$this->periodo];
        $this->calcular();
    }

    public function updatedAgrupacion()
    {
        if (! in_array($this->agrupacion, self::AGRUPACIONES, true)) {
            $this->agrupacion = self::AGRUPACION_DE[$this->periodo];
        }
        $this->calcular();
    }

    private function calcular(): void
    {
        $hoy   = CarbonImmutable::today();
        $meses = self::PERIODOS[$this->periodo];
        $desde = $meses ? $hoy->subMonthsNoOverflow($meses) : null;

        $porDia = $this->importesPorDia($desde);

        if ($porDia->isEmpty()) {
            $this->serie = ['etiquetas' => [], 'importes' => []];

            return;
        }

        $desde ??= CarbonImmutable::parse($porDia->keys()->first());
        $hasta  = $hoy->max(CarbonImmutable::parse($porDia->keys()->last()));

        // Todos los tramos del periodo, a cero, para que la gráfica no tenga saltos.
        $tramos = [];
        for ($dia = $this->inicioDeTramo($desde); $dia <= $hasta; $dia = $this->siguienteTramo($dia)) {
            $tramos[$dia->toDateString()] = 0.0;
        }
        foreach ($porDia as $dia => $importe) {
            $tramos[$this->inicioDeTramo(CarbonImmutable::parse($dia))->toDateString()] += (float) $importe;
        }

        $this->serie = [
            'etiquetas' => array_map(fn ($dia) => $this->etiqueta(CarbonImmutable::parse($dia)), array_keys($tramos)),
            'importes'  => array_map(fn ($importe) => round($importe, 2), array_values($tramos)),
        ];
    }

    private function inicioDeTramo(CarbonImmutable $dia): CarbonImmutable
    {
        return match ($this->agrupacion) {
            'semana' => $dia->startOfWeek(CarbonImmutable::MONDAY),
            'mes'    => $dia->startOfMonth(),
            'anio'   => $dia->startOfYear(),
            default  => $dia->startOfDay(),
        };
    }

    private function siguienteTramo(CarbonImmutable $inicio): CarbonImmutable
    {
        return match ($this->agrupacion) {
            'semana' => $inicio->addWeek(),
            'mes'    => $inicio->addMonth(),
            'anio'   => $inicio->addYear(),
            default  => $inicio->addDay(),
        };
    }

    /** La semana se nombra por su lunes. */
    private function etiqueta(CarbonImmutable $inicio): string
    {
        return match ($this->agrupacion) {
            'mes'   => $inicio->format('m/Y'),
            'anio'  => $inicio->format('Y'),
            default => $inicio->format('d/m/y'),
        };
    }
}

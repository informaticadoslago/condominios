<?php

namespace App\Livewire\Proveedores;

use App\Livewire\Traits\ConEvolucionPorTramos;
use App\Models\FacturaProveedor;
use App\Models\Proveedor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Gráfica de la evolución del gasto con un proveedor de la comunidad activa: la
 * suma del importe de sus facturas por la fecha de la factura. Se abre en el
 * último año, por mes.
 */
class EvolucionGasto extends Component
{
    use ConEvolucionPorTramos;

    #[Locked]
    public ?int $proveedorId = null;

    #[On('abrir-evolucion-proveedor')]
    public function mostrar($id)
    {
        $proveedor = $this->proveedorDeLaComunidad($id);
        if (! $proveedor) {
            return;
        }

        $this->proveedorId = $proveedor->id;
        $this->abrirEvolucion();
    }

    protected function periodoInicial(): string
    {
        return '1a';
    }

    /** Siempre dentro de la comunidad activa, también al cambiar de periodo o agrupación. */
    protected function importesPorDia(?CarbonImmutable $desde): Collection
    {
        return FacturaProveedor::deComunidad(session('comunidad_actual_id'))
            ->where('proveedor_id', $this->proveedorId)
            ->when($desde, fn ($q) => $q->where('fecha_factura', '>=', $desde->toDateString()))
            ->selectRaw('fecha_factura as dia, SUM(importe) as importe')
            ->groupBy('fecha_factura')
            ->orderBy('fecha_factura')
            ->toBase()
            ->pluck('importe', 'dia');
    }

    private function proveedorDeLaComunidad($id): ?Proveedor
    {
        return Proveedor::with('persona')
            ->whereHas('persona', fn ($p) => $p->where('comunidad_id', session('comunidad_actual_id')))
            ->find($id);
    }

    public function render()
    {
        $proveedor = $this->proveedorId ? $this->proveedorDeLaComunidad($this->proveedorId) : null;

        return view('livewire.proveedores.evolucion-gasto', compact('proveedor'));
    }
}

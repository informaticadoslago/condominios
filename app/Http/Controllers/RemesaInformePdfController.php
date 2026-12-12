<?php

namespace App\Http\Controllers;

use App\Models\LineaRemesa;
use App\Models\Remesa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * El listado de recibos de una remesa para revisarla: inmueble, propietario e importe,
 * con el total al pie. Inline, para verla e imprimirla o guardarla desde el propio
 * visor del navegador.
 *
 * Los recibos juntados en un mismo cargo salen debajo de la fila de su cargo, con lo
 * que suma: es la cantidad que verá el banco.
 */
class RemesaInformePdfController extends Controller
{
    public function __invoke(Remesa $remesa): Response
    {
        abort_unless($remesa->comunidad_id == session('comunidad_actual_id'), 404);

        $lineas = $remesa->lineas()
            ->with(['recibo.inmueble.tipoInmueble', 'recibo.propietario.persona'])
            ->get();

        $porPiso = fn (LineaRemesa $linea) => sprintf('%03s-%03s',
            $linea->recibo?->inmueble?->planta,
            $linea->recibo?->inmueble?->puerta,
        );

        // Por planta y puerta, dentro de cada cargo y entre cargos (por su primer piso).
        $cargos = LineaRemesa::porCargo($lineas)
            ->map(fn ($cargo) => $cargo->sortBy($porPiso)->values())
            ->sortBy(fn ($cargo) => $porPiso($cargo->first()))
            ->values();

        $pdf = Pdf::loadView('pdf.remesa-informe', [
            'remesa' => $remesa,
            'cargos' => $cargos,
            'total'  => $lineas->sum('importe'),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("remesa-{$remesa->referencia}.pdf");
    }
}

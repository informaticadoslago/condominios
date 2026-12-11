<?php

namespace App\Http\Controllers;

use App\Models\Comunidad;
use App\Models\Contacto;
use App\Models\CuentaBancaria;
use App\Models\Estado;
use App\Models\Inmueble;
use App\Models\Propietario;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Fichas de propietarios: media hoja A4 por inmueble, con sus propietarios vigentes
 * (documento, cuota y contactos) y la cuenta con la que se le cobra.
 *
 * Los inmuebles marcados en la lista (?inmuebles=1,2) o, sin ninguno, todos los de la
 * comunidad, en el orden natural del edificio.
 */
class FichasPropietariosPdfController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $comunidadId = session('comunidad_actual_id');

        $inmuebles = Inmueble::with([
            'tipoInmueble',
            'propietarios.persona.tipoDocumentoIdentificativo',
            'propietarios.persona.contactos.tipo',
            'propietarios.cuentasBancarias.entidadBancaria',
            'propietarios.cuentasBancarias.mandatoActivo',
            'propietarios.cuentasBancarias.personaComunidad',
            'formaPagoVigente.formaDePago',
            'formaPagoVigente.cuentaBancaria.entidadBancaria',
            'formaPagoVigente.cuentaBancaria.mandatoActivo',
            'formaPagoVigente.cuentaBancaria.personaComunidad',
        ])
            ->where('comunidad_id', $comunidadId)
            ->when($request->filled('inmuebles'), fn ($q) => $q->whereIn('id', $this->ids($request->query('inmuebles'))))
            ->get();

        // Pedidos unos ids y ninguno de esta comunidad: 404, como en la plantilla SEPA.
        abort_if($request->filled('inmuebles') && $inmuebles->isEmpty(), 404);

        $fichas = Inmueble::ordenarPorPlanta($inmuebles)
            ->map(fn (Inmueble $inmueble) => $this->ficha($inmueble))
            ->all();

        return Pdf::loadView('pdf.fichas-propietarios', [
            'comunidad' => Comunidad::find($comunidadId)?->nombre,
            'fichas'    => $fichas,
        ])->setPaper('a4', 'portrait')->stream('fichas-propietarios.pdf');
    }

    private function ficha(Inmueble $inmueble): array
    {
        $propietarios = $inmueble->propietarios
            ->sortBy([
                fn ($a, $b) => (float) $b->pivot->cuota_percent <=> (float) $a->pivot->cuota_percent,
                fn ($a, $b) => strnatcasecmp($a->persona->nombreCompleto, $b->persona->nombreCompleto),
            ])
            ->map(fn (Propietario $propietario) => [
                'nombre'    => $propietario->persona->nombreCompleto,
                'documento' => trim(($propietario->persona->tipoDocumentoIdentificativo?->nombre ?? '').' '.$propietario->persona->documento_identificativo),
                'cuota'     => (float) $propietario->pivot->cuota_percent,
                'contactos' => $propietario->persona->contactos
                    ->where('estado_id', Estado::ESTADO_ACTIVO)
                    ->sortBy('tipo_contacto_id')
                    ->map(fn (Contacto $contacto) => [
                        'tipo'  => $contacto->descripcion ?: $contacto->tipo?->nombre,
                        'valor' => $contacto->valor,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        $cuenta = $this->cuentaConMandato($inmueble);

        return [
            'piso'         => $inmueble->nomenclaturaOSugerida(),
            'tipo'         => $inmueble->tipoInmueble?->descripcion,
            'coeficiente'  => (float) $inmueble->coeficiente,
            'propietarios' => $propietarios,
            'formaDePago'  => $inmueble->formaPagoVigente?->formaDePago?->descripcion,
            'cuenta'       => $cuenta ? [
                'iban'    => formatIbanSegments($cuenta->iban),
                'entidad' => $cuenta->entidadBancaria?->descripcion,
                'titular' => $cuenta->titularReal()?->nombreCompleto,
                'mandato' => $cuenta->mandatoActivo->referencia,
                'firma'   => $cuenta->mandatoActivo->fecha_firma?->format('d/m/Y'),
            ] : null,
        ];
    }

    /**
     * La única cuenta que interesa a la comunidad: la que tiene mandato SEPA. Un
     * propietario puede tener varias; si hay más de una con mandato, manda la de la
     * forma de pago del inmueble. Sin ninguna, la ficha lo dice en vez de enseñar otra.
     */
    private function cuentaConMandato(Inmueble $inmueble): ?CuentaBancaria
    {
        return collect([$inmueble->formaPagoVigente?->cuentaBancaria])
            ->merge($inmueble->propietarios->flatMap->cuentasBancarias)
            ->first(fn (?CuentaBancaria $cuenta) => $cuenta
                && $cuenta->estado_id == CuentaBancaria::ESTADO_ACTIVA
                && $cuenta->mandatoActivo?->comunidad_id == $inmueble->comunidad_id);
    }

    /** @return list<int> */
    private function ids(?string $lista): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $lista))));
    }
}

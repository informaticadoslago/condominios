<?php

namespace App\Services\Recibos;

use App\Exceptions\MandatoSepaFaltanteException;
use App\Models\LineaRemesa;
use App\Models\MandatoSepa;
use App\Models\Recibo;
use App\Models\Remesa;
use Digitick\Sepa\GroupHeader;
use Digitick\Sepa\PaymentInformation;
use Digitick\Sepa\TransferFile\Factory\TransferFileFacadeFactory;
use Illuminate\Support\Collection;

/**
 * XML de adeudos directos (pain.008) de una remesa, con digitick/sepa-xml.
 *
 * Todos los adeudos van como RCUR: decisión tomada, ver MandatoSepa::secuencia().
 *
 * Los importes se pasan en CÉNTIMOS enteros, que es lo que espera el paquete: los
 * recibos guardan euros con dos decimales, así que se convierten aquí y una sola vez.
 *
 * Un adeudo por cargo, no por línea: las líneas juntadas en un mismo cargo (recibos de un
 * propietario, ver GeneradorRemesa::cargos) van en un único adeudo por la suma.
 */
final class FicheroRemesaSepa
{
    public function generar(Remesa $remesa): string
    {
        $remesa->load([
            'comunidad',
            'cuentaBancaria.entidadBancaria',
            'lineas.recibo.inmueble',
            'lineas.recibo.cuentaBancaria.entidadBancaria',
            'lineas.recibo.propietario.persona',
        ]);

        $comunidad = $remesa->comunidad;
        $acreedor  = mb_substr((string) $comunidad->nombre, 0, 70);

        // Sin esto el banco rechaza el fichero («7001: La identificación del
        // presentador»): InitgPty necesita su <Id>, no solo el nombre. El presentador
        // es la propia comunidad, así que se reutiliza su identificador de acreedor.
        $cabecera = new GroupHeader($remesa->referencia, $acreedor);
        $cabecera->setInitiatingPartyId($this->limpiar($comunidad->identificador_acreedor_sepa));

        $fichero = TransferFileFacadeFactory::createDirectDebitWithGroupHeader($cabecera, 'pain.008.001.02');

        $pago = [
            'id'                  => $remesa->referencia,
            'creditorName'        => $acreedor,
            'creditorAccountIBAN' => $this->limpiar($remesa->cuentaBancaria->iban),
            'seqType'             => PaymentInformation::S_RECURRING,
            'creditorId'          => $this->limpiar($comunidad->identificador_acreedor_sepa),
            'localInstrumentCode' => 'CORE',
            'dueDate'             => $remesa->fecha_cargo->format('Y-m-d'),
        ];

        if ($bic = $remesa->cuentaBancaria->entidadBancaria?->bic) {
            $pago['creditorAgentBIC'] = $bic;
        }

        $fichero->addPaymentInfo($remesa->referencia, $pago);

        $mandatos = $this->mandatosPorCuenta($remesa);

        $this->comprobarMandatos($remesa, $mandatos);

        foreach (LineaRemesa::porCargo($remesa->lineas) as $lineas) {
            // Todas las de un cargo comparten cuenta (ver GeneradorRemesa::cargos): la
            // primera da el IBAN, el mandato y el identificador del adeudo.
            $linea   = $lineas->first();
            $recibo  = $linea->recibo;
            $cuenta  = $recibo->cuentaBancaria;
            $mandato = $mandatos[$recibo->cuenta_bancaria_id];

            $adeudo = [
                // Se suman céntimos, no euros: sumar decimales en coma flotante puede
                // dejar el total un céntimo por debajo al redondear.
                'amount'                => $lineas->sum(fn (LineaRemesa $l) => (int) round((float) $l->importe * 100)),
                'debtorIban'            => $this->limpiar($linea->iban),
                'debtorName'            => mb_substr((string) $cuenta->titularReal()?->nombreCompleto, 0, 70),
                'debtorMandate'         => $mandato->referencia,
                'debtorMandateSignDate' => $mandato->fecha_firma->format('Y-m-d'),
                'remittanceInformation' => $this->concepto($lineas->pluck('recibo')),
                // La primera línea del cargo, que es única por intento de cobro: si el
                // recibo se devuelve y se vuelve a presentar, el segundo adeudo lleva otro.
                // Al leer la devolución, de esa línea se llega a todo su cargo.
                'endToEndId'            => $remesa->referencia.'-'.$linea->id,
            ];

            if ($bic = $cuenta->entidadBancaria?->bic) {
                $adeudo['debtorBic'] = $bic;
            }

            $fichero->addTransfer($remesa->referencia, $adeudo);
        }

        return $fichero->asXML();
    }

    /** @return array<int, MandatoSepa> */
    private function mandatosPorCuenta(Remesa $remesa): array
    {
        // Solo el ACTIVO: uno cancelado no puede acabar en el fichero que se manda al
        // banco, aunque la cuenta llegara a tener más de uno con el tiempo.
        return MandatoSepa::where('comunidad_id', $remesa->comunidad_id)
            ->where('estado_id', MandatoSepa::ESTADO_ACTIVO)
            ->whereIn('cuenta_bancaria_id', $remesa->lineas->pluck('recibo.cuenta_bancaria_id')->unique())
            ->get()
            ->keyBy('cuenta_bancaria_id')
            ->all();
    }

    /**
     * Antes de montar el XML: si algún recibo de la remesa se quedó sin mandato ACTIVO
     * (se permite domiciliar sin él, a la espera del papel firmado, o el mandato se
     * canceló después de generar el recibo), se avisa con nombres en vez de romper con
     * un "Undefined array key" al buscarlo en el bucle principal.
     *
     * @param array<int, MandatoSepa> $mandatos
     */
    private function comprobarMandatos(Remesa $remesa, array $mandatos): void
    {
        $faltan = $remesa->lineas
            ->reject(fn ($linea) => isset($mandatos[$linea->recibo->cuenta_bancaria_id]))
            ->map(function ($linea) {
                $recibo   = $linea->recibo;
                $inmueble = trim(($recibo->inmueble?->planta ?? '').' '.($recibo->inmueble?->puerta ?? ''));

                return trim($inmueble.' ('.$recibo->propietario?->persona?->nombreCompleto.')');
            })
            ->unique()
            ->values();

        if ($faltan->isNotEmpty()) {
            throw new MandatoSepaFaltanteException(
                __('No se puede generar el fichero: falta el mandato SEPA de :inmuebles.', [
                    'inmuebles' => $faltan->implode(', '),
                ])
            );
        }
    }

    /**
     * Lo que verá el propietario en su extracto: «Recibo 3 1 A», o con un cargo de varios,
     * «Recibos 3 1 A, 3 G 5». El aviso por correo del cargo enseña este mismo texto.
     *
     * @param  Collection<int, Recibo>  $recibos
     */
    public function concepto(Collection $recibos): string
    {
        $recibos = $recibos->filter()->values();

        $cada = $recibos->map(function (Recibo $recibo) {
            $inmueble = trim(($recibo->inmueble?->planta ?? '').' '.($recibo->inmueble?->puerta ?? ''));

            return trim($recibo->numero_pago.' '.$inmueble);
        });

        $etiqueta = $recibos->count() > 1 ? __('Recibos') : __('Recibo');

        // El banco no admite más de 140 caracteres.
        return mb_substr(trim($etiqueta.' '.$cada->implode(', ')), 0, 140);
    }

    private function limpiar(?string $valor): string
    {
        return strtoupper(str_replace(' ', '', (string) $valor));
    }
}

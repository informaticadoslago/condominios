<?php

namespace App\Mail;

use App\Models\LineaRemesa;
use App\Models\Recibo;
use App\Services\Recibos\FicheroRemesaSepa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * Avisa al propietario de que se le va a cargar un recibo domiciliado.
 *
 * Se construye desde la línea de remesa y no desde el recibo: el importe que se le va a
 * cobrar es el de la línea (el saldo en el momento de remesar), y la fecha de cargo y la
 * cuenta son de ese envío concreto.
 *
 * Si la línea va en un cargo con otras (recibos del mismo propietario juntados al
 * generar la remesa), el correo es del cargo entero: el total, cada recibo con su
 * importe y el concepto con el que lo verá en el banco.
 */
class AvisoRemesa extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /**
     * Protected, no public: Laravel inyecta en la vista las propiedades públicas DESPUÉS
     * de los datos de view(), y una pública llamada igual que una clave la pisaría.
     */
    public function __construct(
        protected LineaRemesa $linea,
        ?string $idioma = null,
    ) {
        $this->onQueue('EnviarCorreo');
        $this->locale($idioma ?? config('app.locale'));
    }

    public function asunto(): string
    {
        return __('Aviso de cargo — :comunidad', [
            'comunidad' => $this->linea->remesa?->comunidad?->nombre,
        ]);
    }

    /**
     * Las líneas de su cargo, ella incluida.
     *
     * @return Collection<int, LineaRemesa>
     */
    public function lineas(): Collection
    {
        return $this->linea->delMismoCargo()
            ->load(['recibo.propietario.persona', 'recibo.inmueble', 'recibo.presupuesto']);
    }

    public function build()
    {
        $lineas = $this->lineas();
        $recibo = $lineas->first()?->recibo;

        return $this->subject($this->asunto())
            ->view('emails.aviso-remesa', [
                'nombre'     => $recibo?->propietario?->persona?->nombreCompleto,
                'comunidad'  => $this->linea->remesa?->comunidad?->nombre,
                'importe'    => $this->euros($lineas->sum('importe')),
                'fechaCargo' => $this->linea->remesa?->fecha_cargo?->format('d/m/Y'),
                // Solo los últimos dígitos: el correo no es sitio para el IBAN entero, y
                // con eso basta para que reconozca su cuenta.
                'cuenta'    => $this->ultimosDigitos($this->linea->iban),
                'inmueble'  => $this->nombreInmueble($recibo),
                'concepto'  => $this->concepto($recibo),
                // Con más de uno, cada recibo con su importe y el texto del adeudo, para
                // que reconozca en el extracto un cargo que no cuadra con ninguna cuota.
                'recibos' => $lineas->count() > 1
                    ? $lineas->map(fn (LineaRemesa $linea) => [
                        'inmueble' => $this->nombreInmueble($linea->recibo),
                        'concepto' => $this->concepto($linea->recibo),
                        'importe'  => $this->euros($linea->importe),
                    ])->all()
                    : [],
                'conceptoBanco'  => app(FicheroRemesaSepa::class)->concepto($lineas->pluck('recibo')),
                'correoContacto' => $this->linea->remesa?->comunidad?->correo_contacto,
            ]);
    }

    private function euros($importe): string
    {
        return number_format((float) $importe, 2, ',', '.').' €';
    }

    private function ultimosDigitos(?string $iban): string
    {
        return $iban ? '···'.mb_substr($iban, -4) : '';
    }

    private function nombreInmueble(?Recibo $recibo): string
    {
        $inmueble = $recibo?->inmueble;

        if (! $inmueble) {
            return '';
        }

        $partes = [];

        // No usar truthy: la planta "0" (bajo) es un valor válido, no un vacío.
        if ($inmueble->planta !== null && $inmueble->planta !== '') {
            $partes[] = __('PL. :planta', ['planta' => $inmueble->planta]);
        }

        if ($inmueble->puerta !== null && $inmueble->puerta !== '') {
            $partes[] = __('PTA. :puerta', ['puerta' => $inmueble->puerta]);
        }

        return implode(' ', $partes);
    }

    private function concepto(?Recibo $recibo): string
    {
        if (! $recibo) {
            return '';
        }

        return trim(__(':presupuesto — Cuota :numero de :anho', [
            'presupuesto' => $recibo->presupuesto?->nombre,
            'numero'      => $recibo->numero_pago,
            'anho'        => $recibo->presupuesto?->anho,
        ]));
    }
}

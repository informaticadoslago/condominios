<?php

namespace App\Services\Recibos;

use App\Exceptions\RemesaNoGenerableException;
use App\Models\Comunidad;
use App\Models\FormaDePago;
use App\Models\Inmueble;
use App\Models\MandatoSepa;
use App\Models\Recibo;
use App\Models\Remesa;
use App\Models\TipoEstadoRecibo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agrupa en una remesa los recibos domiciliados de un vencimiento y los pasa a Enviado.
 *
 * Solo entran los que se pueden cobrar de verdad: domiciliados, con saldo pendiente, con
 * mandato firmado para su cuenta y que no estén ya en vuelo en otra remesa. Un recibo
 * devuelto sí vuelve a entrar — se presenta otra vez, con una línea nueva.
 *
 * Los de vencimientos anteriores que sigan pendientes solo entran si se eligen uno a uno.
 *
 * El importe de cada línea es el SALDO, no el importe del recibo: si ya se cobró algo a
 * cuenta por otra vía, al banco solo se le pide lo que falta.
 *
 * Se pueden juntar los recibos de cada propietario en un solo cargo: siguen teniendo una
 * línea cada uno, pero comparten número de cargo y van al banco como un único adeudo por
 * la suma (ver cargos()).
 */
final class GeneradorRemesa
{
    /**
     * @param  int[]|null  $reciboIds  si viene, solo entran estos (la pantalla deja quitar
     *                                 alguno antes de generar); si no, todos los del vencimiento
     * @param  bool  $juntar  un solo cargo por propietario y cuenta, en vez de uno por recibo
     * @param  string[]  $separados  claves (ver claveCargo) de los que, aun juntando, van
     *                               cada recibo en su cargo
     */
    public function generar(
        Comunidad $comunidad,
        string $fechaVencimiento,
        string $fechaCargo,
        ?array $reciboIds = null,
        bool $juntar = false,
        array $separados = [],
    ): Remesa {
        $cuentaAbono = $comunidad->cuentasBancarias()->first();

        if (! $comunidad->identificador_acreedor_sepa) {
            throw new RemesaNoGenerableException(
                'La comunidad no tiene identificador de acreedor SEPA, y va en cada adeudo del fichero.'
            );
        }

        if (! $cuentaAbono) {
            throw new RemesaNoGenerableException(
                'La comunidad no tiene cuenta bancaria: hace falta el IBAN donde el banco abona la remesa.'
            );
        }

        $recibos = $this->recibosRemesables($comunidad, $fechaVencimiento, $reciboIds);

        if ($recibos->isEmpty()) {
            throw new RemesaNoGenerableException(
                'No hay recibos domiciliados pendientes con ese vencimiento.'
            );
        }

        $mandatos = $this->mandatosPorCuenta($comunidad, $recibos);

        $this->comprobarMandatos($recibos, $mandatos);

        return DB::transaction(function () use ($comunidad, $cuentaAbono, $recibos, $mandatos, $fechaCargo, $juntar, $separados): Remesa {
            $remesa = Remesa::create([
                'comunidad_id'       => $comunidad->id,
                'cuenta_bancaria_id' => $cuentaAbono->id,
                'referencia'         => $this->referencia($comunidad, $fechaCargo),
                'fecha_cargo'        => $fechaCargo,
            ]);

            foreach ($this->cargos($recibos, $juntar, $separados) as $indice => $cargo) {
                foreach ($cargo as $recibo) {
                    $this->presentar($remesa, $recibo, $indice + 1, $mandatos);
                }
            }

            return $remesa;
        });
    }

    /**
     * Reparte los recibos en cargos, en el orden en que llegan. Sin juntar, cada recibo es
     * un cargo. Juntando, van en el mismo los de un propietario con la misma cuenta: un
     * adeudo lleva un solo IBAN y un solo mandato, así que si dos recibos suyos traen
     * cuentas distintas salen en dos cargos. La usa también la pantalla para enseñar cómo
     * quedaría antes de generar.
     *
     * Los de $separados no se juntan aunque se junte el resto: o van todos sus recibos en
     * un cargo, o cada uno en el suyo.
     *
     * @param  Collection<int, Recibo>  $recibos
     * @param  string[]  $separados  claves de claveCargo()
     * @return Collection<int, Collection<int, Recibo>>
     */
    public function cargos(Collection $recibos, bool $juntar, array $separados = []): Collection
    {
        $sueltos = fn (Collection $recibos) => $recibos->map(fn (Recibo $recibo) => collect([$recibo]));

        if (! $juntar) {
            return $sueltos($recibos)->values();
        }

        return $recibos
            ->groupBy(fn (Recibo $recibo) => self::claveCargo($recibo))
            ->flatMap(fn (Collection $cargo, string $clave) => in_array($clave, $separados, true)
                ? $sueltos($cargo)
                : [$cargo->values()])
            ->values();
    }

    /** Lo que tienen en común los recibos que van juntos: propietario y cuenta. */
    public static function claveCargo(Recibo $recibo): string
    {
        return $recibo->propietario_id.'-'.$recibo->cuenta_bancaria_id;
    }

    /**
     * Una línea por recibo, con el número de su cargo.
     *
     * @param  array<int, MandatoSepa>  $mandatos
     */
    private function presentar(Remesa $remesa, Recibo $recibo, int $cargo, array $mandatos): void
    {
        $remesa->lineas()->create([
            'recibo_id' => $recibo->id,
            'cargo'     => $cargo,
            'importe'   => $recibo->saldo,
            // Se copia el IBAN con el que se presenta: mañana el propietario puede
            // cambiar de cuenta, y esta línea tiene que seguir contando con cuál se
            // pidió el dinero.
            'iban'      => $mandatos[$recibo->cuenta_bancaria_id]->cuentaBancaria->iban,
        ]);

        // En el historial del recibo queda en qué remesa salió, que si no habría que ir
        // buscándolo por las líneas de todas las remesas.
        $recibo->motivoCambioEstado = __('Remesa :referencia', ['referencia' => $remesa->referencia]);
        $recibo->update(['estado_id' => TipoEstadoRecibo::ENVIADO]);
    }

    /**
     * Recibos que pueden ir en la remesa de ese vencimiento. La usa también la pantalla
     * para enseñar de antemano lo que va a entrar.
     *
     * @param  int[]|null  $reciboIds  para quedarse solo con los elegidos, que pueden ser
     *                                 también de vencimientos anteriores
     * @return Collection<int, Recibo>
     */
    public function recibosRemesables(Comunidad $comunidad, string $fechaVencimiento, ?array $reciboIds = null): Collection
    {
        return $this->remesables($comunidad)
            // Los atrasados no entran solos: hace falta haberlos elegido.
            ->whereDate('fecha_vencimiento', $reciboIds === null ? '=' : '<=', $fechaVencimiento)
            // Se filtra al final y sobre la misma consulta: así, aunque lleguen ids de una
            // pantalla abierta hace rato, nunca entra uno que ya no sea remesable.
            ->when($reciboIds !== null, fn ($q) => $q->whereIn('id', $reciboIds))
            ->orderBy('inmueble_id')
            ->get();
    }

    /**
     * Los de vencimientos anteriores que siguen sin cobrar y sin presentar: la pantalla
     * los enseña sin marcar, por si se quiere añadir alguno a la remesa.
     *
     * @return Collection<int, Recibo>
     */
    public function recibosAtrasados(Comunidad $comunidad, string $fechaVencimiento): Collection
    {
        return $this->remesables($comunidad)
            ->whereDate('fecha_vencimiento', '<', $fechaVencimiento)
            ->orderBy('fecha_vencimiento')
            ->orderBy('inmueble_id')
            ->get();
    }

    /** Lo que se puede presentar al banco, sea del vencimiento que sea. */
    private function remesables(Comunidad $comunidad): Builder
    {
        return Recibo::query()
            ->whereIn('inmueble_id', Inmueble::where('comunidad_id', $comunidad->id)->select('id'))
            ->where('forma_de_pago_id', FormaDePago::RECIBO_BANCARIO)
            ->whereNotNull('cuenta_bancaria_id')
            ->where('saldo', '>', 0)
            // Ya presentado y sin devolver: está en vuelo, no se presenta dos veces.
            ->whereDoesntHave('lineasRemesas', fn ($q) => $q->whereNull('fecha_devolucion'))
            ->with(['cuentaBancaria.entidadBancaria', 'inmueble.tipoInmueble', 'propietario.persona']);
    }

    /**
     * Mandatos de las cuentas implicadas, indexados por cuenta.
     *
     * @param  Collection<int, Recibo>  $recibos
     * @return array<int, MandatoSepa>
     */
    private function mandatosPorCuenta(Comunidad $comunidad, Collection $recibos): array
    {
        // Solo el mandato ACTIVO de cada cuenta: uno cancelado no vale para adeudar,
        // aunque quede en la tabla como historial (ver MandatoSepa::ESTADO_CANCELADO).
        return MandatoSepa::where('comunidad_id', $comunidad->id)
            ->where('estado_id', MandatoSepa::ESTADO_ACTIVO)
            ->whereIn('cuenta_bancaria_id', $recibos->pluck('cuenta_bancaria_id')->unique())
            ->with('cuentaBancaria.entidadBancaria')
            ->get()
            ->keyBy('cuenta_bancaria_id')
            ->all();
    }

    /**
     * Sin mandato firmado no se puede adeudar: se paran TODOS y se dice de quién falta,
     * en vez de mandar una remesa coja que el banco devolvería en parte.
     *
     * @param  Collection<int, Recibo>  $recibos
     * @param  array<int, MandatoSepa>  $mandatos
     */
    private function comprobarMandatos(Collection $recibos, array $mandatos): void
    {
        $sinMandato = $recibos
            ->filter(fn (Recibo $recibo) => ! isset($mandatos[$recibo->cuenta_bancaria_id]))
            ->map(fn (Recibo $recibo) => trim(($recibo->inmueble?->planta ?? '').' '.($recibo->inmueble?->puerta ?? '')) ?: "#{$recibo->inmueble_id}")
            ->unique()
            ->values();

        if ($sinMandato->isNotEmpty()) {
            throw new RemesaNoGenerableException(
                'Faltan mandatos SEPA firmados: '.$sinMandato->implode(', ').'.'
            );
        }
    }

    /** Identificador de la remesa, único: el banco lo usa para no procesar dos veces el mismo envío. */
    private function referencia(Comunidad $comunidad, string $fechaCargo): string
    {
        $base = 'REM'.$comunidad->id.'-'.str_replace('-', '', $fechaCargo);

        $enviadas = Remesa::where('comunidad_id', $comunidad->id)
            ->where('referencia', 'like', $base.'%')
            ->count();

        return $base.'-'.($enviadas + 1);
    }
}

<?php

namespace Tests\Feature\Remesas;

use App\Livewire\Remesas\Lista;
use App\Mail\AvisoRemesa;
use App\Models\Comunidad;
use App\Models\Contacto;
use App\Models\CorreoEnviado;
use App\Models\CuentaBancaria;
use App\Models\Estado;
use App\Models\FormaDePago;
use App\Models\Inmueble;
use App\Models\LineaRemesa;
use App\Models\MandatoSepa;
use App\Models\PersonaComunidad;
use App\Models\Presupuesto;
use App\Models\Propietario;
use App\Models\Recibo;
use App\Models\Remesa;
use App\Models\TipoContacto;
use App\Models\TipoEstadoPresupuesto;
use App\Models\TipoEstadoRecibo;
use App\Models\TipoPresupuesto;
use App\Models\User;
use App\Services\Recibos\EnviarAvisosRecibos;
use App\Services\Recibos\FicheroRemesaSepa;
use App\Services\Recibos\GeneradorRemesa;
use App\Services\Recibos\RegistrarCobro;
use App\Services\Recibos\RegistrarDevolucion;
use Database\Seeders\DemoComunidadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Remesa con los recibos de cada propietario juntados en un solo cargo: siguen teniendo
 * una línea cada uno, pero van al banco en un único adeudo por la suma, el banco los
 * devuelve juntos y se avisa con un solo correo.
 *
 * El escenario: Ana tiene el 1 A (60,00) y la plaza -1 G5 (15,50) con la misma cuenta, y
 * Bea el 2 B (70,00).
 */
class JuntarRecibosRemesaTest extends TestCase
{
    use RefreshDatabase;

    private const VENCIMIENTO = '2026-01-31';

    private const CARGO = '2026-02-05';

    private Comunidad $comunidad;

    private Presupuesto $presupuesto;

    private Propietario $ana;

    private Propietario $bea;

    private CuentaBancaria $cuentaAna;

    /** Lo que recibe la vista del PDF de la remesa. */
    private array $datosPdf = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Las formas de pago son catálogo de seeder y recibos/cobros tienen FK contra ellas.
        DB::table('formas_de_pago')->insert([
            ['id' => FormaDePago::RECIBO_BANCARIO, 'descripcion' => 'Recibo bancario', 'estado_id' => 1],
            ['id' => FormaDePago::EFECTIVO, 'descripcion' => 'Efectivo', 'estado_id' => 1],
            ['id' => FormaDePago::TRANSFERENCIA, 'descripcion' => 'Transferencia', 'estado_id' => 1],
        ]);

        $this->comunidad = (new DemoComunidadSeeder())->generar()['edificio1'];
        session(['comunidad_actual_id' => $this->comunidad->id]);

        $this->presupuesto = Presupuesto::create([
            'comunidad_id'        => $this->comunidad->id,
            'nombre'              => 'Presupuesto 2026',
            'anho'                => 2026,
            'tipo_presupuesto_id' => TipoPresupuesto::CUOTAS,
            'estado_id'           => TipoEstadoPresupuesto::PROVISIONAL,
        ]);

        $this->ana       = $this->propietario('Ana');
        $this->bea       = $this->propietario('Bea');
        $this->cuentaAna = $this->cuenta($this->ana, 'ES9121000418450200051332', 'MANDATO-ANA');
        $cuentaBea       = $this->cuenta($this->bea, 'ES7921000813610123456789', 'MANDATO-BEA');

        $this->recibo($this->inmueble('1', 'A'), $this->ana, $this->cuentaAna, '60.00');
        $this->recibo($this->inmueble('-1', 'G5'), $this->ana, $this->cuentaAna, '15.50');
        $this->recibo($this->inmueble('2', 'B'), $this->bea, $cuentaBea, '70.00');

        View::composer('pdf.remesa-informe', fn ($view) => $this->datosPdf = $view->getData());
    }

    private function propietario(string $nombre): Propietario
    {
        $persona = PersonaComunidad::create([
            'comunidad_id'             => $this->comunidad->id,
            'nombre'                   => $nombre,
            'documento_identificativo' => '1234567'.ord($nombre[0]).'Z',
        ]);

        return Propietario::create(['persona_comunidad_id' => $persona->id]);
    }

    private function cuenta(Propietario $propietario, string $iban, string $mandato): CuentaBancaria
    {
        $cuenta = CuentaBancaria::create([
            'titular_type' => Propietario::class,
            'titular_id'   => $propietario->id,
            'iban'         => $iban,
        ]);

        MandatoSepa::create([
            'comunidad_id'       => $this->comunidad->id,
            'cuenta_bancaria_id' => $cuenta->id,
            'referencia'         => $mandato,
            'fecha_firma'        => '2026-01-15',
        ]);

        return $cuenta;
    }

    private function inmueble(string $planta, string $puerta): Inmueble
    {
        return Inmueble::create([
            'comunidad_id'     => $this->comunidad->id,
            'ocupacion_id'     => 1,
            'tipo_inmueble_id' => 1,
            'planta'           => $planta,
            'puerta'           => $puerta,
            'coeficiente'      => 10,
        ]);
    }

    private function recibo(Inmueble $inmueble, Propietario $propietario, CuentaBancaria $cuenta, string $importe): Recibo
    {
        return Recibo::create([
            'presupuesto_id'     => $this->presupuesto->id,
            'inmueble_id'        => $inmueble->id,
            'propietario_id'     => $propietario->id,
            'numero_pago'        => 1,
            'fecha_vencimiento'  => self::VENCIMIENTO,
            'importe'            => $importe,
            'forma_de_pago_id'   => FormaDePago::RECIBO_BANCARIO,
            'cuenta_bancaria_id' => $cuenta->id,
        ]);
    }

    private function generar(bool $juntar): Remesa
    {
        return app(GeneradorRemesa::class)->generar($this->comunidad, self::VENCIMIENTO, self::CARGO, null, $juntar);
    }

    /** Los adeudos del pain.008, sin espacio de nombres para recorrerlos por nombre. */
    private function adeudos(Remesa $remesa): array
    {
        $xml = app(FicheroRemesaSepa::class)->generar($remesa->fresh());
        $xml = simplexml_load_string(preg_replace('/\s(xmlns(:\w+)?|xsi:\w+)="[^"]*"/', '', $xml));

        return $xml->xpath('//DrctDbtTxInf');
    }

    /** El adeudo de un IBAN: importe, concepto e identificador. */
    private function adeudoDe(array $adeudos, string $iban): array
    {
        foreach ($adeudos as $adeudo) {
            if ((string) $adeudo->DbtrAcct->Id->IBAN === $iban) {
                return [
                    'importe'    => (string) $adeudo->InstdAmt,
                    'concepto'   => (string) $adeudo->RmtInf->Ustrd,
                    'endToEndId' => (string) $adeudo->PmtId->EndToEndId,
                ];
            }
        }

        $this->fail("No hay adeudo para {$iban}");
    }

    private function lineaDe(Remesa $remesa, string $planta): LineaRemesa
    {
        return $remesa->lineas()->whereHas('recibo.inmueble', fn ($q) => $q->where('planta', $planta))->sole();
    }

    private function usuario(): User
    {
        $usuario = User::forceCreate([
            'login'             => 'tester',
            'email'             => 'tester@example.test',
            'password'          => bcrypt('secreto'),
            'email_verified_at' => now(),
        ]);
        $usuario->assignRole($this->comunidad->nombreRol());

        return $usuario;
    }

    public function test_sin_juntar_cada_recibo_va_en_su_adeudo(): void
    {
        $remesa = $this->generar(false);

        $this->assertSame([1, 2, 3], $remesa->lineas()->orderBy('cargo')->pluck('cargo')->all());

        $adeudos = $this->adeudos($remesa);
        $this->assertCount(3, $adeudos);
        $this->assertSame('Recibo 1 1 A', $this->adeudoDe([$adeudos[0]], 'ES9121000418450200051332')['concepto']);
    }

    public function test_juntando_los_de_un_propietario_van_en_un_adeudo_por_la_suma(): void
    {
        $remesa = $this->generar(true);

        $this->assertSame(3, $remesa->lineas()->count(), 'Cada recibo sigue teniendo su línea.');
        $this->assertSame($this->lineaDe($remesa, '1')->cargo, $this->lineaDe($remesa, '-1')->cargo);
        $this->assertNotSame($this->lineaDe($remesa, '1')->cargo, $this->lineaDe($remesa, '2')->cargo);

        $adeudos = $this->adeudos($remesa);
        $this->assertCount(2, $adeudos);

        $deAna = $this->adeudoDe($adeudos, 'ES9121000418450200051332');
        $this->assertSame('75.50', $deAna['importe']);
        $this->assertSame('Recibos 1 1 A, 1 -1 G5', $deAna['concepto']);
        // El identificador es el de la primera línea del cargo: con él se casa la devolución.
        $this->assertSame($remesa->referencia.'-'.$this->lineaDe($remesa, '1')->id, $deAna['endToEndId']);

        $deBea = $this->adeudoDe($adeudos, 'ES7921000813610123456789');
        $this->assertSame('70.00', $deBea['importe']);
        $this->assertSame('Recibo 1 2 B', $deBea['concepto']);
    }

    public function test_con_otra_cuenta_va_en_otro_cargo(): void
    {
        $otra = $this->cuenta($this->ana, 'ES1000492352082414205416', 'MANDATO-ANA-2');
        Recibo::whereHas('inmueble', fn ($q) => $q->where('planta', '-1'))->update(['cuenta_bancaria_id' => $otra->id]);

        $remesa = $this->generar(true);

        $this->assertNotSame($this->lineaDe($remesa, '1')->cargo, $this->lineaDe($remesa, '-1')->cargo);
        $this->assertCount(3, $this->adeudos($remesa));
    }

    public function test_la_devolucion_de_un_cargo_devuelve_todos_sus_recibos_y_la_comision_va_al_primero(): void
    {
        $remesa = $this->generar(true);
        app(RegistrarCobro::class)->registrarRemesa($remesa, self::CARGO);

        // Basta con una línea cualquiera del cargo, aunque no sea la primera.
        $marcados = app(RegistrarDevolucion::class)->registrarVarias(
            [$this->lineaDe($remesa, '-1')->id],
            '2026-02-10',
            'AM04 Sin fondos',
            3.00,
        );

        $this->assertSame(2, $marcados);

        $piso  = $this->lineaDe($remesa, '1');
        $plaza = $this->lineaDe($remesa, '-1');
        $deBea = $this->lineaDe($remesa, '2');

        $this->assertTrue($piso->estaDevuelta());
        $this->assertTrue($plaza->estaDevuelta());
        $this->assertFalse($deBea->estaDevuelta());

        $this->assertSame('3.00', $piso->gastos_devolucion);
        $this->assertSame('0.00', $plaza->gastos_devolucion);

        $this->assertSame(TipoEstadoRecibo::DEVUELTO, $piso->recibo->estado_id);
        $this->assertSame(TipoEstadoRecibo::DEVUELTO, $plaza->recibo->estado_id);
        $this->assertSame('63.00', $piso->recibo->fresh()->saldo);
        $this->assertSame('15.50', $plaza->recibo->fresh()->saldo);
    }

    public function test_el_fichero_del_banco_marca_el_cargo_entero_desde_la_pantalla(): void
    {
        $remesa = $this->generar(true);
        app(RegistrarCobro::class)->registrarRemesa($remesa, self::CARGO);

        $piso = $this->lineaDe($remesa, '1');

        $this->actingAs($this->usuario());

        $pantalla = Livewire::test(Lista::class)
            ->call('abrirDevolucion', $remesa->id)
            ->set('devolucionFichero', $this->ficheroDevoluciones($remesa, $piso))
            ->call('cargarFicheroDevoluciones')
            ->assertSet('devolucionSeleccion', [(string) $piso->id])
            ->assertSet('devolucionSinCasar', []);

        // En el modal, el cargo es una fila con su casilla y sus recibos debajo, sin ella.
        $html = $pantalla->html();
        $this->assertSame(1, substr_count($html, 'wire:model.live="devolucionSeleccion" value="'.$piso->id.'"'));
        $this->assertStringNotContainsString('wire:model.live="devolucionSeleccion" value="'.$this->lineaDe($remesa, '-1')->id.'"', $html);
        $this->assertStringContainsString('Un cargo de 2 recibos', $html);

        $pantalla->call('marcarDevueltos');

        $this->assertTrue($this->lineaDe($remesa, '1')->estaDevuelta());
        $this->assertTrue($this->lineaDe($remesa, '-1')->estaDevuelta());
        $this->assertFalse($this->lineaDe($remesa, '2')->estaDevuelta());
    }

    /**
     * Venga la línea del cargo que venga en el fichero, se marca la casilla del cargo, que
     * es la de su primera línea: si no, la casilla saldría sin marcar en pantalla.
     */
    public function test_si_el_fichero_nombra_otra_linea_del_cargo_se_marca_la_casilla_del_cargo(): void
    {
        $remesa = $this->generar(true);
        app(RegistrarCobro::class)->registrarRemesa($remesa, self::CARGO);

        $this->actingAs($this->usuario());

        Livewire::test(Lista::class)
            ->call('abrirDevolucion', $remesa->id)
            ->set('devolucionFichero', $this->ficheroDevoluciones($remesa, $this->lineaDe($remesa, '-1')))
            ->call('cargarFicheroDevoluciones')
            ->assertSet('devolucionSeleccion', [(string) $this->lineaDe($remesa, '1')->id]);
    }

    /** Un pain.002 con el adeudo de esa línea rechazado por falta de fondos. */
    private function ficheroDevoluciones(Remesa $remesa, LineaRemesa $linea): UploadedFile
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Document xmlns="urn:iso:std:iso:20022:tech:xsd:pain.002.001.03"><CstmrPmtStsRpt>'
            .'<OrgnlPmtInfAndSts><TxInfAndSts>'
            .'<OrgnlEndToEndId>'.$remesa->referencia.'-'.$linea->id.'</OrgnlEndToEndId>'
            .'<TxSts>RJCT</TxSts><StsRsnInf><Rsn><Cd>AM04</Cd></Rsn></StsRsnInf>'
            .'<OrgnlTxRef><Amt><InstdAmt Ccy="EUR">75.50</InstdAmt></Amt><Dbtr><Nm>ANA</Nm></Dbtr></OrgnlTxRef>'
            .'</TxInfAndSts></OrgnlPmtInfAndSts></CstmrPmtStsRpt></Document>';

        return UploadedFile::fake()->createWithContent('devoluciones.xml', $xml);
    }

    public function test_la_pantalla_se_repinta_agrupada_al_marcar_juntar_y_genera_asi(): void
    {
        $this->actingAs($this->usuario());

        $pantalla = Livewire::test(Lista::class)
            ->call('abrirNueva')
            ->set('nuevaVencimiento', self::VENCIMIENTO)
            ->set('nuevaFechaCargo', self::CARGO)
            ->call('repasarRemesa')
            ->assertSet('nuevaPaso', 2)
            ->assertSet('nuevaJuntar', false);

        $this->assertSame([], $this->filasDeCargo($pantalla->html()));

        $pantalla->set('nuevaJuntar', true);

        $filas = $this->filasDeCargo($pantalla->html());
        $this->assertCount(1, $filas, 'Solo Ana tiene más de un recibo.');
        $this->assertStringContainsString('Un cargo de 2 recibos', $filas[0]);
        $this->assertStringContainsString('Ana', $filas[0]);
        $this->assertStringContainsString('75,50', $filas[0]);
        $this->assertMatchesRegularExpression('/Marcados: 3 de 3\s+en 2 cargos/', strip_tags($pantalla->html()));

        // Lo desmarcado no suma en su cargo.
        $plaza = Recibo::whereHas('inmueble', fn ($q) => $q->where('planta', '-1'))->value('id');
        $pantalla->set('nuevaSeleccion', array_values(array_diff($pantalla->get('nuevaSeleccion'), [(string) $plaza])));
        $this->assertStringContainsString('60,00', $this->filasDeCargo($pantalla->html())[0]);

        $pantalla->set('nuevaSeleccion', array_merge($pantalla->get('nuevaSeleccion'), [(string) $plaza]))
            ->call('generar')
            ->assertSet('nuevaAbierta', false)
            ->assertDispatched('toast-success');

        $remesa = Remesa::where('comunidad_id', $this->comunidad->id)->sole();
        $this->assertSame(2, $remesa->lineas()->distinct()->count('cargo'));
        $this->assertSame($this->lineaDe($remesa, '1')->cargo, $this->lineaDe($remesa, '-1')->cargo);
    }

    public function test_un_cargo_separado_a_mano_va_recibo_a_recibo_y_el_resto_junto(): void
    {
        $this->recibo($this->inmueble('3', 'C'), $this->bea, Recibo::where('propietario_id', $this->bea->id)->first()->cuentaBancaria, '30.00');

        $remesa = app(GeneradorRemesa::class)->generar(
            $this->comunidad,
            self::VENCIMIENTO,
            self::CARGO,
            null,
            true,
            [GeneradorRemesa::claveCargo(Recibo::where('propietario_id', $this->ana->id)->first())],
        );

        $this->assertNotSame($this->lineaDe($remesa, '1')->cargo, $this->lineaDe($remesa, '-1')->cargo);
        $this->assertSame($this->lineaDe($remesa, '2')->cargo, $this->lineaDe($remesa, '3')->cargo);
        $this->assertCount(3, $this->adeudos($remesa));
    }

    public function test_la_casilla_del_cargo_lo_separa_y_lo_vuelve_a_juntar(): void
    {
        $this->actingAs($this->usuario());

        $clave = GeneradorRemesa::claveCargo(Recibo::where('propietario_id', $this->ana->id)->first());

        $pantalla = Livewire::test(Lista::class)
            ->call('abrirNueva')
            ->set('nuevaVencimiento', self::VENCIMIENTO)
            ->set('nuevaFechaCargo', self::CARGO)
            ->call('repasarRemesa')
            ->set('nuevaJuntar', true);

        $casilla = 'wire:click="alternarSeparado(\''.$clave.'\')"';
        $this->assertStringContainsString($casilla.' checked', $pantalla->html());

        $pantalla->call('alternarSeparado', $clave)->assertSet('nuevaSeparados', [$clave]);

        // La fila sigue, con la casilla desmarcada y sin total, para poder volver a juntar.
        $html  = $pantalla->html();
        $filas = $this->filasDeCargo($html);
        $this->assertCount(1, $filas);
        $this->assertStringNotContainsString('75,50', $filas[0]);
        $this->assertStringContainsString($casilla, $html);
        $this->assertStringNotContainsString($casilla.' checked', $html);
        $this->assertMatchesRegularExpression('/Marcados: 3 de 3\s+en 3 cargos/', strip_tags($html));

        $pantalla->call('alternarSeparado', $clave)->assertSet('nuevaSeparados', []);
        $this->assertMatchesRegularExpression('/Marcados: 3 de 3\s+en 2 cargos/', strip_tags($pantalla->html()));

        $pantalla->call('alternarSeparado', $clave)->call('generar')->assertSet('nuevaAbierta', false);

        $remesa = Remesa::where('comunidad_id', $this->comunidad->id)->sole();
        $this->assertSame(3, $remesa->lineas()->distinct()->count('cargo'));
    }

    /** Texto de las filas de cargo (las que agrupan recibos) de la tabla del paso 2. */
    private function filasDeCargo(string $html): array
    {
        $dom = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);

        return array_map(
            fn ($fila) => preg_replace('/\s+/', ' ', $fila->textContent),
            iterator_to_array($dom->querySelectorAll('tr[wire\\:key^="remesar-cargo-"]')),
        );
    }

    public function test_el_aviso_del_cargo_es_un_correo_con_sus_recibos(): void
    {
        Mail::fake();

        $persona = $this->ana->persona;
        $persona->contactos()->create([
            'tipo_contacto_id' => TipoContacto::EMAIL,
            'descripcion'      => 'Correo',
            'valor'            => 'ana@example.test',
            'estado_id'        => Estado::ESTADO_ACTIVO,
        ]);

        $remesa   = $this->generar(true);
        $servicio = app(EnviarAvisosRecibos::class);

        $lineas = $servicio->lineasRemesa($remesa)['lineas'];
        $this->assertCount(1, $lineas, 'Bea no tiene correo; Ana, un solo aviso.');
        $this->assertSame(75.5, $lineas[0]['importe']);
        $this->assertSame(2, $lineas[0]['recibos']);
        $this->assertSame($this->lineaDe($remesa, '1')->id, $lineas[0]['linea_id']);

        $this->assertTrue($servicio->enviarLineaRemesa(LineaRemesa::find($lineas[0]['linea_id'])));

        Mail::assertQueued(AvisoRemesa::class, 1);
        $this->assertSame(2, CorreoEnviado::count(), 'Constancia en cada recibo del cargo.');

        $html = (new AvisoRemesa($this->lineaDe($remesa, '1')))->render();
        $this->assertStringContainsString('75,50 €', $html);
        $this->assertStringContainsString('60,00 €', $html);
        $this->assertStringContainsString('15,50 €', $html);
        $this->assertStringContainsString('PL. -1 PTA. G5', $html);
        $this->assertStringContainsString('Recibos 1 1 A, 1 -1 G5', $html);
    }

    public function test_el_pdf_lleva_los_recibos_bajo_su_cargo(): void
    {
        $remesa = $this->generar(true);

        $this->actingAs($this->usuario())
            ->withSession(['comunidad_actual_id' => $this->comunidad->id])
            ->get(route('remesas.informe', $remesa))
            ->assertOk();

        $cargos = $this->datosPdf['cargos'];
        $this->assertCount(2, $cargos);
        $this->assertSame([-1, 1], $cargos[0]->map(fn ($linea) => $linea->recibo->inmueble->planta)->all());
        $this->assertSame([2], $cargos[1]->map(fn ($linea) => $linea->recibo->inmueble->planta)->all());
        $this->assertSame(145.5, (float) $this->datosPdf['total']);
    }
}

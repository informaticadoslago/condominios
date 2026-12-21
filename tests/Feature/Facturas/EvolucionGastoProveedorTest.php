<?php

namespace Tests\Feature\Facturas;

use App\Livewire\Proveedores\EvolucionGasto;
use App\Livewire\Proveedores\Lista;
use App\Livewire\Proveedores\Ver;
use App\Models\Comunidad;
use App\Models\PersonaComunidad;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\Facturas\AltaProveedorDesdeFactura;
use Database\Seeders\DemoComunidadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Evolución del gasto con un proveedor de la comunidad: el importe de sus facturas por
 * tramo, sin las de otros proveedores, y nunca de un proveedor de otra comunidad.
 */
class EvolucionGastoProveedorTest extends TestCase
{
    use RefreshDatabase;

    private Comunidad $comunidad;

    private Comunidad $otraComunidad;

    protected function setUp(): void
    {
        parent::setUp();

        $comunidades = (new DemoComunidadSeeder())->generar();
        $this->comunidad     = $comunidades['edificio1'];
        $this->otraComunidad = $comunidades['edificio2'];

        $this->actingAs(User::forceCreate([
            'login' => 'tester', 'email' => 'tester@example.test', 'password' => bcrypt('secreto'),
        ]));
        session(['comunidad_actual_id' => $this->comunidad->id]);
    }

    private function factura(Comunidad $comunidad, string $cif, string $nombre, string $fecha, string $importe): Proveedor
    {
        static $numero = 0;

        (new AltaProveedorDesdeFactura())->ejecutar(
            comunidadId: $comunidad->id,
            documento: $cif,
            razonSocial: $nombre,
            metadatosFichero: [],
            numeroFactura: 'F' . ++$numero,
            fecha: $fecha,
            importe: $importe,
        );

        return Proveedor::whereHas('persona', fn ($p) => $p
            ->where('comunidad_id', $comunidad->id)
            ->where('documento_identificativo', $cif))->firstOrFail();
    }

    private function proveedorSinFacturas(string $nombre): Proveedor
    {
        return Proveedor::create([
            'persona_comunidad_id' => PersonaComunidad::create(['comunidad_id' => $this->comunidad->id, 'nombre' => $nombre])->id,
        ]);
    }

    public function test_suma_el_importe_de_las_facturas_del_proveedor_por_tramo(): void
    {
        Carbon::setTestNow('2026-11-14 10:00:00');

        $luz = $this->factura($this->comunidad, 'A28017895', 'LUZ SA', '02/11/2026', '80,00');
        $this->factura($this->comunidad, 'A28017895', 'LUZ SA', '20/11/2026', '20,00');
        $this->factura($this->comunidad, 'A28017895', 'LUZ SA', '03/09/2026', '75,50');
        $this->factura($this->comunidad, 'A28017895', 'LUZ SA', '05/03/2024', '60,00');
        $this->factura($this->comunidad, 'B65410011', 'AGUA SL', '02/11/2026', '40,00'); // de otro proveedor

        // Se abre en el último año, por mes; hasta el mes de la última factura.
        $componente = Livewire::test(EvolucionGasto::class)->call('mostrar', $luz->id)
            ->assertSet('abrir', true)->assertSet('periodo', '1a')->assertSet('agrupacion', 'mes')
            ->assertSee('LUZ SA');
        $serie = $componente->get('serie');
        $this->assertSame('11/2025', $serie['etiquetas'][0]);
        $this->assertSame(['09/2026' => 75.5, '11/2026' => 100.0], array_filter(array_combine($serie['etiquetas'], $serie['importes'])));

        // Todo, por año.
        $serie = $componente->set('periodo', 'todo')->assertSet('agrupacion', 'anio')->get('serie');
        $this->assertSame(['2024', '2025', '2026'], $serie['etiquetas']);
        $this->assertSame([60.0, 0.0, 175.5], $serie['importes']);

        // Un proveedor sin facturas: la gráfica sale vacía, con el aviso.
        Livewire::test(EvolucionGasto::class)->call('mostrar', $this->proveedorSinFacturas('GAS SL')->id)
            ->assertSet('abrir', true)
            ->assertSet('serie', ['etiquetas' => [], 'importes' => []])
            ->assertSee('No hay facturas en este periodo.');

        Carbon::setTestNow();
    }

    public function test_no_se_ve_el_gasto_de_un_proveedor_de_otra_comunidad(): void
    {
        $ajeno = $this->factura($this->otraComunidad, 'A28017895', 'AJENO SA', '02/11/2026', '80,00');

        Livewire::test(EvolucionGasto::class)->call('mostrar', $ajeno->id)
            ->assertSet('abrir', false)
            ->assertSet('serie', ['etiquetas' => [], 'importes' => []]);

        // Abierta la de un proveedor propio, si la comunidad activa cambia, al cambiar de
        // periodo no sale nada: cada cálculo mira la comunidad activa.
        $propio = $this->factura($this->comunidad, 'B65410011', 'PROPIO SL', '02/11/2026', '30,00');
        $componente = Livewire::test(EvolucionGasto::class)->call('mostrar', $propio->id)->set('periodo', 'todo');
        $this->assertSame([30.0], $componente->get('serie')['importes']);

        session(['comunidad_actual_id' => $this->otraComunidad->id]);
        $componente->set('periodo', '1a')->assertSet('serie', ['etiquetas' => [], 'importes' => []]);
    }

    public function test_se_abre_desde_la_lista_y_desde_la_ficha(): void
    {
        $proveedor = $this->factura($this->comunidad, 'A28017895', 'LUZ SA', '02/11/2026', '80,00');

        Livewire::test(Lista::class)
            ->assertSeeHtml('id="btn-evolucion-proveedor-' . $proveedor->id . '"');

        Livewire::test(Ver::class)->call('mostrar', $proveedor->id)->assertSee('Evolución')
            ->call('evolucion')
            ->assertSet('abrir', false)
            ->assertDispatched('abrir-evolucion-proveedor', id: $proveedor->id);
    }
}

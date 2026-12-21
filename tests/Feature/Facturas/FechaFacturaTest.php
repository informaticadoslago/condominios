<?php

namespace Tests\Feature\Facturas;

use App\Exceptions\FechaFacturaInvalidaException;
use App\Livewire\Facturas\Crear;
use App\Livewire\Facturas\ImportarFacturas;
use App\Livewire\Facturas\Lista;
use App\Livewire\Proveedores\ResultadoFactura;
use App\Models\Comunidad;
use App\Models\Documento;
use App\Models\FacturaProveedor;
use App\Models\PersonaComunidad;
use App\Models\TipoDocumentoIdentificativo;
use App\Models\User;
use App\Services\Facturas\AltaProveedorDesdeFactura;
use Database\Seeders\DemoComunidadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La fecha de una factura de proveedor es de tipo fecha y una factura siempre tiene una
 * válida: ni el alta (desde PDF, desde «Analizar factura» o tecleada) ni la corrección
 * de una ya guardada dejan una factura sin ella.
 */
class FechaFacturaTest extends TestCase
{
    use RefreshDatabase;

    private const CIF = 'B12345674';

    private Comunidad $comunidad;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('documentos.disco'));

        $this->comunidad = (new DemoComunidadSeeder())->generar()['edificio1'];

        $user = User::forceCreate([
            'login' => 'tester', 'email' => 'tester@example.test', 'password' => bcrypt('secreto'),
        ]);
        $this->actingAs($user);
        session(['comunidad_actual_id' => $this->comunidad->id]);
    }

    private function factura(string $numero, string $fecha): FacturaProveedor
    {
        (new AltaProveedorDesdeFactura())->ejecutar(
            comunidadId: $this->comunidad->id,
            documento: self::CIF,
            razonSocial: 'FONTANERÍA DEL SUR SL',
            metadatosFichero: [],
            numeroFactura: $numero,
            fecha: $fecha,
            importe: '100,00',
        );

        return FacturaProveedor::where('numero_factura', $numero)->firstOrFail();
    }

    /** Lo que deja la lectura de un PDF: su fichero, ya subido a borradores, y lo leído. */
    private function resultadoLeido(string $numero, string $fecha): array
    {
        $plantilla = [
            'razon_social' => 'FONTANERÍA DEL SUR SL', 'cif' => self::CIF,
            'numero_factura' => $numero, 'fecha' => $fecha, 'importe' => '50,00',
        ];

        return Documento::subirFichero(UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf'), enBorrador: true) + [
            'es_factura' => true, 'con_plantilla' => true, 'duplicada' => false, 'verifactu' => null,
            'datos' => $plantilla, 'plantilla' => $plantilla,
        ];
    }

    public function test_la_fecha_se_normaliza_a_fecha_o_a_nada_si_no_existe(): void
    {
        $alta = new AltaProveedorDesdeFactura();

        $this->assertSame('2026-03-15', $alta->normalizarFecha('15/03/2026'));
        $this->assertSame('2026-03-05', $alta->normalizarFecha('5-3-26'));
        $this->assertSame('2026-03-15', $alta->normalizarFecha('2026-03-15'));
        $this->assertSame('2025-10-31', $alta->normalizarFecha('31 de octubre de 2025'));

        $this->assertNull($alta->normalizarFecha('31/02/2026'));
        $this->assertNull($alta->normalizarFecha('15/03/0026'));
        $this->assertNull($alta->normalizarFecha('FACTURA'));
        $this->assertNull($alta->normalizarFecha(''));
    }

    public function test_la_fecha_se_guarda_como_fecha(): void
    {
        $factura = $this->factura('F-1', '15/03/2026');

        $this->assertDatabaseHas('facturas_proveedores', ['id' => $factura->id, 'fecha_factura' => '2026-03-15']);
        $this->assertSame('15/03/2026', $factura->fecha_factura->format('d/m/Y'));
    }

    public function test_sin_fecha_valida_no_se_crea_ni_la_factura_ni_el_proveedor(): void
    {
        try {
            $this->factura('F-1', '31/02/2026');
            $this->fail('Se ha dado de alta una factura con una fecha que no existe.');
        } catch (FechaFacturaInvalidaException) {
        }

        $this->assertSame(0, FacturaProveedor::count());
        $this->assertFalse(PersonaComunidad::where('documento_identificativo', self::CIF)->exists());
    }

    public function test_importar_facturas_no_importa_una_fecha_mala_y_la_manda_a_incompletas(): void
    {
        $this->factura('F-0', '01/01/2026'); // el proveedor ya existe: no pide su tipo

        $componente = Livewire::test(ImportarFacturas::class)
            ->set('resultados', [
                0 => $this->resultadoLeido('F-MALA', '31/02/2026'),
                1 => $this->resultadoLeido('F-BUENA', '28/02/2026'),
            ]);

        $this->assertSame([0], array_keys($componente->viewData('incompletos')));
        $this->assertSame([1], array_keys($componente->viewData('completos')));

        $componente->call('darDeAlta', 0)->call('darDeAlta', 1);

        $this->assertDatabaseMissing('facturas_proveedores', ['numero_factura' => 'F-MALA']);
        $this->assertDatabaseHas('facturas_proveedores', ['numero_factura' => 'F-BUENA', 'fecha_factura' => '2026-02-28']);
    }

    public function test_analizar_factura_no_importa_una_fecha_mala(): void
    {
        $this->factura('F-0', '01/01/2026');

        Livewire::test(ResultadoFactura::class)
            ->set('resultados', [0 => $this->resultadoLeido('F-MALA', 'FACTURA')])
            ->call('darDeAlta', 0)
            ->assertDispatched('toast-error');

        $this->assertDatabaseMissing('facturas_proveedores', ['numero_factura' => 'F-MALA']);
    }

    public function test_el_alta_sin_papel_no_guarda_una_fecha_que_una_factura_no_puede_tener(): void
    {
        $this->factura('F-0', '01/01/2026');

        Livewire::test(Crear::class)
            ->set('tipo_documento_id', TipoDocumentoIdentificativo::DOCUMENTO_CIF)
            ->set('documento', self::CIF)
            ->call('comprobarDocumento')
            ->assertSet('documentoValido', true)
            ->set('numero_factura', 'F-1800')
            ->set('fecha', '1800-01-01')
            ->set('importe', '10')
            ->call('anadir')
            ->assertHasErrors('fecha');

        $this->assertDatabaseMissing('facturas_proveedores', ['numero_factura' => 'F-1800']);
    }

    public function test_corregir_con_una_fecha_mala_deja_la_que_tenia(): void
    {
        $factura = $this->factura('F-1', '15/03/2026');

        Livewire::test(Lista::class)
            ->set('facturaEnCorreccion', $factura->id)
            ->dispatch('plantilla-factura-completada', indice: $factura->id, valores: ['fecha' => '31/02/2026'])
            ->assertDispatched('toast-error');

        $this->assertSame('2026-03-15', $factura->fresh()->fecha_factura->toDateString());

        Livewire::test(Lista::class)
            ->set('facturaEnCorreccion', $factura->id)
            ->dispatch('plantilla-factura-completada', indice: $factura->id, valores: ['fecha' => '16/03/2026']);

        $this->assertSame('2026-03-16', $factura->fresh()->fecha_factura->toDateString());
    }

    public function test_la_lista_ordena_y_filtra_por_fecha(): void
    {
        $this->factura('F-DIC', '20/12/2025');
        $this->factura('F-ENE', '05/01/2026');
        $this->factura('F-FEB', '10/02/2026');

        $numeros = fn ($componente) => collect($componente->viewData('items')->items())->pluck('numero_factura')->all();

        $componente = Livewire::test(Lista::class)
            ->set('sort', 'fecha_factura')
            ->set('direction', 'asc');
        $this->assertSame(['F-DIC', 'F-ENE', 'F-FEB'], $numeros($componente));

        $componente->set('filtros.fecha_factura_desde', '2026-01-01');
        $this->assertSame(['F-ENE', 'F-FEB'], $numeros($componente));

        $componente->set('filtros.fecha_factura_hasta', '2026-01-31');
        $this->assertSame(['F-ENE'], $numeros($componente));
    }
}

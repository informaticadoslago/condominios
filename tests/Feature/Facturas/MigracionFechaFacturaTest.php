<?php

namespace Tests\Feature\Facturas;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * La migración que pasa la fecha de las facturas de proveedores de texto dd/mm/aaaa a
 * tipo fecha. Cambia la columna (en MySQL eso confirma la transacción), así que no va con
 * RefreshDatabase: cada test parte de una base recién migrada, deja la columna como texto
 * con la vuelta atrás de la migración, y al terminar pide que la siguiente clase de tests
 * vuelva a migrar desde cero.
 */
class MigracionFechaFacturaTest extends TestCase
{
    private Migration $migracion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate:fresh');
        $this->migracion = require database_path('migrations/2026_12_21_100000_cambia_fecha_factura_a_tipo_fecha_en_facturas_proveedores.php');
        $this->migracion->down();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    private function factura(string $numero, ?string $fecha): int
    {
        // Sin proveedor ni documento de verdad: aquí solo cuenta la fecha.
        Schema::withoutForeignKeyConstraints(fn () => DB::table('facturas_proveedores')->insert([
            'proveedor_id' => 999, 'numero_factura' => $numero, 'fecha_factura' => $fecha, 'importe' => 10,
        ]));

        return (int) DB::table('facturas_proveedores')->where('numero_factura', $numero)->value('id');
    }

    private function fecha(int $id): ?string
    {
        return DB::table('facturas_proveedores')->where('id', $id)->value('fecha_factura');
    }

    public function test_pasa_las_fechas_a_tipo_fecha_y_vuelve_atras(): void
    {
        $marzo = $this->factura('F-1', '15/03/2026');
        $diciembre = $this->factura('F-2', '31/12/2025');

        $this->migracion->up();

        $this->assertSame('date', Schema::getColumnType('facturas_proveedores', 'fecha_factura'));
        $this->assertSame('2026-03-15', $this->fecha($marzo));
        $this->assertSame('2025-12-31', $this->fecha($diciembre));

        $this->migracion->down();

        $this->assertSame('varchar', Schema::getColumnType('facturas_proveedores', 'fecha_factura'));
        $this->assertSame('15/03/2026', $this->fecha($marzo));
        $this->assertSame('31/12/2025', $this->fecha($diciembre));
    }

    public function test_con_alguna_fecha_no_valida_se_para_dice_cuales_y_no_cambia_nada(): void
    {
        $buena = $this->factura('F-1', '15/03/2026');
        $febrero = $this->factura('F-2', '31/02/2026');
        $texto = $this->factura('F-3', 'FACTURA');
        $sinFecha = $this->factura('F-4', null);

        try {
            $this->migracion->up();
            $this->fail('La migración no se ha parado.');
        } catch (RuntimeException $e) {
            foreach ([$febrero, $texto, $sinFecha] as $id) {
                $this->assertStringContainsString("id {$id} ", $e->getMessage());
            }
            $this->assertStringNotContainsString("id {$buena} ", $e->getMessage());
        }

        $this->assertSame('varchar', Schema::getColumnType('facturas_proveedores', 'fecha_factura'));
        $this->assertSame('15/03/2026', $this->fecha($buena));
    }
}

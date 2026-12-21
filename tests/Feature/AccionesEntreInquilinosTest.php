<?php

namespace Tests\Feature;

use App\Livewire\AsientosContables\Lista as AsientosLista;
use App\Livewire\Facturas\Lista as FacturasLista;
use App\Livewire\Facturas\PagarFactura;
use App\Livewire\Horarios\Lista as HorariosLista;
use App\Livewire\Inmuebles\Crear\Steps\PropietariosStep;
use App\Livewire\Propietarios\Crear\Steps\CuentaBancariaStep;
use App\Livewire\Recibos\Lista as RecibosLista;
use App\Models\ApunteContable;
use App\Models\AsientoContable;
use App\Models\Cobro;
use App\Models\Comunidad;
use App\Models\CuentaContable;
use App\Models\EjercicioContable;
use App\Models\EmpresaContable;
use App\Models\FacturaProveedor;
use App\Models\FormaDePago;
use App\Models\Horario;
use App\Models\Inmueble;
use App\Models\PersonaComunidad;
use App\Models\Presupuesto;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Recibo;
use App\Models\TipoCuentaContable;
use App\Models\TipoEstadoPresupuesto;
use App\Models\TipoHorario;
use App\Models\TipoPresupuesto;
use App\Models\User;
use Database\Seeders\DemoComunidadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Hallazgo OWASP 5: las acciones buscan el registro solo dentro de la comunidad o
 * empresa contable activa, o entre los horarios de los roles del usuario. Con el número
 * de uno ajeno dan 403 y no cambian nada.
 */
class AccionesEntreInquilinosTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $login, array $roles = []): User
    {
        $user = User::forceCreate([
            'login'    => $login,
            'email'    => $login.'@example.test',
            'password' => bcrypt('secreto'),
        ]);
        $user->assignRole($roles);

        return $user;
    }

    /** @return array{0: Comunidad, 1: Comunidad} */
    private function dosComunidades(): array
    {
        $comunidades = (new DemoComunidadSeeder())->generar();

        return [$comunidades['edificio1'], $comunidades['edificio2']];
    }

    public function test_no_se_elige_una_persona_de_otra_comunidad(): void
    {
        [$a, $b] = $this->dosComunidades();
        $deA = PersonaComunidad::create(['comunidad_id' => $a->id, 'nombre' => 'Ana', 'documento_identificativo' => '11111111H']);
        $deB = PersonaComunidad::create(['comunidad_id' => $b->id, 'nombre' => 'Bea', 'documento_identificativo' => '22222222J']);

        $user = $this->usuario('dea', [$a->nombreRol()]);
        session(['comunidad_actual_id' => $a->id]);

        Livewire::actingAs($user)->test(CuentaBancariaStep::class)
            ->call('seleccionarTitular', $deB->id)
            ->assertForbidden();

        Livewire::actingAs($user)->test(PropietariosStep::class)
            ->call('seleccionarPersona', $deB->id)
            ->assertForbidden();

        Livewire::actingAs($user)->test(CuentaBancariaStep::class)
            ->call('seleccionarTitular', $deA->id)
            ->assertSet('persona_comunidad_id_titular', $deA->id);
    }

    public function test_no_se_paga_ni_se_corrige_una_factura_de_otra_comunidad(): void
    {
        [$a, $b] = $this->dosComunidades();
        $proveedorB = Proveedor::create([
            'persona_comunidad_id' => PersonaComunidad::create(['comunidad_id' => $b->id, 'nombre' => 'Proveedor B'])->id,
        ]);
        $facturaB = FacturaProveedor::create(['proveedor_id' => $proveedorB->id, 'numero_factura' => 'B-1', 'fecha_factura' => '2026-03-15', 'importe' => 100]);

        $user = $this->usuario('dea', [$a->nombreRol()]);
        session(['comunidad_actual_id' => $a->id]);

        Livewire::actingAs($user)->test(PagarFactura::class)
            ->call('abrir', $facturaB->id)
            ->assertForbidden();

        Livewire::actingAs($user)->test(PagarFactura::class)
            ->set('facturaId', $facturaB->id)
            ->set('fecha', now()->toDateString())
            ->set('importe', 100)
            ->call('guardar')
            ->assertForbidden();

        Livewire::actingAs($user)->test(FacturasLista::class)
            ->call('corregirCampo', $facturaB->id, 'fecha')
            ->assertForbidden();
    }

    public function test_no_se_cobra_un_recibo_de_otra_comunidad(): void
    {
        // Con los ids fijos, como en EnlazarRecibosContabilidadTest.
        DB::table('formas_de_pago')->insert([
            ['id' => FormaDePago::RECIBO_BANCARIO, 'descripcion' => 'Recibo bancario', 'estado_id' => 1],
            ['id' => FormaDePago::EFECTIVO, 'descripcion' => 'Efectivo', 'estado_id' => 1],
            ['id' => FormaDePago::TRANSFERENCIA, 'descripcion' => 'Transferencia', 'estado_id' => 1],
        ]);

        [$a, $b] = $this->dosComunidades();
        $presupuesto = Presupuesto::create([
            'comunidad_id'        => $a->id,
            'nombre'              => 'Presupuesto 2026',
            'anho'                => 2026,
            'tipo_presupuesto_id' => TipoPresupuesto::CUOTAS,
            'estado_id'           => TipoEstadoPresupuesto::PROVISIONAL,
        ]);
        $persona = PersonaComunidad::create(['comunidad_id' => $a->id, 'nombre' => 'Vecino', 'documento_identificativo' => '33333333P']);
        $inmueble = Inmueble::create([
            'comunidad_id' => $a->id, 'ocupacion_id' => 1, 'tipo_inmueble_id' => 1,
            'planta' => '1', 'puerta' => 'A', 'coeficiente' => 10,
        ]);
        $recibo = Recibo::create([
            'presupuesto_id'    => $presupuesto->id,
            'inmueble_id'       => $inmueble->id,
            'propietario_id'    => Propietario::create(['persona_comunidad_id' => $persona->id])->id,
            'numero_pago'       => 1,
            'fecha_vencimiento' => '2026-03-01',
            'importe'           => '50.00',
            'forma_de_pago_id'  => FormaDePago::TRANSFERENCIA,
        ]);
        $saldo = $recibo->fresh()->saldo;

        // Desde la comunidad B se intenta cobrar el recibo de la A.
        session(['comunidad_actual_id' => $b->id]);

        Livewire::actingAs($this->usuario('deb', [$b->nombreRol()]))->test(RecibosLista::class)
            ->set('cobroIds', [$recibo->id])
            ->set('cobroFecha', now()->toDateString())
            ->set('cobroFormaDePagoId', FormaDePago::TRANSFERENCIA)
            ->call('cobrar')
            ->assertForbidden();

        $this->assertEquals($saldo, $recibo->fresh()->saldo);
        $this->assertSame(0, Cobro::where('recibo_id', $recibo->id)->count());
    }

    public function test_no_se_borra_un_horario_de_otro(): void
    {
        $ajeno = Horario::create(['nombre' => 'Ajeno', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $propio = Horario::create(['nombre' => 'Propio', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);

        $user = $this->usuario('profe', [Role::firstOrCreate(['name' => 'horario-'.$propio->id, 'guard_name' => 'web'])]);

        Livewire::actingAs($user)->test(HorariosLista::class)
            ->call('borrar', $ajeno->id)
            ->assertForbidden();
        $this->assertNotNull($ajeno->fresh());

        Livewire::actingAs($user)->test(HorariosLista::class)->call('borrar', $propio->id);
        $this->assertNull($propio->fresh());
    }

    public function test_no_se_borra_un_asiento_de_otra_empresa_ni_de_un_ejercicio_cerrado(): void
    {
        $empresaA = EmpresaContable::create(['cif' => 'H11111111', 'razon_social' => 'Empresa A']);
        $empresaB = EmpresaContable::create(['cif' => 'H22222222', 'razon_social' => 'Empresa B']);

        $asiento = function (EmpresaContable $empresa, bool $cerrado): AsientoContable {
            $ejercicio = EjercicioContable::create([
                'empresa_contable_id' => $empresa->id,
                'nombre'              => $cerrado ? '2025' : '2026',
                'fecha_inicio'        => $cerrado ? '2025-01-01' : '2026-01-01',
                'fecha_fin'           => $cerrado ? '2025-12-31' : '2026-12-31',
                'cerrado'             => $cerrado,
            ]);

            return AsientoContable::create([
                'empresa_contable_id'   => $empresa->id,
                'ejercicio_contable_id' => $ejercicio->id,
                'numero'                => 1,
                'fecha'                 => $ejercicio->fecha_inicio,
                'concepto'              => 'Asiento de prueba',
            ]);
        };

        $deB = $asiento($empresaB, false);
        $cerradoDeA = $asiento($empresaA, true);
        $abiertoDeA = $asiento($empresaA, false);

        Permission::firstOrCreate(['name' => 'asiento-contable-delete', 'guard_name' => 'web']);
        $contable = Role::firstOrCreate(['name' => 'prueba-contable', 'guard_name' => 'web'])
            ->givePermissionTo('asiento-contable-delete');
        $user = $this->usuario('contable', [$contable, $empresaA->nombreRol()]);
        session(['empresa_contable_actual_id' => $empresaA->id]);

        Livewire::actingAs($user)->test(AsientosLista::class)
            ->call('borrar', $deB->id)
            ->assertForbidden();
        $this->assertNotNull($deB->fresh());

        Livewire::actingAs($user)->test(AsientosLista::class)
            ->call('borrar', $cerradoDeA->id)
            ->assertDispatched('toast-error');
        $this->assertNotNull($cerradoDeA->fresh());

        Livewire::actingAs($user)->test(AsientosLista::class)->call('borrar', $abiertoDeA->id);
        $this->assertNull($abiertoDeA->fresh());
    }

    public function test_no_se_invierte_un_asiento_de_otra_empresa(): void
    {
        $empresaA = EmpresaContable::create(['cif' => 'H11111111', 'razon_social' => 'Empresa A']);
        $empresaB = EmpresaContable::create(['cif' => 'H22222222', 'razon_social' => 'Empresa B']);

        // Un asiento de 10 € con la primera línea al Debe y la segunda al Haber.
        $asiento = function (EmpresaContable $empresa): AsientoContable {
            $ejercicio = EjercicioContable::create([
                'empresa_contable_id' => $empresa->id,
                'nombre'              => '2026',
                'fecha_inicio'        => '2026-01-01',
                'fecha_fin'           => '2026-12-31',
            ]);
            $asiento = AsientoContable::create([
                'empresa_contable_id'   => $empresa->id,
                'ejercicio_contable_id' => $ejercicio->id,
                'numero'                => 1,
                'fecha'                 => '2026-01-01',
                'concepto'              => 'Asiento de prueba',
            ]);
            foreach (['57200001' => ['debe' => 1000], '43000001' => ['haber' => 1000]] as $codigo => $importe) {
                $cuenta = CuentaContable::create([
                    'empresa_contable_id'     => $empresa->id,
                    'tipo_cuenta_contable_id' => TipoCuentaContable::ACTIVO,
                    'codigo'                  => $codigo,
                    'nombre'                  => 'Cuenta '.$codigo,
                    'estado_id'               => CuentaContable::ESTADO_ACTIVO,
                ]);
                ApunteContable::create(['asiento_contable_id' => $asiento->id, 'cuenta_contable_id' => $cuenta->id] + $importe);
            }

            return $asiento;
        };
        $debeDeLaPrimera = fn (AsientoContable $a) => $a->apuntesContables()->orderBy('id')->first()->debe;

        $deB = $asiento($empresaB);
        $deA = $asiento($empresaA);

        Permission::firstOrCreate(['name' => 'asiento-contable-edit', 'guard_name' => 'web']);
        $contable = Role::firstOrCreate(['name' => 'prueba-contable', 'guard_name' => 'web'])
            ->givePermissionTo('asiento-contable-edit');
        $user = $this->usuario('contable', [$contable, $empresaA->nombreRol()]);
        session(['empresa_contable_actual_id' => $empresaA->id]);

        Livewire::actingAs($user)->test(AsientosLista::class)
            ->call('confirmarInvertir', $deB->id)
            ->assertForbidden();

        Livewire::actingAs($user)->test(AsientosLista::class)
            ->call('invertir', $deB->id)
            ->assertForbidden();
        $this->assertSame(1000, $debeDeLaPrimera($deB));

        Livewire::actingAs($user)->test(AsientosLista::class)->call('invertir', $deA->id);
        $this->assertSame(0, $debeDeLaPrimera($deA));
    }
}

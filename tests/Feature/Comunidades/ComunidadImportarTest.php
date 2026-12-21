<?php

namespace Tests\Feature\Comunidades;

use App\Livewire\AdministracionSistema\Comunidades\Importar;
use App\Models\Comunidad;
use App\Models\User;
use App\Services\Comunidades\ComunidadExportador;
use App\Services\Facturas\AltaProveedorDesdeFactura;
use Database\Seeders\FormasDePagoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/**
 * La importación de una comunidad debe rechazar un ZIP si el CIF ya existe y, tras
 * borrar la comunidad original, aceptar exactamente el mismo ZIP y reconstruir la
 * comunidad aunque pueda recibir IDs distintos en el sistema destino. Solo importa quien
 * tiene el permiso del menú de Administración del sistema, y un ZIP con tablas que no son
 * de una comunidad (roles, usuarios…) se rechaza entero.
 */
class ComunidadImportarTest extends TestCase
{
    use RefreshDatabase;

    private Comunidad $comunidad;

    private string $nombreZip;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.debug', true);

        Storage::fake('coms');
        Storage::fake('local');
        Storage::fake(config('documentos.disco'));

        // fakeseed da por cargados los catálogos de DatabaseSeeder; los inmuebles demo
        // necesitan las formas de pago.
        $this->seed(FormasDePagoSeeder::class);
        $this->artisan('condominios:fakeseed')->assertExitCode(0);

        $this->comunidad = Comunidad::with('persona')->oldest('id')->firstOrFail();

        $this->nombreZip = app(ComunidadExportador::class)->exportar($this->comunidad);

        Permission::firstOrCreate(['name' => 'menu-administracion-sistema', 'guard_name' => 'web']);
    }

    private function usuario(string $login, bool $conPermiso): User
    {
        $user = User::forceCreate([
            'login'    => $login,
            'email'    => $login.'@example.test',
            'password' => bcrypt('secreto'),
        ]);

        // Los usuarios llevan roles, no permisos sueltos.
        if ($conPermiso) {
            $user->assignRole(
                Role::firstOrCreate(['name' => 'prueba-administracion-sistema', 'guard_name' => 'web'])
                    ->givePermissionTo('menu-administracion-sistema')
            );
        }

        return $user;
    }

    private function borrarComunidadOriginal(): void
    {
        $this->artisan('condominios:comunidad-borrar', ['comunidad' => $this->comunidad->id])
            ->expectsConfirmation('¿Continuar?', 'yes')
            ->assertExitCode(0);
    }

    /**
     * El ZIP exportado con un bloque más en datos.xml que asigna a $user el rol de
     * super-admin.
     */
    private function zipConTablaAjena(User $user): UploadedFile
    {
        $rol = Role::firstOrCreate(['name' => config('doslago.superadmin.nombre_rol'), 'guard_name' => 'web']);

        $ruta = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($ruta, Storage::disk('coms')->get($this->nombreZip));

        $zip = new ZipArchive();
        $zip->open($ruta);
        $xml = simplexml_load_string($zip->getFromName('datos.xml'));
        $fila = $xml->addChild('model_has_roles')->addChild('fila');
        $fila->addChild('role_id', (string) $rol->id);
        $fila->addChild('model_type', User::class);
        $fila->addChild('model_id', (string) $user->id);
        $zip->addFromString('datos.xml', $xml->asXML());
        $zip->close();

        $subido = UploadedFile::fake()->createWithContent(basename($this->nombreZip), file_get_contents($ruta));
        unlink($ruta);

        return $subido;
    }

    private function zipExportado(): UploadedFile
    {
        // fake(): el set() de ficheros de Livewire 4 necesita el $name que solo trae el
        // UploadedFile de pruebas.
        return UploadedFile::fake()->createWithContent(
            basename($this->nombreZip),
            Storage::disk('coms')->get($this->nombreZip),
        );
    }

    /**
     * La comunidad, con una factura de proveedor, exportada de nuevo y con la fecha de esa
     * factura cambiada en datos.xml: como la traían los ZIP de cuando era texto, o rota.
     */
    private function zipConFechaFactura(string $fecha): UploadedFile
    {
        (new AltaProveedorDesdeFactura())->ejecutar(
            comunidadId: $this->comunidad->id,
            documento: 'B12345674',
            razonSocial: 'FONTANERÍA DEL SUR SL',
            metadatosFichero: [],
            numeroFactura: 'F-ZIP',
            fecha: '01/01/2026',
            importe: '10,00',
        );

        $ruta = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($ruta, Storage::disk('coms')->get(app(ComunidadExportador::class)->exportar($this->comunidad)));

        $zip = new ZipArchive();
        $zip->open($ruta);
        $xml = simplexml_load_string($zip->getFromName('datos.xml'));
        foreach ($xml->facturas_proveedores->fila as $fila) {
            if ((string) $fila->numero_factura === 'F-ZIP') {
                $fila->fecha_factura = $fecha;
            }
        }
        $zip->addFromString('datos.xml', $xml->asXML());
        $zip->close();

        $subido = UploadedFile::fake()->createWithContent(basename($this->nombreZip), file_get_contents($ruta));
        unlink($ruta);

        return $subido;
    }

    public function test_un_zip_con_la_fecha_de_factura_en_dd_mm_aaaa_se_importa_como_fecha(): void
    {
        $admin = $this->usuario('admin', true);
        $zip = $this->zipConFechaFactura('15/03/2026');
        $this->borrarComunidadOriginal();

        Livewire::actingAs($admin)->test(Importar::class)
            ->set('zip', $zip)
            ->call('importar')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('facturas_proveedores', ['numero_factura' => 'F-ZIP', 'fecha_factura' => '2026-03-15']);
    }

    public function test_un_zip_con_una_factura_sin_fecha_valida_no_se_importa(): void
    {
        $cif = $this->comunidad->cif;
        $admin = $this->usuario('admin', true);
        $zip = $this->zipConFechaFactura('FACTURA');
        $this->borrarComunidadOriginal();

        Livewire::actingAs($admin)->test(Importar::class)
            ->set('zip', $zip)
            ->call('importar')
            ->assertHasErrors(['zip']);

        $this->assertDatabaseMissing('personas', ['documento_identificativo' => $cif]);
        $this->assertDatabaseMissing('facturas_proveedores', ['numero_factura' => 'F-ZIP']);
    }

    public function test_importar_falla_si_el_cif_ya_existe_y_luego_pasa_despues_de_borrar(): void
    {
        $cif = $this->comunidad->cif;
        $admin = $this->usuario('admin', true);

        Livewire::actingAs($admin)->test(Importar::class)
            ->set('zip', $this->zipExportado())
            ->call('importar')
            ->assertHasErrors(['zip']);

        $this->assertDatabaseHas('comunidades', ['id' => $this->comunidad->id]);
        $this->assertDatabaseHas('personas', ['documento_identificativo' => $this->comunidad->cif]);

        $this->borrarComunidadOriginal();

        $this->assertDatabaseMissing('comunidades', ['id' => $this->comunidad->id]);
        $this->assertDatabaseMissing('personas', ['documento_identificativo' => $cif]);

        Livewire::actingAs($admin)->test(Importar::class)
            ->set('zip', $this->zipExportado())
            ->call('importar')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('personas', ['documento_identificativo' => $cif]);

        $comunidadImportada = Comunidad::query()
            ->whereHas('persona', fn ($q) => $q->where('documento_identificativo', $cif))
            ->first();

        $this->assertNotNull($comunidadImportada);
    }

    public function test_sin_el_permiso_no_se_entra_ni_se_importa(): void
    {
        $user = $this->usuario('sinpermiso', false);

        $this->actingAs($user)
            ->get(route('sysadmin.comunidades.importar'))
            ->assertForbidden();

        Livewire::actingAs($user)->test(Importar::class)->assertForbidden();
    }

    public function test_un_zip_con_tablas_ajenas_se_rechaza_entero(): void
    {
        $cif = $this->comunidad->cif;
        $admin = $this->usuario('admin', true);
        $this->borrarComunidadOriginal();

        Livewire::actingAs($admin)->test(Importar::class)
            ->set('zip', $this->zipConTablaAjena($admin))
            ->call('importar')
            ->assertHasErrors(['zip']);

        $this->assertFalse($admin->fresh()->isSuperadmin());
        $this->assertDatabaseMissing('personas', ['documento_identificativo' => $cif]);
    }
}

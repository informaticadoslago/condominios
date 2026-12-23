<?php

namespace Tests\Feature\Horarios;

use App\Console\Commands\HorarioExportar;
use App\Livewire\Horarios\ExportarZip;
use App\Livewire\Horarios\Lista;
use App\Models\Horario;
use App\Models\TipoHorario;
use App\Models\User;
use App\Services\Horarios\LanzadorExportacionHorario as Lanzador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/**
 * Exportar en el menú de tres puntos de cada horario de la lista: solo con el permiso
 * horario-exportar y en los horarios del usuario; el modal pide la contraseña, lanza el
 * comando y vigila su fin. El comando cifra el ZIP con AES-256.
 */
class ExportarHorarioTest extends TestCase
{
    use RefreshDatabase;

    private Horario $propio;

    private Horario $ajeno;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('coms');
        Process::fake();
        config(['backup.backup.password' => 'de-las-copias']);

        $this->propio = Horario::create(['nombre' => 'Propio', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->ajeno = Horario::create(['nombre' => 'Ajeno', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
    }

    protected function tearDown(): void
    {
        putenv(HorarioExportar::VARIABLE_CONTRASENA);

        parent::tearDown();
    }

    private function usuario(bool $conPermiso): User
    {
        $user = User::forceCreate([
            'login'    => 'profe',
            'email'    => 'profe@example.test',
            'password' => bcrypt('secreto'),
        ]);

        $roles = [$this->propio->nombreRol()];
        if ($conPermiso) {
            $roles[] = Role::create(['name' => 'exportador', 'guard_name' => 'web'])->givePermissionTo('horario-exportar');
        }
        $user->assignRole($roles);

        return $user;
    }

    /** El modal del horario propio con la exportación ya lanzada. */
    private function lanzada(string $contrasena = 'secreta'): Testable
    {
        return Livewire::actingAs($this->usuario(true))->test(ExportarZip::class)
            ->call('mostrar', $this->propio->id)
            ->set('contrasena', $contrasena)
            ->call('exportar');
    }

    /** Simula el fin del proceso: lo que escribe el comando y su código de fin. */
    private function terminar(string $exportacion, string $codigo, string $salida): void
    {
        Storage::disk('coms')->put("exportaciones-horario/{$exportacion}/salida.log", $salida);
        Storage::disk('coms')->put("exportaciones-horario/{$exportacion}/fin", $codigo . "\n");
    }

    /** El único ZIP que ha dejado el comando en 'coms'. */
    private function zipGenerado(): ZipArchive
    {
        $ficheros = Storage::disk('coms')->files();
        $this->assertCount(1, $ficheros);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open(Storage::disk('coms')->path($ficheros[0])));

        return $zip;
    }

    public function test_sin_el_permiso_no_sale_el_menu_ni_se_exporta(): void
    {
        $user = $this->usuario(false);

        Livewire::actingAs($user)->test(Lista::class)
            ->assertSeeHtml('wire:click="confirmarBorrar(' . $this->propio->id . ')"')
            ->assertDontSeeHtml('btn-menu-horario-')
            ->assertDontSeeHtml('btn-exportar-horario-');

        Livewire::actingAs($user)->test(ExportarZip::class)
            ->call('mostrar', $this->propio->id)
            ->assertForbidden();

        Livewire::actingAs($user)->test(ExportarZip::class)
            ->call('exportar')
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_con_el_permiso_sale_el_menu_solo_en_sus_horarios(): void
    {
        $user = $this->usuario(true);

        Livewire::actingAs($user)->test(Lista::class)
            ->assertSeeHtml('id="btn-menu-horario-' . $this->propio->id . '"')
            ->assertSeeHtml('id="btn-exportar-horario-' . $this->propio->id . '"')
            ->assertDontSeeHtml('id="btn-menu-horario-' . $this->ajeno->id . '"')
            ->assertDontSeeHtml('id="btn-exportar-horario-' . $this->ajeno->id . '"');

        Livewire::actingAs($user)->test(ExportarZip::class)
            ->call('mostrar', $this->ajeno->id)
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_abre_el_modal_pide_la_contrasena_y_lanza_el_comando(): void
    {
        $componente = Livewire::actingAs($this->usuario(true))->test(ExportarZip::class)
            ->call('mostrar', $this->propio->id)
            ->assertSet('abrir', true)
            ->assertSet('estado', '')
            ->assertSeeHtml('id="contrasena-exportacion-horario"')
            ->assertSeeHtml('id="btn-exportar-zip"')
            ->assertDontSeeHtml('wire:poll');

        // Abrir el modal no exporta: hace falta pulsar Exportar.
        Process::assertNothingRan();

        $componente->set('contrasena', 'secreta')
            ->call('exportar')
            ->assertSet('estado', Lanzador::EN_CURSO)
            ->assertSet('contrasena', '')
            ->assertSeeHtml('wire:poll.2s="comprobar"')
            ->assertDontSeeHtml('id="contrasena-exportacion-horario"')
            ->assertDontSeeHtml('btn-descargar-exportacion');

        // La contraseña va por el entorno, no en la orden.
        Process::assertRan(fn ($proceso) => str_starts_with($proceso->command, 'nohup sh -c ')
            && str_contains($proceso->command, 'artisan condominios:horario-exportar ' . $this->propio->id . ' ')
            && str_ends_with($proceso->command, ' &')
            && ! str_contains($proceso->command, 'secreta')
            && $proceso->environment === [HorarioExportar::VARIABLE_CONTRASENA => 'secreta']
            && $proceso->path === base_path());

        // Sin código de fin sigue en curso, y pulsar otra vez no lanza otra.
        $componente->call('comprobar')->assertSet('estado', Lanzador::EN_CURSO);
        $componente->call('exportar');
        Process::assertRanTimes(fn () => true, 1);

        // Con el modal cerrado deja de preguntar.
        $componente->call('cerrar')->assertDontSeeHtml('wire:poll');
    }

    public function test_con_la_contrasena_vacia_el_comando_usa_la_de_las_copias(): void
    {
        $this->lanzada('')->assertSet('estado', Lanzador::EN_CURSO);

        // Sin contraseña escrita no se pasa ninguna (false quita la variable del entorno).
        Process::assertRan(fn ($proceso) => $proceso->environment === [HorarioExportar::VARIABLE_CONTRASENA => false]);
    }

    public function test_con_la_contrasena_vacia_y_sin_la_de_las_copias_no_exporta(): void
    {
        config(['backup.backup.password' => null]);

        $this->lanzada('')
            ->assertSet('estado', Lanzador::FALLIDA)
            ->assertSet('errores', [__('Escribe una contraseña: no hay ninguna configurada para las copias de seguridad.')])
            ->assertSeeHtml('id="contrasena-exportacion-horario"')
            ->assertSeeHtml('id="btn-exportar-zip"');

        Process::assertNothingRan();
    }

    public function test_al_terminar_bien_sale_descargar(): void
    {
        $componente = $this->lanzada();
        $exportacion = $componente->get('exportacion');

        $zip = 'horario-' . $this->propio->id . '-propio-20261223_120000.zip';
        Storage::disk('coms')->put($zip, 'contenido');
        $this->terminar($exportacion, '0', "Exportando horario 'Propio' (#{$this->propio->id})...\nExportación completada: storage/app/coms/{$zip}\n");

        $componente->call('comprobar')
            ->assertSet('estado', Lanzador::TERMINADA)
            ->assertSet('fichero', $zip)
            ->assertSeeHtml('id="btn-descargar-exportacion"')
            ->assertDontSeeHtml('btn-exportar-zip')
            ->assertDontSeeHtml('wire:poll');

        $this->assertFalse(Storage::disk('coms')->exists("exportaciones-horario/{$exportacion}"));

        $componente->call('descargar')->assertFileDownloaded($zip);
    }

    public function test_al_terminar_mal_salen_los_errores_del_comando(): void
    {
        $componente = $this->lanzada();

        $this->terminar($componente->get('exportacion'), '1', "No existe el horario #{$this->propio->id}.\n");

        $componente->call('comprobar')
            ->assertSet('estado', Lanzador::FALLIDA)
            ->assertSet('errores', ["No existe el horario #{$this->propio->id}."])
            ->assertSeeHtml('id="exportacion-fallida"')
            ->assertSeeHtml('id="btn-exportar-zip"')
            ->assertDontSeeHtml('btn-descargar-exportacion');

        $componente->call('descargar')->assertNotFound();
    }

    public function test_si_falla_php_no_se_ensenan_rutas_ni_codigo(): void
    {
        $componente = $this->lanzada();

        $this->terminar($componente->get('exportacion'), '1', <<<'TXT'

   InvalidArgumentException

  Database connection [nonexistent] not configured.

  at vendor/laravel/framework/src/Illuminate/Database/DatabaseManager.php:226
    225▕         if (is_null($config)) {
  ➜ 226▕             throw new InvalidArgumentException("Database connection [{$name}] not configured.");

  20  artisan:16
      Illuminate\Foundation\Application::handleCommand(Object(Symfony\Component\Console\Input\ArgvInput))
TXT);

        $componente->call('comprobar')
            ->assertSet('estado', Lanzador::FALLIDA)
            ->assertSet('errores', [__('No se ha podido exportar el horario. El detalle queda en el registro de errores de la aplicación.')])
            ->assertDontSeeHtml('vendor/')
            ->assertDontSeeHtml('Exception')
            ->assertDontSeeHtml('nonexistent');
    }

    public function test_si_no_termina_en_diez_minutos_da_error(): void
    {
        $componente = $this->lanzada();

        $this->travel(9)->minutes();
        $componente->call('comprobar')->assertSet('estado', Lanzador::EN_CURSO);

        $this->travel(2)->minutes();
        $componente->call('comprobar')
            ->assertSet('estado', Lanzador::FALLIDA)
            ->assertSet('errores', [__('La exportación no ha terminado en 10 minutos.')]);
    }

    public function test_el_comando_cifra_el_zip_con_la_contrasena_recibida(): void
    {
        putenv(HorarioExportar::VARIABLE_CONTRASENA . '=secreta');

        $this->artisan('condominios:horario-exportar', ['horario' => $this->propio->id])->assertExitCode(0);

        $zip = $this->zipGenerado();
        $this->assertSame(2, $zip->numFiles);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertSame(ZipArchive::EM_AES_256, $zip->statIndex($i)['encryption_method']);
        }

        // Sin contraseña, o con la de las copias, no se lee; con la recibida, sí.
        $this->assertFalse($zip->getFromName('datos.xml'));
        $zip->setPassword('de-las-copias');
        $this->assertFalse($zip->getFromName('datos.xml'));
        $zip->setPassword('secreta');
        $this->assertStringContainsString('<horario_export', (string) $zip->getFromName('datos.xml'));
    }

    public function test_el_comando_sin_contrasena_recibida_cifra_con_la_de_las_copias(): void
    {
        $this->artisan('condominios:horario-exportar', ['horario' => $this->propio->id])->assertExitCode(0);

        $zip = $this->zipGenerado();
        $this->assertSame(ZipArchive::EM_AES_256, $zip->statIndex(0)['encryption_method']);
        $this->assertFalse($zip->getFromName('datos.xml'));
        $zip->setPassword('de-las-copias');
        $this->assertStringContainsString('<horario_export', (string) $zip->getFromName('datos.xml'));
    }

    public function test_el_comando_sin_ninguna_contrasena_no_exporta(): void
    {
        config(['backup.backup.password' => null]);

        $this->artisan('condominios:horario-exportar', ['horario' => $this->propio->id])
            ->expectsOutput('No hay contraseña para cifrar el ZIP: ni la escrita al exportar ni la de las copias de seguridad.')
            ->assertExitCode(1);

        $this->assertSame([], Storage::disk('coms')->files());
    }
}

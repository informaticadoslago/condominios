<?php

namespace Tests\Feature\Horarios;

use App\Livewire\Horarios\ImportarZip;
use App\Models\Horario;
use App\Models\Modulo;
use App\Models\TipoHorario;
use App\Models\User;
use App\Services\Horarios\HorarioExportador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/**
 * Importar un horario: el ZIP cifrado se abre con la contraseña escrita o, vacía, con la
 * de las copias de seguridad; los antiguos, sin cifrar, se siguen importando. Solo entran
 * las tablas del horario (ni usuarios ni roles ni permisos) y nada apunta a otro horario.
 */
class ImportarHorarioTest extends TestCase
{
    use RefreshDatabase;

    private Horario $horario;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('coms');
        Storage::fake('local');
        config(['backup.backup.password' => 'de-las-copias']);

        $this->horario = Horario::create(['nombre' => 'Original', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        Modulo::create(['horario_id' => $this->horario->id, 'nombre' => 'DAW', 'estado_id' => Modulo::ESTADO_ACTIVO]);

        $this->user = User::forceCreate([
            'login'    => 'profe',
            'email'    => 'profe@example.test',
            'password' => bcrypt('secreto'),
        ]);
    }

    /** El contenido del ZIP exportado del horario. */
    private function exportado(?string $contrasena): string
    {
        return Storage::disk('coms')->get(app(HorarioExportador::class)->exportar($this->horario, $contrasena));
    }

    /** El ZIP sin cifrar con datos.xml retocado. */
    private function manipulado(callable $retocar): string
    {
        $original = Storage::disk('coms')->path(app(HorarioExportador::class)->exportar($this->horario));

        $zip = new ZipArchive();
        $zip->open($original);
        $zip->addFromString('datos.xml', $retocar((string) $zip->getFromName('datos.xml')));
        $zip->close();

        return (string) file_get_contents($original);
    }

    private function importar(string $contenido, string $contrasena = ''): Testable
    {
        return Livewire::actingAs($this->user)->test(ImportarZip::class)
            ->call('mostrar')
            ->set('zip', UploadedFile::fake()->createWithContent('horario.zip', $contenido))
            ->set('contrasena', $contrasena)
            ->call('importar');
    }

    private function copia(): ?Horario
    {
        return Horario::where('id', '!=', $this->horario->id)->first();
    }

    public function test_el_modal_pide_la_contrasena(): void
    {
        Livewire::actingAs($this->user)->test(ImportarZip::class)
            ->call('mostrar')
            ->assertSeeHtml('id="contrasena-importacion-horario"');
    }

    public function test_importa_un_zip_cifrado_con_su_contrasena(): void
    {
        $this->importar($this->exportado('secreta'), 'secreta')
            ->assertHasNoErrors()
            ->assertSet('contrasena', '')
            ->assertSet('abrir', false);

        $this->assertSame('Original', $this->copia()?->nombre);
        $this->assertSame(1, Modulo::where('horario_id', $this->copia()->id)->count());
    }

    public function test_con_otra_contrasena_no_importa_nada(): void
    {
        $this->importar($this->exportado('secreta'), 'otra')
            ->assertHasErrors('zip')
            ->assertSee('La contraseña no es correcta.');

        $this->assertNull($this->copia());
    }

    public function test_con_la_contrasena_vacia_usa_la_de_las_copias(): void
    {
        $this->importar($this->exportado('de-las-copias'))->assertHasNoErrors();

        $this->assertNotNull($this->copia());
    }

    public function test_cifrado_sin_contrasena_escrita_ni_de_las_copias_no_importa(): void
    {
        $contenido = $this->exportado('secreta');
        config(['backup.backup.password' => null]);

        $this->importar($contenido)
            ->assertHasErrors('zip')
            ->assertSee('El ZIP tiene contraseña: escríbela para importarlo.');

        $this->assertNull($this->copia());
    }

    public function test_un_zip_antiguo_sin_cifrar_se_sigue_importando(): void
    {
        $this->importar($this->exportado(null))->assertHasNoErrors();

        $this->assertNotNull($this->copia());
    }

    public function test_no_importa_usuarios_roles_ni_permisos(): void
    {
        $usuarios = User::count();
        $roles = Role::count();
        $permisos = Permission::count();
        $asignaciones = [
            DB::table('model_has_roles')->count(),
            DB::table('model_has_permissions')->count(),
            DB::table('role_has_permissions')->count(),
        ];

        $contenido = $this->manipulado(fn (string $xml) => str_replace('</horario_export>', <<<XML
              <users><fila><id>999</id><login>intruso</login><email>intruso@example.test</email><password>x</password></fila></users>
              <roles><fila><id>999</id><name>intruso</name><guard_name>web</guard_name></fila></roles>
              <permissions><fila><id>999</id><name>intruso-todo</name><guard_name>web</guard_name></fila></permissions>
              <model_has_roles><fila><role_id>999</role_id><model_type>App\\Models\\User</model_type><model_id>{$this->user->id}</model_id></fila></model_has_roles>
              <model_has_permissions><fila><permission_id>999</permission_id><model_type>App\\Models\\User</model_type><model_id>{$this->user->id}</model_id></fila></model_has_permissions>
              <role_has_permissions><fila><permission_id>999</permission_id><role_id>999</role_id></fila></role_has_permissions>
            </horario_export>
            XML, $xml));

        $this->importar($contenido)->assertHasNoErrors();
        $copia = $this->copia();
        $this->assertNotNull($copia);

        $this->assertSame($usuarios, User::count());
        $this->assertSame($permisos, Permission::count());
        $this->assertSame($asignaciones, [
            DB::table('model_has_roles')->count(),
            DB::table('model_has_permissions')->count(),
            DB::table('role_has_permissions')->count(),
        ]);
        $this->assertFalse(User::where('login', 'intruso')->exists());
        $this->assertFalse(Role::where('name', 'intruso')->exists());
        $this->assertFalse(Permission::where('name', 'intruso-todo')->exists());

        // Solo el rol vacío del horario nuevo, como al crear uno a mano.
        $this->assertSame($roles + 1, Role::count());
        $rol = Role::where('name', $copia->nombreRol())->sole();
        $this->assertSame(0, $rol->permissions()->count());
        $this->assertSame(0, $rol->users()->count());
        $this->assertFalse($this->user->fresh()->hasRole($copia->nombreRol()));
    }

    public function test_un_zip_que_apunta_a_otro_horario_no_importa_nada(): void
    {
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $moduloDelOtro = Modulo::create(['horario_id' => $otro->id, 'nombre' => 'ASIR', 'estado_id' => Modulo::ESTADO_ACTIVO]);
        $horarios = Horario::count();
        $modulos = Modulo::count();

        // El módulo del ZIP dice ser del otro horario, que no viene en el ZIP.
        $contenido = $this->manipulado(function (string $xml) use ($otro) {
            $retocado = preg_replace(
                '#(<modulos>.*?<horario_id>)' . $this->horario->id . '(</horario_id>)#s',
                '${1}' . $otro->id . '${2}',
                $xml,
                1,
                $cambios
            );
            $this->assertSame(1, $cambios);

            return $retocado;
        });

        $this->importar($contenido)->assertHasErrors('zip');

        $this->assertSame($horarios, Horario::count());
        $this->assertSame($modulos, Modulo::count());
        $this->assertSame(['ASIR'], Modulo::where('horario_id', $otro->id)->pluck('nombre')->all());
        $this->assertSame('ASIR', $moduloDelOtro->fresh()->nombre);
    }
}

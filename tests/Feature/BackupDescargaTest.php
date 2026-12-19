<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Las copias de seguridad llevan la base de datos y los ficheros enteros: solo las
 * descarga quien tiene backup-download, y la lista solo la ve quien tiene backup-list.
 */
class BackupDescargaTest extends TestCase
{
    use RefreshDatabase;

    private const FICHERO = 'condominios/2026-12-18-10-10-00.zip';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        Storage::disk('backups')->put(self::FICHERO, 'contenido de la copia');

        Permission::firstOrCreate(['name' => 'backup-list', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'backup-download', 'guard_name' => 'web']);
    }

    private function usuario(string $login, array $permisos = []): User
    {
        $user = User::forceCreate([
            'login'    => $login,
            'email'    => $login.'@example.test',
            'password' => bcrypt('secreto'),
        ]);

        // Los usuarios llevan roles, no permisos sueltos: un rol de prueba con ellos.
        if ($permisos !== []) {
            $user->assignRole(
                Role::firstOrCreate(['name' => 'prueba-'.$login, 'guard_name' => 'web'])->givePermissionTo($permisos)
            );
        }

        return $user;
    }

    public function test_sin_permiso_no_se_descarga_ni_se_ve_la_lista(): void
    {
        $user = $this->usuario('sinpermiso');

        $this->actingAs($user)
            ->get(route('sysadmin.backups.download', ['fichero' => self::FICHERO]))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('sysadmin.backups.index'))
            ->assertForbidden();
    }

    public function test_con_backup_download_se_descarga(): void
    {
        $respuesta = $this->actingAs($this->usuario('copias', ['backup-download']))
            ->get(route('sysadmin.backups.download', ['fichero' => self::FICHERO]));

        $respuesta->assertOk();
        $this->assertSame('contenido de la copia', $respuesta->streamedContent());
    }
}

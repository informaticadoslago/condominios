<?php

namespace Tests\Feature\Comunidades;

use App\Livewire\Comunidades\Formulario;
use App\Livewire\Comunidades\Lista;
use App\Models\Comunidad;
use App\Models\User;
use Database\Seeders\DemoComunidadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Gestión de comunidades: la página pide gestion-comunidad y comunidad-list; «Nuevo»,
 * comunidad-create; el lápiz y el enlace con contabilidad, comunidad-edit; la papelera y
 * reactivar, comunidad-delete. Y todo solo sobre las comunidades de los roles del
 * usuario (comunidad-{id} o global-comunidad).
 */
class ComunidadPermisosTest extends TestCase
{
    use RefreshDatabase;

    private Comunidad $a;

    private Comunidad $b;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['gestion-comunidad', 'comunidad-list', 'comunidad-create', 'comunidad-edit', 'comunidad-delete'] as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        Role::firstOrCreate(['name' => 'global-comunidad', 'guard_name' => 'web']);

        $comunidades = (new DemoComunidadSeeder())->generar();
        $this->a = $comunidades['edificio1'];
        $this->b = $comunidades['edificio2'];
    }

    private function usuario(string $login, array $permisos = [], array $roles = []): User
    {
        $user = User::forceCreate([
            'login'    => $login,
            'email'    => $login.'@example.test',
            'password' => bcrypt('secreto'),
            // La ruta pasa por 'verified' antes que por los permisos.
            'email_verified_at' => now(),
        ]);

        // Los usuarios llevan roles, no permisos sueltos: los permisos van en un rol de
        // prueba, junto a los de acceso a comunidades.
        if ($permisos !== []) {
            $roles[] = Role::firstOrCreate(['name' => 'prueba-'.$login, 'guard_name' => 'web'])->givePermissionTo($permisos);
        }
        $user->assignRole($roles);

        return $user;
    }

    // Un usuario por test: con dos en la misma sesión, AuthenticateSession cierra la
    // del segundo y redirige en vez de dar 403.
    public function test_la_pagina_exige_gestion_comunidad(): void
    {
        $this->actingAs($this->usuario('sololista', ['comunidad-list']))
            ->get(route('comunidades.index'))
            ->assertForbidden();
    }

    public function test_la_pagina_exige_comunidad_list(): void
    {
        $this->actingAs($this->usuario('sologestion', ['gestion-comunidad']))
            ->get(route('comunidades.index'))
            ->assertForbidden();
    }

    public function test_la_lista_solo_ensena_las_comunidades_de_sus_roles(): void
    {
        $ids = fn ($items) => collect($items->items())->pluck('id')->sort()->values()->all();

        Livewire::actingAs($this->usuario('dea', ['comunidad-list'], [$this->a->nombreRol()]))
            ->test(Lista::class)
            ->assertViewHas('items', fn ($items) => $ids($items) === [$this->a->id]);

        Livewire::actingAs($this->usuario('global', ['comunidad-list'], ['global-comunidad']))
            ->test(Lista::class)
            ->assertViewHas('items', fn ($items) => $ids($items) === collect([$this->a->id, $this->b->id])->sort()->values()->all());
    }

    public function test_modificar_exige_comunidad_edit_y_acceso_a_la_comunidad(): void
    {
        $cuentaB = $this->b->cuentasBancarias()->firstOrFail();
        $ibanB = $cuentaB->iban;

        $editor = $this->usuario('editor', ['comunidad-edit'], [$this->a->nombreRol()]);

        Livewire::actingAs($editor)->test(Formulario::class)
            ->call('editar', $this->b->id)
            ->assertForbidden();

        Livewire::actingAs($editor)->test(Formulario::class)
            ->call('renombrarCuentaContable', $cuentaB->id)
            ->assertForbidden();

        Livewire::actingAs($editor)->test(Formulario::class)
            ->call('editar', $this->a->id)
            ->assertSet('abrir', true);

        Livewire::actingAs($this->usuario('sinedit', [], [$this->a->nombreRol()]))->test(Formulario::class)
            ->call('editar', $this->a->id)
            ->assertForbidden();

        $this->assertSame($ibanB, $cuentaB->fresh()->iban);
    }

    public function test_crear_exige_comunidad_create(): void
    {
        Livewire::actingAs($this->usuario('sincreate'))->test(Formulario::class)
            ->call('crear')
            ->assertForbidden();

        Livewire::actingAs($this->usuario('creador', ['comunidad-create']))->test(Formulario::class)
            ->call('crear')
            ->assertSet('abrir', true);
    }

    public function test_baja_reactivar_y_enlace_exigen_su_permiso_y_acceso(): void
    {
        $gestor = $this->usuario('gestor', ['comunidad-list', 'comunidad-edit', 'comunidad-delete'], [$this->a->nombreRol()]);

        Livewire::actingAs($gestor)->test(Lista::class)
            ->call('ejecutarBaja', $this->b->id)
            ->assertForbidden();
        $this->assertSame(Comunidad::ESTADO_ACTIVO, (int) $this->b->fresh()->estado_id);

        Livewire::actingAs($gestor)->test(Lista::class)
            ->call('enlazarContabilidad', $this->b->id)
            ->assertForbidden();

        Livewire::actingAs($gestor)->test(Lista::class)->call('ejecutarBaja', $this->a->id);
        $this->assertSame(Comunidad::ESTADO_BAJA, (int) $this->a->fresh()->estado_id);

        Livewire::actingAs($gestor)->test(Lista::class)->call('ejecutarReactivar', $this->a->id);
        $this->assertSame(Comunidad::ESTADO_ACTIVO, (int) $this->a->fresh()->estado_id);

        Livewire::actingAs($this->usuario('sindelete', ['comunidad-list'], [$this->a->nombreRol()]))->test(Lista::class)
            ->call('ejecutarBaja', $this->a->id)
            ->assertForbidden();
        $this->assertSame(Comunidad::ESTADO_ACTIVO, (int) $this->a->fresh()->estado_id);
    }
}

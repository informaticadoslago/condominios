<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cada opción del menú lateral (config/sidebar.php) protege su página con su permiso:
 * un usuario sin ningún rol recibe 403 en todas, salvo en Inicio. Una opción nueva que
 * se añada al menú sin ->can() en su ruta hace fallar este test.
 */
class MenuPermisosTest extends TestCase
{
    use RefreshDatabase;

    /** Las abre cualquier usuario identificado. */
    private const LIBRES = ['dashboard'];

    /** @return array<int, string> */
    private function rutasDelMenu(): array
    {
        $rutas = [];
        $menu = config('sidebar');

        array_walk_recursive($menu, function ($valor, $clave) use (&$rutas) {
            if ($clave === 'route') {
                $rutas[] = $valor;
            }
        });

        return array_values(array_diff(array_unique($rutas), self::LIBRES));
    }

    public function test_un_usuario_sin_roles_no_entra_en_ninguna_opcion_del_menu(): void
    {
        $user = User::forceCreate([
            'login'    => 'sinroles',
            'email'    => 'sinroles@example.test',
            'password' => bcrypt('secreto'),
        ]);

        $rutas = $this->rutasDelMenu();
        $this->assertNotEmpty($rutas);

        $abiertas = [];
        foreach ($rutas as $ruta) {
            $estado = $this->actingAs($user)->get(route($ruta))->getStatusCode();

            if ($estado !== 403) {
                $abiertas[] = "{$ruta} ({$estado})";
            }
        }

        $this->assertSame([], $abiertas, 'Opciones del menú que no dan 403 a un usuario sin roles');
    }
}

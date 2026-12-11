<?php

namespace Tests\Feature\Inmuebles;

use App\Livewire\Inmuebles\Lista as InmueblesLista;
use App\Models\Comunidad;
use App\Models\CuentaBancaria;
use App\Models\FormaDePago;
use App\Models\FormaPagoInmueble;
use App\Models\Inmueble;
use App\Models\MandatoSepa;
use App\Models\PersonaComunidad;
use App\Models\Propietario;
use App\Models\TipoContacto;
use App\Models\TipoDocumentoIdentificativo;
use App\Models\Titularidad;
use App\Models\User;
use Database\Seeders\DemoComunidadSeeder;
use Database\Seeders\FormasDePagoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

/** Fichas de propietarios desde la lista de inmuebles: media hoja A4 por inmueble. */
class FichasPropietariosTest extends TestCase
{
    use RefreshDatabase;

    private Comunidad $comunidad;

    /** Lo que recibe la vista del PDF, para comprobar qué va en cada ficha. */
    private array $fichas = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->comunidad = (new DemoComunidadSeeder())->generar()['edificio1'];

        View::composer('pdf.fichas-propietarios', fn ($view) => $this->fichas = $view->getData()['fichas']);
    }

    private function usuarioDeLaComunidad(): User
    {
        if ($usuario = User::where('login', 'tester')->first()) {
            return $usuario;
        }

        // Como en TokensApiTest: UserFactory es la de Jetstream y no casa con esta tabla users.
        $usuario = User::forceCreate([
            'login'             => 'tester',
            'email'             => 'tester@example.test',
            'password'          => bcrypt('secreto'),
            'email_verified_at' => now(),
        ]);
        $usuario->assignRole($this->comunidad->nombreRol());

        return $usuario;
    }

    private function pedir(array $parametros = [])
    {
        return $this->actingAs($this->usuarioDeLaComunidad())
            ->withSession(['comunidad_actual_id' => $this->comunidad->id])
            ->get(route('inmuebles.fichas-propietarios', $parametros));
    }

    /** Páginas del PDF, contando sus objetos /Type /Page (ver CartaTest::paginasDelPdf). */
    private function paginas($respuesta): int
    {
        return preg_match_all('/\/Type\s*\/Page(?![a-zA-Z])/', $respuesta->getContent());
    }

    private function propietario(string $nombre, ?Comunidad $comunidad = null): Propietario
    {
        $persona = PersonaComunidad::create([
            'comunidad_id'             => ($comunidad ?? $this->comunidad)->id,
            'nombre'                   => $nombre,
            'apellido1'                => 'Pérez',
            'tipo_documento_id'        => TipoDocumentoIdentificativo::DOCUMENTO_NIE,
            'documento_identificativo' => 'X'.random_int(1000000, 9999999).'L',
        ]);

        return Propietario::create(['persona_comunidad_id' => $persona->id]);
    }

    private function inmueble(string $planta, ?string $puerta, array $titulares = [], ?Comunidad $comunidad = null): Inmueble
    {
        $inmueble = Inmueble::create([
            'comunidad_id'     => ($comunidad ?? $this->comunidad)->id,
            'ocupacion_id'     => 1,
            'tipo_inmueble_id' => 1,
            'planta'           => $planta,
            'puerta'           => $puerta,
            'coeficiente'      => 10,
        ]);

        foreach ($titulares as [$propietario, $cuota]) {
            Titularidad::create([
                'inmueble_id'    => $inmueble->id,
                'propietario_id' => $propietario->id,
                'cuota_percent'  => $cuota,
                'causa'          => Titularidad::CAUSA_COMPRAVENTA,
                'fecha_inicio'   => '2020-01-01',
            ]);
        }

        return $inmueble;
    }

    private function cuenta(Propietario $propietario, string $iban, ?string $mandato = null): CuentaBancaria
    {
        $cuenta = CuentaBancaria::create([
            'titular_type' => Propietario::class,
            'titular_id'   => $propietario->id,
            'iban'         => $iban,
        ]);

        if ($mandato) {
            MandatoSepa::create([
                'comunidad_id'       => $this->comunidad->id,
                'cuenta_bancaria_id' => $cuenta->id,
                'referencia'         => $mandato,
                'fecha_firma'        => '2026-01-15',
            ]);
        }

        return $cuenta;
    }

    public function test_sin_marcar_salen_todos_los_de_la_comunidad_por_planta_dos_por_hoja(): void
    {
        $this->inmueble('2', 'A');
        $this->inmueble('0', null);
        $this->inmueble('1', 'B');
        $this->inmueble('1', 'A');
        $this->inmueble('1', 'A', [], (new DemoComunidadSeeder())->generar()['edificio1']);

        $respuesta = $this->pedir()->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame(['Bajo', '1ºA', '1ºB', '2ºA'], array_column($this->fichas, 'piso'));
        $this->assertSame(2, $this->paginas($respuesta), 'Media hoja por inmueble.');
    }

    public function test_solo_los_marcados_y_los_de_otra_comunidad_no(): void
    {
        $a = $this->inmueble('1', 'A');
        $this->inmueble('1', 'B');
        $ajeno = $this->inmueble('3', 'C', [], (new DemoComunidadSeeder())->generar()['edificio1']);

        $respuesta = $this->pedir(['inmuebles' => "{$a->id},{$ajeno->id}"])->assertOk();

        $this->assertSame(['1ºA'], array_column($this->fichas, 'piso'));
        $this->assertSame(1, $this->paginas($respuesta));

        $this->pedir(['inmuebles' => $ajeno->id])->assertNotFound();
    }

    public function test_propietarios_por_cuota_con_documento_y_contactos_activos(): void
    {
        $ana = $this->propietario('Ana');
        $zoe = $this->propietario('Zoe');
        $ana->persona->contactos()->create(['tipo_contacto_id' => TipoContacto::EMAIL, 'descripcion' => 'Email', 'valor' => 'ana@example.test', 'estado_id' => 1]);
        $ana->persona->contactos()->create(['tipo_contacto_id' => TipoContacto::TELEFONO, 'descripcion' => 'Teléfono', 'valor' => '600111222', 'estado_id' => 1]);
        $ana->persona->contactos()->create(['tipo_contacto_id' => TipoContacto::TELEFONO, 'descripcion' => 'Antiguo', 'valor' => '600999999', 'estado_id' => 2]);

        $this->inmueble('1', 'A', [[$ana, 25], [$zoe, 75]]);

        $this->pedir()->assertOk();

        $propietarios = $this->fichas[0]['propietarios'];
        $this->assertSame(['Zoe Pérez', 'Ana Pérez'], array_column($propietarios, 'nombre'));
        $this->assertSame([75.0, 25.0], array_column($propietarios, 'cuota'));
        $this->assertStringEndsWith($ana->persona->documento_identificativo, $propietarios[1]['documento']);
        $this->assertSame(
            [['tipo' => 'Teléfono', 'valor' => '600111222'], ['tipo' => 'Email', 'valor' => 'ana@example.test']],
            $propietarios[1]['contactos'],
            'Los teléfonos antes que el correo, y el inactivo no sale.'
        );
    }

    public function test_de_las_cuentas_solo_sale_la_del_mandato(): void
    {
        $this->seed(FormasDePagoSeeder::class);

        $ana = $this->propietario('Ana');
        $this->cuenta($ana, 'ES7921000813610123456789');
        $this->cuenta($ana, 'ES9121000418450200051332', 'P19X1234567L0001');
        $inmueble = $this->inmueble('1', 'A', [[$ana, 100]]);

        $sinMandato = $this->propietario('Zoe');
        $this->cuenta($sinMandato, 'ES6000491500051234567892');
        $this->inmueble('2', 'A', [[$sinMandato, 100]]);

        FormaPagoInmueble::create([
            'inmueble_id'      => $inmueble->id,
            'propietario_id'   => $ana->id,
            'forma_de_pago_id' => FormaDePago::RECIBO_BANCARIO,
            'fecha_inicio'     => '2020-01-01',
        ]);

        $this->pedir()->assertOk();

        $this->assertSame('ES91 2100 0418 4502 0005 1332', $this->fichas[0]['cuenta']['iban']);
        $this->assertSame('P19X1234567L0001', $this->fichas[0]['cuenta']['mandato']);
        $this->assertSame('Ana Pérez', $this->fichas[0]['cuenta']['titular']);
        $this->assertNotNull($this->fichas[0]['formaDePago']);
        $this->assertNull($this->fichas[1]['cuenta'], 'Sin mandato no se enseña ninguna cuenta.');
        $this->assertNull($this->fichas[1]['formaDePago']);
    }

    public function test_el_menu_de_la_lista_lleva_lo_marcado(): void
    {
        $this->actingAs($this->usuarioDeLaComunidad());
        session(['comunidad_actual_id' => $this->comunidad->id]);

        $a = $this->inmueble('1', 'A');
        $this->inmueble('1', 'B');

        Livewire::test(InmueblesLista::class)
            ->assertSee(e(route('inmuebles.fichas-propietarios')).'"', false)
            ->set('seleccionados', [(string) $a->id])
            ->assertSee(e(route('inmuebles.fichas-propietarios', ['inmuebles' => $a->id])), false);
    }
}

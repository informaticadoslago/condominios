<?php

namespace Tests\Feature\Horarios;

use App\Livewire\Horarios\AvisosDispositivos;
use App\Livewire\Horarios\DiasSesionesFormulario;
use App\Livewire\Horarios\Formulario as HorariosFormulario;
use App\Livewire\Horarios\RejillaFormulario;
use App\Livewire\Modulos\Formulario as ModulosFormulario;
use App\Models\Asignatura;
use App\Models\Horario;
use App\Models\HorarioAvisoDispositivo;
use App\Models\HorarioSesion;
use App\Models\HorarioSesionAviso;
use App\Models\Jornada;
use App\Models\Modulo;
use App\Models\TipoHorario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguridad del módulo de horarios: lo que manda el navegador (ids de horario, de
 * asignatura, de módulo) no sirve para tocar otro horario, y quien pierde el acceso al
 * horario abierto ya no puede seguir guardando desde una pantalla abierta.
 */
class SeguridadHorariosTest extends TestCase
{
    use RefreshDatabase;

    private Horario $propio;
    private Horario $ajeno;
    private User $profe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->propio = Horario::create(['nombre' => 'Propio', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->ajeno = Horario::create(['nombre' => 'Ajeno', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);

        // Leído otra vez, para que traiga los valores por defecto de la tabla (los pide el menú).
        $this->profe = User::factory()->create()->fresh();
        $this->profe->assignRole($this->propio->nombreRol());

        session(['horario_actual_id' => $this->propio->id]);
    }

    /** El snapshot de un componente Livewire en el HTML de una página. */
    private function snapshot(string $html, string $nombre): array
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $coincidencias);

        foreach ($coincidencias[1] as $crudo) {
            $snapshot = json_decode(html_entity_decode($crudo, ENT_QUOTES), true);

            if (($snapshot['memo']['name'] ?? null) === $nombre) {
                return $snapshot;
            }
        }

        $this->fail("No está el componente {$nombre} en la página.");
    }

    /** Una acción de Livewire como la manda el navegador, con el snapshot de la página. */
    private function accion(array $snapshot, string $metodo)
    {
        // En el servidor cada petición empieza de cero; aquí todas comparten proceso, y
        // Livewire no repetiría los middleware de una ruta para la que ya los pasó.
        (fn () => $this->lastMiddlewareRoute = null)->call(app(PersistentMiddleware::class));

        return $this->withHeaders(['X-Livewire' => 'true'])->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => json_encode($snapshot),
                'updates'  => [],
                'calls'    => [['method' => $metodo, 'params' => [], 'metadata' => []]],
            ]],
        ]);
    }

    public function test_quien_pierde_el_acceso_al_horario_no_sigue_desde_una_pantalla_abierta(): void
    {
        $html = $this->actingAs($this->profe)->get(route('asignaturas.index'))->assertOk()->getContent();
        $snapshot = $this->snapshot($html, 'asignaturas.lista');

        $this->accion($snapshot, '$refresh')->assertOk();

        $this->profe->removeRole($this->propio->nombreRol());
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->accion($snapshot, '$refresh')->assertForbidden();
    }

    public function test_dias_y_sesiones_no_toca_otro_horario(): void
    {
        $jornada = Jornada::create(['horario_id' => $this->ajeno->id, 'nombre' => 'Mañana', 'hora_inicio' => '08:00', 'num_sesiones' => 6, 'dias_semana' => [1, 2, 3, 4, 5]]);

        $formulario = Livewire::test(DiasSesionesFormulario::class)->call('abrirModal');

        try {
            $formulario->set('horarioId', $this->ajeno->id);
            $this->fail('El id del horario no debería poder cambiarse desde el navegador.');
        } catch (CannotUpdateLockedPropertyException) {
        }

        // Con el formulario abierto, se cambia de horario en otra pestaña.
        session(['horario_actual_id' => $this->ajeno->id]);
        $formulario->call('guardar')->assertStatus(404);

        $this->assertNotNull($jornada->fresh());
    }

    public function test_el_horario_semanal_no_toca_otro_horario_ni_admite_asignaturas_de_otro(): void
    {
        $propia = Asignatura::create(['horario_id' => $this->propio->id, 'nombre' => 'Propia', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $ajena = Asignatura::create(['horario_id' => $this->ajeno->id, 'nombre' => 'Ajena', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        Jornada::create(['horario_id' => $this->propio->id, 'nombre' => 'Mañana', 'hora_inicio' => '08:00', 'num_sesiones' => 2, 'dias_semana' => [1]]);

        $formulario = Livewire::actingAs($this->profe)->test(RejillaFormulario::class)->call('abrirModal');
        $avisos = Livewire::actingAs($this->profe)->test(RejillaFormulario::class)->call('abrirModal');

        try {
            $formulario->set('horarioId', $this->ajeno->id);
            $this->fail('El id del horario no debería poder cambiarse desde el navegador.');
        } catch (CannotUpdateLockedPropertyException) {
        }

        // Una asignatura de otro horario en un hueco: no se guarda nada.
        $formulario->set('asignaciones.1.1', (string) $ajena->id)
            ->call('guardar')
            ->assertDispatched('toast-error');
        $this->assertSame(0, HorarioSesion::count());

        // Con las del horario, sí.
        $formulario->set('asignaciones.1.1', (string) $propia->id)->call('guardar');
        $this->assertSame($propia->id, HorarioSesion::where('horario_id', $this->propio->id)->sole()->asignatura_id);

        // Con el formulario abierto, se cambia de horario en otra pestaña.
        session(['horario_actual_id' => $this->ajeno->id]);
        $formulario->set('asignaciones.1.1', '')->call('guardar')->assertStatus(404);
        $this->assertSame(1, HorarioSesion::count());

        // Lo mismo con el aviso de una sesión.
        $avisos->set('avisoDia', 1)->set('avisoNumero', 1)->set('avisoInicio', '5')->call('guardarAviso')->assertStatus(404);
        $this->assertSame(0, HorarioSesionAviso::count());
    }

    public function test_los_avisos_no_se_guardan_en_otro_horario(): void
    {
        $avisos = Livewire::actingAs($this->profe)->test(AvisosDispositivos::class);

        try {
            $avisos->set('horarioId', $this->ajeno->id);
            $this->fail('El id del horario no debería poder cambiarse desde el navegador.');
        } catch (CannotUpdateLockedPropertyException) {
        }

        session(['horario_actual_id' => $this->ajeno->id]);
        $avisos->set('todos', false)->call('guardar')->assertStatus(404);

        $this->assertSame(0, HorarioAvisoDispositivo::count());
    }

    public function test_el_formulario_de_horarios_solo_abre_y_guarda_los_accesibles(): void
    {
        Livewire::actingAs($this->profe)->test(HorariosFormulario::class)
            ->call('editar', $this->ajeno->id)
            ->assertSet('itemId', null);

        // El id lo manda el navegador: se cambia el del propio por el del ajeno.
        Livewire::actingAs($this->profe)->test(HorariosFormulario::class)
            ->call('editar', $this->propio->id)
            ->assertSet('itemId', $this->propio->id)
            ->set('itemId', $this->ajeno->id)
            ->set('nombre', 'Cambiado')
            ->call('guardar');

        $this->assertSame('Ajeno', $this->ajeno->fresh()->nombre);

        Livewire::actingAs($this->profe)->test(HorariosFormulario::class)
            ->call('editar', $this->propio->id)
            ->set('nombre', 'Mío')
            ->call('guardar');

        $this->assertSame('Mío', $this->propio->fresh()->nombre);
    }

    public function test_el_formulario_de_modulos_no_guarda_el_de_otro_horario(): void
    {
        $propio = Modulo::create(['horario_id' => $this->propio->id, 'nombre' => 'DAW', 'estado_id' => Modulo::ESTADO_ACTIVO]);
        $ajeno = Modulo::create(['horario_id' => $this->ajeno->id, 'nombre' => 'ASIR', 'estado_id' => Modulo::ESTADO_ACTIVO]);

        Livewire::test(ModulosFormulario::class)
            ->call('editar', $propio->id)
            ->set('itemId', $ajeno->id)
            ->set('nombre', 'Cambiado')
            ->call('guardar');

        $this->assertSame('ASIR', $ajeno->fresh()->nombre);

        Livewire::test(ModulosFormulario::class)
            ->call('editar', $propio->id)
            ->set('nombre', 'DAM')
            ->call('guardar');

        $this->assertSame('DAM', $propio->fresh()->nombre);
    }
}

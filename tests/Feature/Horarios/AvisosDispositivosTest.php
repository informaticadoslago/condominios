<?php

namespace Tests\Feature\Horarios;

use App\Livewire\Horarios\AvisosDispositivos;
use App\Livewire\Profile\NotificacionesPushForm;
use App\Models\Asignatura;
use App\Models\Horario;
use App\Models\HorarioAvisoDispositivo;
use App\Models\HorarioSesion;
use App\Models\HorarioSesionAviso;
use App\Models\TipoHorario;
use App\Models\User;
use App\Notifications\AvisoSesion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** A qué dispositivos van los avisos de cada horario, y que el envío lo respeta. */
class AvisosDispositivosTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private Horario $horario;

    private int $iphone;

    private int $mac;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->usuario = User::factory()->create();
        $this->usuario->notificaciones_push = true;
        $this->usuario->save();

        $this->iphone = $this->dispositivo('iphone');
        $this->mac = $this->dispositivo('mac');
        $this->horario = $this->horarioConCampana('Con campana');

        $this->actingAs($this->usuario);
        session(['horario_actual_id' => $this->horario->id]);

        // Lunes a la hora de la campana.
        $this->travelTo(Carbon::parse('2026-12-14 09:55:20'));
    }

    private function dispositivo(string $nombre): int
    {
        return $this->usuario->updatePushSubscription('https://push.example/'.$nombre, 'clave', 'auth', 'aes128gcm')->id;
    }

    /** Un horario al que entra el usuario, con su campana el lunes a las 9:55. */
    private function horarioConCampana(string $nombre): Horario
    {
        $horario = Horario::create(['nombre' => $nombre, 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->usuario->assignRole($horario->nombreRol());

        $asignatura = Asignatura::create(['horario_id' => $horario->id, 'nombre' => 'Matemáticas', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $sesion = HorarioSesion::create(['horario_id' => $horario->id, 'dia_semana' => 1, 'sesion_numero' => 1, 'asignatura_id' => $asignatura->id]);

        HorarioSesionAviso::create([
            'user_id' => $this->usuario->id,
            'horario_id' => $horario->id,
            'horario_sesion_id' => $sesion->id,
            'momento' => HorarioSesionAviso::MOMENTO_INICIO,
            'minutos_antes' => 5,
            'dia_semana' => 1,
            'hora_aviso' => '09:55:00',
        ]);

        return $horario;
    }

    /** Lanza el envío y devuelve [horario_id => ids de los dispositivos a los que ha ido]. */
    private function enviar(): array
    {
        $this->artisan('condominios:horarios-avisos')->assertSuccessful();

        return Notification::sent($this->usuario, AvisoSesion::class)
            ->mapWithKeys(fn (AvisoSesion $aviso) => [
                $aviso->aviso->horario_id => $this->usuario->fresh()->routeNotificationForWebPush($aviso)->pluck('id')->sort()->values()->all(),
            ])->all();
    }

    public function test_sin_elegir_nada_va_a_todos_los_dispositivos(): void
    {
        $this->assertSame([$this->horario->id => [$this->iphone, $this->mac]], $this->enviar());
    }

    public function test_todos_los_marca_todos_y_al_quitarlo_quedan_todos_sin_marcar(): void
    {
        $todos = [(string) $this->iphone, (string) $this->mac];

        Livewire::test(AvisosDispositivos::class)
            ->call('abrirModal')
            ->assertSet('todos', true)
            ->assertSet('marcados', $todos)
            ->set('todos', false)
            ->assertSet('marcados', [])
            ->set('todos', true)
            ->assertSet('marcados', $todos);
    }

    public function test_sin_ninguno_marcado_se_guarda_no_avisa_y_conserva_las_campanas(): void
    {
        Livewire::test(AvisosDispositivos::class)
            ->call('abrirModal')
            ->set('todos', false)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('abrir', false)
            ->call('abrirModal')
            ->assertSet('todos', false)
            ->assertSet('marcados', []);

        $this->assertSame([], $this->enviar());
        $this->assertSame(1, HorarioSesionAviso::where('horario_id', $this->horario->id)->count());
    }

    public function test_callar_un_horario_no_calla_los_demas(): void
    {
        $otro = $this->horarioConCampana('Otro');

        Livewire::test(AvisosDispositivos::class)->call('abrirModal')->set('todos', false)->call('guardar');

        $this->assertSame([$otro->id => [$this->iphone, $this->mac]], $this->enviar());
    }

    public function test_con_uno_marcado_va_solo_a_ese(): void
    {
        Livewire::test(AvisosDispositivos::class)
            ->call('abrirModal')
            ->set('todos', false)
            ->set('marcados', [(string) $this->iphone])
            ->call('guardar')
            ->call('abrirModal')
            ->assertSet('todos', false)
            ->assertSet('marcados', [(string) $this->iphone]);

        $this->assertSame([$this->horario->id => [$this->iphone]], $this->enviar());
    }

    public function test_quitar_del_perfil_el_unico_marcado_no_pasa_los_avisos_a_los_demas(): void
    {
        Livewire::test(AvisosDispositivos::class)
            ->call('abrirModal')
            ->set('todos', false)
            ->set('marcados', [(string) $this->iphone])
            ->call('guardar');

        Livewire::test(NotificacionesPushForm::class)->call('quitar', $this->iphone);

        Livewire::test(AvisosDispositivos::class)
            ->call('abrirModal')
            ->assertSet('todos', false)
            ->assertSet('marcados', []);

        $this->assertSame([], $this->enviar());
    }

    public function test_se_puede_volver_a_todos(): void
    {
        Livewire::test(AvisosDispositivos::class)
            ->call('abrirModal')
            ->set('todos', false)
            ->call('guardar')
            ->call('abrirModal')
            ->set('todos', true)
            ->call('guardar');

        $this->assertSame(0, HorarioAvisoDispositivo::count());
        $this->assertSame([$this->horario->id => [$this->iphone, $this->mac]], $this->enviar());
    }
}

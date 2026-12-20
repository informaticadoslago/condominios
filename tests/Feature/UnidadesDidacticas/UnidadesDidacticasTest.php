<?php

namespace Tests\Feature\UnidadesDidacticas;

use App\Livewire\Agenda\Semana;
use App\Livewire\Asignaturas\Formulario as AsignaturasFormulario;
use App\Livewire\Asignaturas\Lista as AsignaturasLista;
use App\Livewire\UnidadesDidacticas\Pestanas;
use App\Models\Asignatura;
use App\Models\Horario;
use App\Models\HorarioSesion;
use App\Models\TipoHorario;
use App\Models\UnidadDidactica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UnidadesDidacticasTest extends TestCase
{
    use RefreshDatabase;

    private Horario $horario;
    private Asignatura $mates;

    protected function setUp(): void
    {
        parent::setUp();

        // Lunes 21/12/2026.
        $this->travelTo('2026-12-21 10:00:00');

        $this->horario = Horario::create(['nombre' => 'Profesor', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->mates = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Matemáticas', 'estado_id' => Asignatura::ESTADO_ACTIVO]);

        session(['horario_actual_id' => $this->horario->id]);
    }

    private function numeros(Asignatura $asignatura): array
    {
        return UnidadDidactica::where('asignatura_id', $asignatura->id)->orderBy('numero')->pluck('numero')->all();
    }

    private function ponerUnidades(Asignatura $asignatura, $total)
    {
        return Livewire::test(AsignaturasFormulario::class)
            ->call('editar', $asignatura->id)
            ->set('unidades', $total)
            ->call('guardar');
    }

    public function test_el_campo_y_la_pantalla_solo_en_horarios_de_profesor(): void
    {
        Livewire::test(AsignaturasFormulario::class)->call('crear')->assertSeeHtml('id="a-unidades"');
        Livewire::test(AsignaturasLista::class)->assertSeeHtml('btn-unidades-asignatura-'.$this->mates->id);
        Livewire::test(Pestanas::class, ['asignatura' => $this->mates])->assertOk();

        $this->horario->update(['tipo_horario_id' => TipoHorario::ALUMNO]);

        Livewire::test(AsignaturasFormulario::class)->call('crear')->assertDontSeeHtml('id="a-unidades"');
        Livewire::test(AsignaturasLista::class)->assertDontSeeHtml('btn-unidades-asignatura-'.$this->mates->id);
        Livewire::test(Pestanas::class, ['asignatura' => $this->mates->fresh()])->assertStatus(404);

        // En un horario de alumno el número no se tiene en cuenta.
        $this->ponerUnidades($this->mates, 3)->assertHasNoErrors();
        $this->assertSame([], $this->numeros($this->mates));
    }

    public function test_la_asignatura_de_otro_horario_da_404(): void
    {
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $ajena = Asignatura::create(['horario_id' => $otro->id, 'nombre' => 'Física', 'estado_id' => Asignatura::ESTADO_ACTIVO]);

        Livewire::test(Pestanas::class, ['asignatura' => $ajena])->assertStatus(404);
    }

    public function test_no_se_guarda_la_asignatura_de_otro_horario(): void
    {
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $ajena = Asignatura::create(['horario_id' => $otro->id, 'nombre' => 'Física', 'estado_id' => Asignatura::ESTADO_ACTIVO]);

        // El id lo manda el navegador: se cambia el de la asignatura abierta por el de otra.
        Livewire::test(AsignaturasFormulario::class)
            ->call('editar', $this->mates->id)
            ->set('itemId', $ajena->id)
            ->set('nombre', 'Cambiada')
            ->set('unidades', 3)
            ->call('guardar');

        $this->assertSame('Física', $ajena->fresh()->nombre);
        $this->assertSame([], $this->numeros($ajena));
    }

    public function test_si_cambia_el_horario_abierto_las_pestanas_dejan_de_verse(): void
    {
        $this->ponerUnidades($this->mates, 1);
        $ud1 = UnidadDidactica::where('asignatura_id', $this->mates->id)->sole();
        $pantalla = Livewire::test(Pestanas::class, ['asignatura' => $this->mates]);
        $otraPantalla = Livewire::test(Pestanas::class, ['asignatura' => $this->mates]);

        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        session(['horario_actual_id' => $otro->id]);

        $pantalla->call('$refresh')->assertStatus(404);
        $otraPantalla->set("contenido.{$ud1->id}", 'nada')->assertStatus(404);
        $this->assertNull($ud1->fresh()->contenido);
    }

    public function test_el_numero_de_la_asignatura_crea_y_quita_las_ud(): void
    {
        Livewire::test(AsignaturasFormulario::class)
            ->call('crear')
            ->set('nombre', 'Física')
            ->set('unidades', 3)
            ->call('guardar')
            ->assertHasNoErrors();

        $fisica = Asignatura::where('nombre', 'Física')->sole();
        $this->assertSame([1, 2, 3], $this->numeros($fisica));

        Livewire::test(AsignaturasFormulario::class)->call('editar', $fisica->id)->assertSet('unidades', '3');

        $this->ponerUnidades($fisica, 5)->assertHasNoErrors();
        $this->assertSame([1, 2, 3, 4, 5], $this->numeros($fisica));

        $this->ponerUnidades($fisica, 2)->assertHasNoErrors();
        $this->assertSame([1, 2], $this->numeros($fisica));

        $this->ponerUnidades($fisica, '')->assertHasNoErrors();
        $this->assertSame([], $this->numeros($fisica));

        $this->ponerUnidades($fisica, 31)->assertHasErrors('unidades');
        $this->ponerUnidades($fisica, 'dos')->assertHasErrors('unidades');
    }

    public function test_no_se_quita_una_ud_con_algo_escrito_o_marcada_en_la_agenda(): void
    {
        $this->ponerUnidades($this->mates, 4);
        $ud3 = UnidadDidactica::where('asignatura_id', $this->mates->id)->where('numero', 3)->sole();
        $ud4 = UnidadDidactica::where('asignatura_id', $this->mates->id)->where('numero', 4)->sole();

        $ud4->update(['peso' => 20]);

        $this->ponerUnidades($this->mates, 3)->assertHasErrors('unidades')->assertSee('la UD4 tiene algo escrito');
        $this->assertSame([1, 2, 3, 4], $this->numeros($this->mates));

        $ud4->update(['peso' => null]);
        $this->ponerUnidades($this->mates, 3)->assertHasNoErrors();
        $this->assertSame([1, 2, 3], $this->numeros($this->mates));

        // La UD3, marcada en un día de la agenda.
        HorarioSesion::create(['horario_id' => $this->horario->id, 'dia_semana' => 1, 'sesion_numero' => 1, 'asignatura_id' => $this->mates->id]);
        Livewire::test(Semana::class, ['asignatura' => $this->mates])->set('unidad.2026-12-21', (string) $ud3->id);

        $this->ponerUnidades($this->mates, 2)->assertHasErrors('unidades')->assertSee('la UD3 tiene algo escrito');
        $this->assertSame([1, 2, 3], $this->numeros($this->mates));
    }

    public function test_cada_pestana_guarda_contenido_sesiones_y_peso(): void
    {
        $this->ponerUnidades($this->mates, 2);
        [$ud1, $ud2] = UnidadDidactica::where('asignatura_id', $this->mates->id)->orderBy('numero')->get()->all();

        Livewire::test(Pestanas::class, ['asignatura' => $this->mates])
            ->assertSeeHtml('id="pestana-ud-1"')
            ->assertSeeHtml('id="pestana-ud-2"')
            ->set("contenido.{$ud1->id}", "  Capítulo 1.1\nCapítulo 1.2  ")
            ->set("sesiones.{$ud1->id}", ' 8 ')
            ->set("peso.{$ud1->id}", '12,5')
            ->assertSet("peso.{$ud1->id}", '12,5')
            ->set("sesiones.{$ud2->id}", 'ocho')
            ->assertHasErrors("sesiones.{$ud2->id}")
            ->set("peso.{$ud2->id}", '150')
            ->assertHasErrors("peso.{$ud2->id}");

        $ud1->refresh();
        $this->assertSame("Capítulo 1.1\nCapítulo 1.2", $ud1->contenido);
        $this->assertSame(8, $ud1->sesiones);
        $this->assertSame(12.5, $ud1->peso);
        $this->assertNull($ud2->fresh()->sesiones);
        $this->assertNull($ud2->fresh()->peso);

        // Al volver a entrar salen los valores guardados; vaciar un cuadro lo deja sin valor.
        Livewire::test(Pestanas::class, ['asignatura' => $this->mates])
            ->assertSet("contenido.{$ud1->id}", "Capítulo 1.1\nCapítulo 1.2")
            ->assertSet("sesiones.{$ud1->id}", '8')
            ->assertSet("peso.{$ud1->id}", '12,5')
            ->set("sesiones.{$ud1->id}", '');

        $this->assertNull($ud1->fresh()->sesiones);

        // La UD de otra asignatura no se toca desde esta pantalla.
        $otra = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Lengua', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $ajena = UnidadDidactica::create(['asignatura_id' => $otra->id, 'numero' => 1]);

        Livewire::test(Pestanas::class, ['asignatura' => $this->mates])->set("contenido.{$ajena->id}", 'intruso');

        $this->assertNull($ajena->fresh()->contenido);
    }

    public function test_cada_pestana_dice_las_sesiones_impartidas_segun_la_agenda(): void
    {
        $this->ponerUnidades($this->mates, 2);
        [$ud1, $ud2] = UnidadDidactica::where('asignatura_id', $this->mates->id)->orderBy('numero')->get()->all();

        // Lunes dos sesiones y miércoles una.
        foreach ([[1, 1], [1, 2], [3, 3]] as [$dia, $numero]) {
            HorarioSesion::create(['horario_id' => $this->horario->id, 'dia_semana' => $dia, 'sesion_numero' => $numero, 'asignatura_id' => $this->mates->id]);
        }

        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('realizado.2026-12-21', 'UD1')
            ->set('unidad.2026-12-23', (string) $ud2->id)
            ->set('realizado.2026-12-23', 'UD2');

        $html = Livewire::test(Pestanas::class, ['asignatura' => $this->mates])->html();

        $this->assertMatchesRegularExpression('#id="impartidas-ud-1">\s*<span[^>]*>Sesiones impartidas</span>\s*<span[^>]*>2</span>#', $html);
        $this->assertMatchesRegularExpression('#id="impartidas-ud-2">\s*<span[^>]*>Sesiones impartidas</span>\s*<span[^>]*>1</span>#', $html);
    }
}

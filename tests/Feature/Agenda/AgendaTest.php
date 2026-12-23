<?php

namespace Tests\Feature\Agenda;

use App\Livewire\Agenda\Semana;
use App\Livewire\Asignaturas\Lista as AsignaturasLista;
use App\Models\AgendaDia;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\DiaNoLectivo;
use App\Models\Horario;
use App\Models\HorarioSesion;
use App\Models\TipoHorario;
use App\Models\UnidadDidactica;
use App\Services\Horarios\HorarioEliminador;
use App\Services\Horarios\HorarioExportador;
use App\Services\Horarios\ImportadorZipHorario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AgendaTest extends TestCase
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

        // Lunes dos sesiones seguidas, miércoles una y viernes dos.
        foreach ([[1, 1], [1, 2], [3, 3], [5, 1], [5, 2]] as [$dia, $numero]) {
            $this->sesion($dia, $numero);
        }

        session(['horario_actual_id' => $this->horario->id]);
    }

    private function sesion(int $dia, int $numero): HorarioSesion
    {
        return HorarioSesion::create([
            'horario_id'    => $this->horario->id,
            'dia_semana'    => $dia,
            'sesion_numero' => $numero,
            'asignatura_id' => $this->mates->id,
        ]);
    }

    private function dia(string $fecha): ?AgendaDia
    {
        return AgendaDia::where('asignatura_id', $this->mates->id)->whereDate('fecha', $fecha)->first();
    }

    public function test_el_boton_y_la_pantalla_solo_en_horarios_de_profesor(): void
    {
        Livewire::test(AsignaturasLista::class)->assertSeeHtml('btn-agenda-asignatura-'.$this->mates->id);
        Livewire::test(Semana::class, ['asignatura' => $this->mates])->assertOk();

        $this->horario->update(['tipo_horario_id' => TipoHorario::ALUMNO]);

        Livewire::test(AsignaturasLista::class)->assertDontSeeHtml('btn-agenda-asignatura-'.$this->mates->id);
        Livewire::test(Semana::class, ['asignatura' => $this->mates->fresh()])->assertStatus(404);
    }

    public function test_la_asignatura_de_otro_horario_da_404(): void
    {
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $ajena = Asignatura::create(['horario_id' => $otro->id, 'nombre' => 'Física', 'estado_id' => Asignatura::ESTADO_ACTIVO]);

        Livewire::test(Semana::class, ['asignatura' => $ajena])->assertStatus(404);
    }

    public function test_salen_los_dias_de_clase_de_la_semana_con_sus_sesiones(): void
    {
        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->assertSee('Semana del 21/12/2026 al 27/12/2026')
            ->assertSeeHtml('id="agenda-dia-2026-12-21"')
            ->assertSeeHtml('id="agenda-dia-2026-12-23"')
            ->assertSeeHtml('id="agenda-dia-2026-12-25"')
            ->assertDontSeeHtml('id="agenda-dia-2026-12-22"')
            ->assertSee('2 sesiones')
            ->assertSee('1 sesión')
            ->call('semanaSiguiente')
            ->assertSee('Semana del 28/12/2026 al 03/01/2027')
            ->assertSeeHtml('id="agenda-dia-2026-12-28"')
            ->assertDontSeeHtml('id="agenda-dia-2026-12-21"')
            ->call('hoy')
            ->assertSeeHtml('id="agenda-dia-2026-12-21"');
    }

    public function test_guarda_al_salir_del_cuadro_y_borra_el_dia_que_se_queda_vacio(): void
    {
        $pantalla = Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('previsto.2026-12-21', '  Teoría hasta 1.6. Ej. 1, 2 y 3  ');

        $dia = $this->dia('2026-12-21');
        $this->assertSame('Teoría hasta 1.6. Ej. 1, 2 y 3', $dia->previsto);
        $this->assertNull($dia->realizado);
        $this->assertSame(2, $dia->sesiones);

        $pantalla->set('realizado.2026-12-21', 'Teoría hasta 1.5. Ej. 1 y 2');
        $this->assertSame('Teoría hasta 1.5. Ej. 1 y 2', $this->dia('2026-12-21')->realizado);

        // Al volver a la semana, los cuadros salen con lo guardado.
        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->assertSet('previsto.2026-12-21', 'Teoría hasta 1.6. Ej. 1, 2 y 3')
            ->assertSet('realizado.2026-12-21', 'Teoría hasta 1.5. Ej. 1 y 2');

        $pantalla->set('previsto.2026-12-21', ' ')->set('realizado.2026-12-21', '');
        $this->assertNull($this->dia('2026-12-21'));
    }

    public function test_solo_se_guardan_los_dias_de_clase_de_la_semana_que_se_ve(): void
    {
        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('previsto.2026-12-22', 'martes, sin clase')
            ->set('previsto.2026-12-28', 'otra semana')
            ->set('previsto.basura', 'nada');

        $this->assertSame(0, AgendaDia::count());
    }

    public function test_un_texto_demasiado_largo_no_se_guarda(): void
    {
        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('previsto.2026-12-21', str_repeat('a', AgendaDia::MAXIMO_TEXTO + 1))
            ->assertHasErrors('previsto.2026-12-21');

        $this->assertSame(0, AgendaDia::count());
    }

    public function test_lo_apuntado_no_cambia_si_cambia_el_horario_semanal(): void
    {
        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('previsto.2026-12-21', 'lunes')
            ->set('realizado.2026-12-23', 'miércoles');

        // El lunes pasa a una sesión y el miércoles deja de tener clase.
        HorarioSesion::where('dia_semana', 1)->where('sesion_numero', 2)->delete();
        HorarioSesion::where('dia_semana', 3)->delete();

        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->assertSeeHtml('id="agenda-dia-2026-12-23"')
            ->set('realizado.2026-12-21', 'hecho');

        $this->assertSame(2, $this->dia('2026-12-21')->sesiones);
        $this->assertSame(1, $this->dia('2026-12-23')->sesiones);

        // La semana siguiente ya sale con el horario nuevo: sin miércoles y el lunes con una.
        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->call('semanaSiguiente')
            ->assertDontSeeHtml('id="agenda-dia-2026-12-30"')
            ->set('previsto.2026-12-28', 'lunes');

        $this->assertSame(1, $this->dia('2026-12-28')->sesiones);
    }

    /** @return array<int, UnidadDidactica> [número => UD] */
    private function unidades(int $total): array
    {
        $unidades = [];

        for ($numero = 1; $numero <= $total; $numero++) {
            $unidades[$numero] = UnidadDidactica::create(['asignatura_id' => $this->mates->id, 'numero' => $numero]);
        }

        return $unidades;
    }

    public function test_sin_ud_en_la_asignatura_no_hay_columna_de_ud(): void
    {
        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->assertDontSeeHtml('id="unidad-2026-12-21"')
            ->assertSee('Para marcar la UD de cada día');
    }

    public function test_cada_dia_hereda_la_ud_del_anterior_y_la_nueva_pasa_a_los_siguientes(): void
    {
        [1 => $ud1, 2 => $ud2, 3 => $ud3] = $this->unidades(3);

        $pantalla = Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->assertSeeHtml('id="unidad-2026-12-21"')
            ->assertSet('unidad.2026-12-21', (string) $ud1->id)
            ->assertSet('unidad.2026-12-23', (string) $ud1->id)
            ->assertSet('unidad.2026-12-25', (string) $ud1->id);

        // El miércoles pasa a la UD2: se guarda ese día, y el viernes la hereda.
        $pantalla->set('unidad.2026-12-23', (string) $ud2->id)
            ->assertSet('unidad.2026-12-21', (string) $ud1->id)
            ->assertSet('unidad.2026-12-25', (string) $ud2->id);

        $this->assertSame($ud2->id, $this->dia('2026-12-23')->unidad_didactica_id);
        $this->assertNull($this->dia('2026-12-25'));

        // La semana siguiente empieza con la UD2.
        $pantalla->call('semanaSiguiente')->assertSet('unidad.2026-12-28', (string) $ud2->id);

        // Volver a poner la que hereda le quita la UD propia (y el día, vacío, se borra).
        $pantalla->call('hoy')
            ->set('unidad.2026-12-23', (string) $ud1->id)
            ->assertSet('unidad.2026-12-25', (string) $ud1->id);

        $this->assertNull($this->dia('2026-12-23'));

        // Una UD de otra asignatura no se acepta.
        $otra = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Lengua', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $ajena = UnidadDidactica::create(['asignatura_id' => $otra->id, 'numero' => 1]);

        $pantalla->set('unidad.2026-12-21', (string) $ajena->id)
            ->assertSet('unidad.2026-12-21', (string) $ud1->id);

        $this->assertSame(0, AgendaDia::count());
        $this->assertNotNull($ud3);
    }

    public function test_un_dia_con_ud_propia_no_se_borra_al_vaciar_los_textos(): void
    {
        [1 => $ud1, 2 => $ud2] = $this->unidades(2);

        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('realizado.2026-12-23', 'algo')
            ->set('unidad.2026-12-23', (string) $ud2->id)
            ->set('realizado.2026-12-23', '');

        $dia = $this->dia('2026-12-23');
        $this->assertNotNull($dia);
        $this->assertSame($ud2->id, $dia->unidad_didactica_id);
        $this->assertNull($dia->realizado);
        $this->assertNotNull($ud1);
    }

    public function test_cada_ud_suma_las_sesiones_de_los_dias_con_realizado(): void
    {
        [1 => $ud1, 2 => $ud2] = $this->unidades(2);
        $ud1->update(['sesiones' => 8]);

        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            // Lunes, 2 sesiones de la UD1.
            ->set('realizado.2026-12-21', 'Teoría 1.1 a 1.4')
            // Miércoles, 1 sesión: pasa a la UD2.
            ->set('unidad.2026-12-23', (string) $ud2->id)
            ->set('realizado.2026-12-23', 'Introducción UD2')
            // Viernes, solo previsto: no cuenta.
            ->set('previsto.2026-12-25', 'UD2 capítulo 1')
            ->assertSeeHtml('UD1:</span> 8 sesiones previstas · 2 impartidas')
            ->assertSeeHtml('UD2:</span> sin sesiones previstas · 1 impartida');
    }

    public function test_el_zip_y_el_borrado_del_horario_llevan_la_agenda_y_las_ud(): void
    {
        Storage::fake('coms');
        Storage::fake('local');

        [1 => $ud1, 2 => $ud2] = $this->unidades(2);
        $ud2->update(['contenido' => 'Capítulo 2', 'sesiones' => 6, 'peso' => 12.5]);

        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('previsto.2026-12-21', 'Teoría hasta 1.6')
            ->set('realizado.2026-12-21', 'Teoría hasta 1.5')
            ->set('unidad.2026-12-23', (string) $ud2->id);

        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));

        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = Horario::where('id', '!=', $this->horario->id)->firstOrFail();
        $asignatura = Asignatura::where('horario_id', $copia->id)->sole();

        $unidades = UnidadDidactica::where('asignatura_id', $asignatura->id)->orderBy('numero')->get();
        $this->assertSame([1, 2], $unidades->pluck('numero')->all());
        $this->assertSame('Capítulo 2', $unidades[1]->contenido);
        $this->assertSame(6, $unidades[1]->sesiones);
        $this->assertSame(12.5, $unidades[1]->peso);

        $dias = AgendaDia::where('asignatura_id', $asignatura->id)->orderBy('fecha')->get();
        $this->assertSame(['2026-12-21', '2026-12-23'], $dias->map(fn ($dia) => $dia->fecha->format('Y-m-d'))->all());
        $this->assertSame(2, $dias[0]->sesiones);
        $this->assertSame('Teoría hasta 1.6', $dias[0]->previsto);
        $this->assertSame('Teoría hasta 1.5', $dias[0]->realizado);
        $this->assertNull($dias[0]->unidad_didactica_id);
        // La UD del miércoles es la UD2 de la copia, no la del original.
        $this->assertSame($unidades[1]->id, $dias[1]->unidad_didactica_id);

        app(HorarioEliminador::class)->eliminar($this->horario);

        $this->assertNull($this->dia('2026-12-21'));
        $this->assertSame(0, UnidadDidactica::where('asignatura_id', $this->mates->id)->count());
        $this->assertSame(2, AgendaDia::count());
        $this->assertSame(2, UnidadDidactica::count());
        $this->assertNotNull($ud1);
    }

    /** Un curso que abarca todas las semanas de los tests, con esos periodos no lectivos. */
    private function noLectivos(array $periodos, string $inicioCurso = '2026-09-15', string $finCurso = '2027-06-22', ?Horario $horario = null): Curso
    {
        $curso = Curso::create([
            'horario_id'   => ($horario ?? $this->horario)->id,
            'nombre'       => 'Curso '.$inicioCurso,
            'fecha_inicio' => $inicioCurso,
            'fecha_fin'    => $finCurso,
            'estado_id'    => Curso::ESTADO_ACTIVO,
        ]);

        foreach ($periodos as [$desde, $hasta, $descripcion]) {
            DiaNoLectivo::create(['curso_id' => $curso->id, 'fecha_inicio' => $desde, 'fecha_fin' => $hasta, 'descripcion' => $descripcion]);
        }

        return $curso;
    }

    /** El atributo class del elemento con ese id, leyendo el HTML como el navegador. */
    private function clases(string $html, string $id): string
    {
        $documento = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');

        return (string) $documento->getElementById($id)?->getAttribute('class');
    }

    /** El texto del elemento con ese id, con los espacios juntados. */
    private function texto(string $html, string $id): string
    {
        $documento = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', (string) $documento->getElementById($id)?->textContent));
    }

    public function test_la_cabecera_cuenta_las_sesiones_lectivas_de_la_semana_y_las_que_quedan(): void
    {
        // Lunes 21: la semana tiene 5 (lunes 2, miércoles 1, viernes 2) y, con hoy incluido, quedan 5.
        $html = Livewire::test(Semana::class, ['asignatura' => $this->mates])->html();
        $this->assertSame('5 sesiones', $this->texto($html, 'agenda-sesiones-semana'));
        $this->assertSame('quedan 5', $this->texto($html, 'agenda-sesiones-quedan'));

        // El viernes 25 no es lectivo: la semana pasa a 3.
        $this->noLectivos([['2026-12-25', '2026-12-25', 'Navidad']]);
        $html = Livewire::test(Semana::class, ['asignatura' => $this->mates])->html();
        $this->assertSame('3 sesiones', $this->texto($html, 'agenda-sesiones-semana'));
        $this->assertSame('quedan 3', $this->texto($html, 'agenda-sesiones-quedan'));

        // El miércoles 23 queda solo el miércoles (el viernes no cuenta); el jueves ya ninguna.
        $this->travelTo('2026-12-23 18:00:00');
        $this->assertSame('queda 1', $this->texto(Livewire::test(Semana::class, ['asignatura' => $this->mates])->html(), 'agenda-sesiones-quedan'));
        $this->travelTo('2026-12-24 08:00:00');
        $pantalla = Livewire::test(Semana::class, ['asignatura' => $this->mates]);
        $this->assertSame('quedan 0', $this->texto($pantalla->html(), 'agenda-sesiones-quedan'));

        // Se cuenta lo que hay entre las dos fechas: en una semana pasada no queda nada y en
        // una futura quedan todas las suyas.
        $pantalla->call('semanaAnterior');
        $this->assertSame('5 sesiones', $this->texto($pantalla->html(), 'agenda-sesiones-semana'));
        $this->assertSame('quedan 0', $this->texto($pantalla->html(), 'agenda-sesiones-quedan'));
        $pantalla->call('semanaSiguiente')->call('semanaSiguiente');
        $this->assertSame('5 sesiones', $this->texto($pantalla->html(), 'agenda-sesiones-semana'));
        $this->assertSame('quedan 5', $this->texto($pantalla->html(), 'agenda-sesiones-quedan'));
    }

    public function test_un_dia_no_lectivo_sale_en_gris_y_se_apunta_igual(): void
    {
        [1 => $ud1, 2 => $ud2] = $this->unidades(2);
        $this->noLectivos([['2026-12-23', '2026-12-23', 'Fiesta local']]);

        $pantalla = Livewire::test(Semana::class, ['asignatura' => $this->mates]);
        $html = $pantalla->html();

        $this->assertStringContainsString('bg-gray-100', $this->clases($html, 'agenda-dia-2026-12-23'));
        $this->assertSame('No lectivo: Fiesta local', $this->texto($html, 'agenda-no-lectivo-2026-12-23'));
        // Los demás días, no: el lunes (hoy) sigue marcado como hoy y el viernes, sin fondo.
        $this->assertStringNotContainsString('bg-gray-100', $this->clases($html, 'agenda-dia-2026-12-21'));
        $this->assertStringContainsString('bg-indigo-50', $this->clases($html, 'agenda-dia-2026-12-21'));
        $this->assertStringNotContainsString('bg-gray-100', $this->clases($html, 'agenda-dia-2026-12-25'));
        $this->assertSame('', $this->texto($html, 'agenda-no-lectivo-2026-12-25'));

        // Tiene sus cuadros y lo que se escribe se guarda, también la UD, que pasa a los siguientes.
        $this->assertNotSame('', $this->clases($html, 'previsto-2026-12-23'));
        $this->assertNotSame('', $this->clases($html, 'unidad-2026-12-23'));
        $pantalla->set('previsto.2026-12-23', 'Excursión')
            ->set('unidad.2026-12-23', (string) $ud2->id)
            ->assertSet('unidad.2026-12-25', (string) $ud2->id);

        $this->assertSame('Excursión', $this->dia('2026-12-23')->previsto);
        $this->assertSame($ud2->id, $this->dia('2026-12-23')->unidad_didactica_id);
        $this->assertNotNull($ud1);
    }

    public function test_un_dia_no_lectivo_no_suma_a_las_impartidas(): void
    {
        [1 => $ud1] = $this->unidades(1);
        $ud1->update(['sesiones' => 8]);
        $this->noLectivos([['2026-12-23', '2026-12-23', 'Fiesta local']]);

        Livewire::test(Semana::class, ['asignatura' => $this->mates])
            ->set('realizado.2026-12-21', 'Teoría 1.1 a 1.4')
            ->set('realizado.2026-12-23', 'Repaso en la excursión')
            ->set('realizado.2026-12-25', 'Ejercicios')
            ->assertSeeHtml('UD1:</span> 8 sesiones previstas · 4 impartidas');
    }

    public function test_de_cada_periodo_solo_cuenta_lo_que_cae_dentro_de_su_curso_y_de_su_horario(): void
    {
        // Un periodo importado que se sale del curso: del 23 al 26, con el curso acabando el 24.
        $this->noLectivos([['2026-12-23', '2026-12-26', 'Medio fuera']], '2026-09-15', '2026-12-24');
        // Y uno de otro horario, el lunes.
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->noLectivos([['2026-12-21', '2026-12-21', 'De otro']], '2026-09-15', '2027-06-22', $otro);

        $html = Livewire::test(Semana::class, ['asignatura' => $this->mates])->html();

        $this->assertSame('No lectivo: Medio fuera', $this->texto($html, 'agenda-no-lectivo-2026-12-23'));
        $this->assertSame('', $this->texto($html, 'agenda-no-lectivo-2026-12-25'));
        $this->assertSame('', $this->texto($html, 'agenda-no-lectivo-2026-12-21'));
        $this->assertSame('4 sesiones', $this->texto($html, 'agenda-sesiones-semana'));
    }

    public function test_si_cambia_el_horario_abierto_la_agenda_deja_de_verse(): void
    {
        $pantalla = Livewire::test(Semana::class, ['asignatura' => $this->mates]);

        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        session(['horario_actual_id' => $otro->id]);

        $pantalla->call('semanaSiguiente')->assertStatus(404);
        Livewire::test(Semana::class, ['asignatura' => $this->mates])->assertStatus(404);
    }
}

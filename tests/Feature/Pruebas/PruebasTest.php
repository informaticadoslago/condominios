<?php

namespace Tests\Feature\Pruebas;

use App\Livewire\Evaluaciones\Lista as EvaluacionesLista;
use App\Livewire\Pruebas\Formulario;
use App\Livewire\Pruebas\ImportarNotas;
use App\Livewire\Pruebas\Lista;
use App\Livewire\Pruebas\Notas;
use App\Livewire\Pruebas\NotasEvaluacion;
use App\Livewire\Pruebas\NotasPartes;
use App\Models\Alumno;
use App\Models\Asignatura;
use App\Models\AsignaturaAlumno;
use App\Models\Curso;
use App\Models\Evaluacion;
use App\Models\EvaluacionNota;
use App\Models\Horario;
use App\Models\Prueba;
use App\Models\PruebaNota;
use App\Models\TipoHorario;
use App\Services\Horarios\CuadroEvaluacion;
use App\Services\Horarios\HorarioEliminador;
use App\Services\Horarios\HorarioExportador;
use App\Services\Horarios\ImportadorZipHorario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PruebasTest extends TestCase
{
    use RefreshDatabase;

    private Horario $horario;
    private Asignatura $mates;
    private Curso $curso;
    private Evaluacion $primera;
    private Evaluacion $segunda;
    private AsignaturaAlumno $apunte;

    protected function setUp(): void
    {
        parent::setUp();

        // Hoy cae en el curso y en la primera evaluación.
        $this->travelTo('2026-11-15 10:00:00');

        $this->horario = Horario::create(['nombre' => 'Profesor', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->mates = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Matemáticas', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $this->curso = Curso::create(['horario_id' => $this->horario->id, 'nombre' => '2026/2027', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2027-06-30', 'estado_id' => 1]);
        $this->primera = Evaluacion::create(['curso_id' => $this->curso->id, 'nombre' => '1ª', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2026-12-20', 'estado_id' => 1]);
        $this->segunda = Evaluacion::create(['curso_id' => $this->curso->id, 'nombre' => '2ª', 'fecha_inicio' => '2027-01-08', 'fecha_fin' => '2027-03-20', 'estado_id' => 1]);

        $alumno = Alumno::create(['horario_id' => $this->horario->id, 'nombre' => 'Ana', 'apellido1' => 'García', 'apellido2' => 'López', 'fecha_nacimiento' => '2010-05-04']);
        $this->apunte = AsignaturaAlumno::create(['asignatura_id' => $this->mates->id, 'alumno_id' => $alumno->id, 'grupo' => 'A', 'estado_id' => 1]);

        session(['horario_actual_id' => $this->horario->id]);
    }

    private function prueba(string $nombre, Evaluacion $evaluacion, string $fecha, string $maxima = '30', string $peso = '40')
    {
        return Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $evaluacion->id)
            ->set('nombre', $nombre)
            ->set('fecha', $fecha)
            ->set('puntuacion_maxima', $maxima)
            ->set('peso', $peso)
            ->call('guardar');
    }

    public function test_la_prueba_valida_fecha_peso_y_nombre(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10')->assertHasNoErrors();
        $this->prueba('Tema 1', $this->primera, '2026-10-11')->assertHasErrors(['nombre']);
        $this->prueba('Tema 2', $this->primera, '2027-02-01')->assertHasErrors(['fecha']);
        $this->prueba('Tema 2', $this->primera, '2026-10-11', peso: '101')->assertHasErrors(['peso']);
        $this->prueba('Tema 2', $this->primera, '2026-10-11', maxima: '0')->assertHasErrors(['puntuacion_maxima']);
        // El mismo nombre en otra evaluación sí vale, y la coma decimal también.
        $this->prueba('Tema 1', $this->segunda, '2027-02-01', '7,5', '12,5')->assertHasNoErrors();

        $this->assertSame(2, Prueba::count());
        $this->assertSame(7.5, Prueba::where('evaluacion_id', $this->segunda->id)->first()->puntuacion_maxima);
    }

    public function test_la_lista_arranca_y_se_restablece_con_el_curso_y_la_evaluacion_de_hoy(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $this->prueba('Tema 5', $this->segunda, '2027-02-01');

        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSet('filtros.curso_id', $this->curso->id)
            ->assertSet('filtros.evaluacion_id', $this->primera->id)
            ->assertSee('Tema 1')
            ->assertDontSee('Tema 5')
            ->set('filtros.evaluacion_id', $this->segunda->id)
            ->assertSee('Tema 5')
            ->assertDontSee('Tema 1')
            // Cambiar de curso vacía la evaluación.
            ->set('filtros.curso_id', '')
            ->assertSet('filtros.evaluacion_id', '')
            ->assertSee('Tema 1')
            ->assertSee('Tema 5')
            ->call('borrarFiltro')
            ->assertSet('filtros.evaluacion_id', $this->primera->id);

        // Entre evaluaciones hay curso pero no evaluación; fuera de todo curso, nada.
        $this->travelTo('2026-12-28');
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSet('filtros.curso_id', $this->curso->id)
            ->assertSet('filtros.evaluacion_id', '');

        $this->travelTo('2027-08-03');
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSet('filtros.curso_id', '')
            ->assertSet('filtros.evaluacion_id', '');
    }

    public function test_la_lista_recuerda_el_curso_y_la_evaluacion_de_cada_usuario(): void
    {
        $profe = \App\Models\User::factory()->create();
        $otro  = \App\Models\User::factory()->create();

        $this->actingAs($profe);
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->set('filtros.evaluacion_id', $this->segunda->id);
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSet('filtros.curso_id', $this->curso->id)
            ->assertSet('filtros.evaluacion_id', $this->segunda->id)
            // Borrar filtro vuelve a lo de hoy, y eso es lo que queda guardado.
            ->call('borrarFiltro')
            ->assertSet('filtros.evaluacion_id', $this->primera->id);
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSet('filtros.evaluacion_id', $this->primera->id)
            ->set('filtros.evaluacion_id', $this->segunda->id);

        // Lo de un usuario no es de otro.
        $this->actingAs($otro);
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSet('filtros.evaluacion_id', $this->primera->id);

        // En otro horario, el curso recordado no es suyo: se entra con lo de hoy de ese horario.
        $this->actingAs($profe);
        $otroHorario = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $fisica      = Asignatura::create(['horario_id' => $otroHorario->id, 'nombre' => 'Física', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $suCurso     = Curso::create(['horario_id' => $otroHorario->id, 'nombre' => '2026/2027', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2027-06-30', 'estado_id' => 1]);
        $suPrimera   = Evaluacion::create(['curso_id' => $suCurso->id, 'nombre' => '1ª', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2026-12-20', 'estado_id' => 1]);
        session(['horario_actual_id' => $otroHorario->id]);

        Livewire::test(Lista::class, ['asignatura' => $fisica])
            ->assertSet('filtros.curso_id', $suCurso->id)
            ->assertSet('filtros.evaluacion_id', $suPrimera->id);
    }

    public function test_la_suma_de_pesos_sale_en_rojo_solo_si_pasa_de_100(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10', peso: '60');
        $this->prueba('Tema 2', $this->primera, '2026-10-20', peso: '40');

        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSeeInOrder(['Suma de pesos de la evaluación', '100 %'])
            ->assertDontSeeHtml('text-red-600');

        $this->prueba('Tema 3', $this->primera, '2026-10-30', peso: '10')->assertHasNoErrors();

        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSeeInOrder(['Suma de pesos de la evaluación', '110 %'])
            ->assertSeeHtml('text-red-600');
    }

    public function test_las_notas_se_calculan_sobre_10_y_se_retocan(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $prueba = Prueba::firstOrFail();
        $id = $this->apunte->id;

        $notas = Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba])
            ->assertSee('García López, Ana')
            ->set("notas.{$id}.nota", '20')
            ->assertSet("notas.{$id}.nota10", '6,67');

        $this->assertSame(6.67, PruebaNota::firstOrFail()->nota_sobre_10);

        // Flechas: al entero siguiente y al anterior.
        $notas->call('redondear', $id, 1)->assertSet("notas.{$id}.nota10", '7');
        $notas->call('redondear', $id, -1)->assertSet("notas.{$id}.nota10", '6');

        // A mano, y se queda así.
        $notas->set("notas.{$id}.nota10", '6,5')->assertHasNoErrors();
        $this->assertSame(6.5, PruebaNota::firstOrFail()->nota_sobre_10);
        $this->assertSame(20.0, PruebaNota::firstOrFail()->nota);

        // Tocar la nota sobre 30 recalcula la de 10.
        $notas->set("notas.{$id}.nota", '22,5')->assertSet("notas.{$id}.nota10", '7,5');

        // Fuera de rango no se guarda.
        $notas->set("notas.{$id}.nota", '31')->assertHasErrors(["notas.{$id}.nota"]);
        $notas->set("notas.{$id}.nota10", '11')->assertHasErrors(["notas.{$id}.nota10"]);
        $this->assertSame(22.5, PruebaNota::firstOrFail()->nota);
        $this->assertSame(7.5, PruebaNota::firstOrFail()->nota_sobre_10);

        // Vaciar la nota la quita.
        $notas->set("notas.{$id}.nota", '')->assertSet("notas.{$id}.nota10", '');
        $this->assertSame(0, PruebaNota::count());
    }

    public function test_cambiar_la_puntuacion_maxima_recalcula_las_notas(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $prueba = Prueba::firstOrFail();
        PruebaNota::create(['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $this->apunte->id, 'nota' => 20, 'nota_sobre_10' => 7]);
        $bea = $this->alumno('Bea', 'Álvarez');
        PruebaNota::create(['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $bea->id, 'nota' => 12, 'nota_sobre_10' => 4]);

        // Una nota más alta que la nueva puntuación no bloquea: se enseña, y si se acepta se borra.
        $formulario = Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $prueba->id)
            ->assertSet('tieneNotas', true)
            ->assertSee('se pierden las retocadas a mano')
            ->set('puntuacion_maxima', '15')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('abrir', true)
            ->assertSee('García López, Ana (nota 20)')
            ->assertDontSee('Álvarez Ruiz, Bea')
            ->assertSee('Aceptar y borrar la nota');
        $this->assertSame(30.0, $prueba->fresh()->puntuacion_maxima);
        $this->assertSame(2, PruebaNota::count());

        // Tocar el formulario quita el aviso: hay que volver a guardar para verlo.
        $formulario->set('puntuacion_maxima', '10')->assertSet('notasQueNoCaben', [])
            ->call('guardar', true)
            ->assertSee('Aceptar y borrar 2 notas');
        $this->assertSame(2, PruebaNota::count());

        $formulario->set('puntuacion_maxima', '15')->call('guardar')->call('guardar', true)->assertSet('abrir', false);
        $this->assertSame(15.0, $prueba->fresh()->puntuacion_maxima);
        $this->assertSame([$bea->id], PruebaNota::pluck('asignatura_alumno_id')->all());
        $this->assertSame(8.0, PruebaNota::sole()->nota_sobre_10);

        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $prueba->id)
            ->set('puntuacion_maxima', '40')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(3.0, PruebaNota::firstOrFail()->nota_sobre_10);
    }

    public function test_lo_que_tiene_notas_o_pruebas_no_se_borra(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $prueba = Prueba::firstOrFail();
        PruebaNota::create(['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $this->apunte->id, 'nota' => 20, 'nota_sobre_10' => 6.67]);

        Livewire::test(EvaluacionesLista::class, ['curso' => $this->curso])->call('ejecutarEliminarFisico', $this->primera->id);
        $this->apunte->update(['estado_id' => AsignaturaAlumno::ESTADO_BAJA]);
        Livewire::test(\App\Livewire\Alumnos\Lista::class, ['asignatura' => $this->mates])->call('ejecutarEliminarFisico', $this->apunte->id);

        $this->assertSame(2, Evaluacion::count());
        $this->assertSame(1, AsignaturaAlumno::count());

        // El alumno de baja con nota sigue saliendo en las notas de la prueba.
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba])->assertSee('García López, Ana');

        // La prueba suelta (la UD) se borra aunque tenga notas, y se las lleva.
        Livewire::test(Lista::class, ['asignatura' => $this->mates])->call('ejecutarEliminarFisico', $prueba->id);
        $this->assertSame(0, Prueba::count());
        $this->assertSame(0, PruebaNota::count());
    }

    public function test_el_zip_y_el_borrado_del_horario_llevan_pruebas_y_notas(): void
    {
        Storage::fake('coms');
        Storage::fake('local');

        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        PruebaNota::create(['prueba_id' => Prueba::firstOrFail()->id, 'asignatura_alumno_id' => $this->apunte->id, 'nota' => 20, 'nota_sobre_10' => 7]);

        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = Horario::where('id', '!=', $this->horario->id)->firstOrFail();
        $pruebaCopia = Prueba::whereHas('asignatura', fn ($q) => $q->where('horario_id', $copia->id))->sole();
        $notaCopia = $pruebaCopia->notas()->sole();

        $this->assertSame($copia->id, $pruebaCopia->evaluacion->curso->horario_id);
        $this->assertSame($copia->id, $notaCopia->apunte->alumno->horario_id);
        $this->assertSame(7.0, $notaCopia->nota_sobre_10);

        app(HorarioEliminador::class)->eliminar($this->horario);

        $this->assertSame(1, Prueba::count());
        $this->assertSame(1, PruebaNota::count());
    }

    public function test_las_pruebas_se_ordenan_arrastrando(): void
    {
        $this->prueba('A', $this->primera, '2026-10-10', peso: '10');
        $this->prueba('B', $this->primera, '2026-10-20', peso: '10');
        $this->prueba('C', $this->primera, '2026-10-30', peso: '10');
        $this->prueba('Otra evaluación', $this->segunda, '2027-02-01', peso: '10');
        [$a, $b, $c] = Prueba::where('evaluacion_id', $this->primera->id)->orderBy('orden')->pluck('id')->all();

        $orden = fn () => Prueba::where('asignatura_id', $this->mates->id)->orderBy('orden')->pluck('nombre')->all();
        $this->assertSame(['A', 'B', 'C', 'Otra evaluación'], $orden());

        $lista = Livewire::test(Lista::class, ['asignatura' => $this->mates])->assertSeeInOrder(['A', 'B', 'C']);

        // Queda antes o después de la fila donde se suelta, según la mitad en la que se suelte.
        $lista->call('soltar', $a, $c, 'despues')->assertSeeInOrder(['B', 'C', 'A']);
        $this->assertSame(['B', 'C', 'A', 'Otra evaluación'], $orden());

        $lista->call('soltar', $a, $b, 'antes')->assertSeeInOrder(['A', 'B', 'C']);
        $this->assertSame(['A', 'B', 'C', 'Otra evaluación'], $orden());

        // Con otro orden en pantalla no se arrastra.
        $lista->call('ordenar', 'fecha')->call('soltar', $a, $c, 'despues');
        $this->assertSame(['A', 'B', 'C', 'Otra evaluación'], $orden());
    }

    /** Una prueba con partes «UD1» en la primera evaluación, con dos partes de 40 % y 60 %. */
    private function ud1ConPartes(): array
    {
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'UD1')->set('peso', '15')
            ->set('con_partes', true)
            ->call('guardar')->assertHasNoErrors();
        $ud1 = Prueba::where('nombre', 'UD1')->firstOrFail();

        foreach ([['UD1 Teoría', '20', '40'], ['UD1 Práctica', '10', '60']] as [$nombre, $maxima, $peso]) {
            Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
                ->call('crear', $this->primera->id, $ud1->id)
                ->set('nombre', $nombre)->set('fecha', '2026-10-20')->set('puntuacion_maxima', $maxima)->set('peso', $peso)
                ->call('guardar')->assertHasNoErrors();
        }

        return [$ud1, Prueba::where('nombre', 'UD1 Teoría')->firstOrFail(), Prueba::where('nombre', 'UD1 Práctica')->firstOrFail()];
    }

    private function nota(Prueba $prueba, float $sobre10, ?AsignaturaAlumno $apunte = null): void
    {
        PruebaNota::updateOrCreate(
            ['prueba_id' => $prueba->id, 'asignatura_alumno_id' => ($apunte ?? $this->apunte)->id],
            ['nota' => $sobre10 * $prueba->puntuacion_maxima / 10, 'nota_sobre_10' => $sobre10]
        );
    }

    public function test_la_prueba_con_partes_no_tiene_puntuacion_y_sus_partes_cuelgan_de_ella(): void
    {
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();

        $this->assertTrue($ud1->con_partes);
        $this->assertNull($ud1->puntuacion_maxima);
        // La prueba con partes no lleva fecha (aunque se haya escrito antes de marcarla); sus partes, sí.
        $this->assertNull($ud1->fecha);
        $this->assertSame('2026-10-20', $teoria->fecha->toDateString());
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'UD9')->set('fecha', '2026-10-30')->set('peso', '15')->set('con_partes', true)
            ->call('guardar')->assertHasNoErrors();
        $this->assertNull(Prueba::where('nombre', 'UD9')->value('fecha'));
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id, $ud1->id)
            ->set('nombre', 'UD1 Oral')->set('puntuacion_maxima', '10')->set('peso', '0')
            ->call('guardar')->assertHasErrors(['fecha' => 'required']);
        Prueba::where('nombre', 'UD9')->delete();
        $this->assertSame(5.0, $ud1->nota_minima);
        $this->assertSame([$teoria->id, $practica->id], $ud1->partes->modelKeys());
        $this->assertSame($this->primera->id, $teoria->evaluacion_id);

        // En la suma de la evaluación solo cuenta la prueba (15), no sus partes; las partes suman 100.
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSeeInOrder(['UD1', 'UD1 Teoría', 'UD1 Práctica'])
            ->assertSeeHtml('<span class="font-semibold">15 %</span>')
            ->assertSeeHtml('<span class="font-semibold">100 %</span>');

        // Con una parte de baja suman 40: en rojo.
        $practica->update(['estado_id' => Prueba::ESTADO_BAJA]);
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->set('filtros.estado_id', '')
            ->assertSeeHtml('<span class="font-semibold text-red-600">40 %</span>');

        // Con partes dentro no deja de ser «con partes», y no tiene pantalla de notas propia.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $ud1->id)
            ->set('con_partes', false)->set('fecha', '2026-10-30')->set('puntuacion_maxima', '10')
            ->call('guardar')->assertHasErrors(['con_partes']);
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $ud1])->assertStatus(404);
        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $teoria])->assertStatus(404);
    }

    public function test_la_nota_de_la_prueba_con_partes_es_la_media_con_minimo_por_parte(): void
    {
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        $final = fn () => $ud1->fresh()->notasFinales()[$this->apunte->id]['final'] ?? null;

        // Sin nota en ninguna parte no hay nota final, pero el alumno sale en la lista.
        $this->assertNull($final());
        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $ud1])
            ->assertSee('García')
            ->assertDontSeeHtml('id="final-'.$this->apunte->id.'"');

        // Las dos partes aprobadas: la media con sus pesos (40 % y 60 %).
        $this->nota($teoria, 6);
        $this->nota($practica, 8);
        $this->assertSame(7.2, $final());

        // Una parte suspensa y media aprobada: 4. Media suspensa: se queda como sale.
        $this->nota($teoria, 4);
        $this->assertSame(4.0, $final());           // 4·0,4 + 8·0,6 = 6,4
        $this->nota($practica, 3);
        $this->assertSame(3.4, $final());
        $this->nota($teoria, 4.5);
        $this->nota($practica, 4.5);
        $this->assertSame(4.5, $final());

        // La parte sin nota cuenta como 0: 10 y vacío da 4.
        $this->nota($teoria, 10);
        PruebaNota::where('prueba_id', $practica->id)->delete();
        $this->assertSame(4.0, $final());           // media 4, y suspensa

        $this->nota($practica, 10);
        PruebaNota::where('prueba_id', $teoria->id)->delete();
        $this->assertSame(4.0, $final());           // media 6, aprobada con una parte a 0

        // Sin mínimo, la media tal cual; con otro mínimo, el que se ponga.
        $ud1->update(['nota_minima' => 0]);
        $this->assertSame(6.0, $final());
        $this->nota($teoria, 5);
        $ud1->update(['nota_minima' => 6]);
        $this->assertSame(4.0, $final());           // media 8, pero la teoría no llega a 6

        // Si falta una parte entera, se pondera con el peso que hay.
        $ud1->update(['nota_minima' => 5]);
        $practica->update(['estado_id' => Prueba::ESTADO_BAJA]);
        $this->nota($teoria, 7);
        $this->assertSame(7.0, $final());
    }

    public function test_la_nota_final_se_retoca_y_el_retoque_vale_mientras_no_cambie_la_media(): void
    {
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        $this->nota($teoria, 6);
        $this->nota($practica, 8);
        $id = $this->apunte->id;
        $final = fn () => $ud1->fresh()->notasFinales()[$id];

        $pantalla = Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $ud1])
            ->assertSet("finales.{$id}", '7,2');

        $pantalla->call('redondear', $id, 1)->assertSet("finales.{$id}", '8');
        $this->assertSame([7.2, 8.0, true], [$final()['calculada'], $final()['final'], $final()['retocada']]);
        $pantalla->call('redondear', $id, -1)->assertSet("finales.{$id}", '7');

        $pantalla->set("finales.{$id}", '7,5')->assertHasNoErrors();
        $this->assertSame(7.5, $final()['final']);
        $pantalla->set("finales.{$id}", '11')->assertHasErrors(["finales.{$id}"]);
        $this->assertSame(7.5, $final()['final']);

        // Vacía vuelve a la media.
        $pantalla->set("finales.{$id}", '')->assertSet("finales.{$id}", '7,2');
        $this->assertFalse($final()['retocada']);
        $this->assertSame(0, $ud1->notas()->count());

        // Al cambiar la nota de una parte, el retoque deja de valer.
        $pantalla->set("finales.{$id}", '9');
        $this->nota($teoria, 7);
        $this->assertSame(7.6, $final()['final']);
        $this->assertFalse($final()['retocada']);
    }

    public function test_arrastrando_se_meten_y_se_sacan_partes(): void
    {
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        $this->prueba('Suelta', $this->primera, '2026-11-01', peso: '10');
        $this->prueba('De la segunda', $this->segunda, '2027-02-01', peso: '10');
        $suelta = Prueba::where('nombre', 'Suelta')->firstOrFail();
        $segunda = Prueba::where('nombre', 'De la segunda')->firstOrFail();
        $this->nota($suelta, 7);

        $arbol = fn () => Prueba::where('asignatura_id', $this->mates->id)->orderBy('orden')->get()
            ->map(fn (Prueba $p) => ($p->prueba_id ? '  ' : '').$p->nombre)->all();

        $lista = Livewire::test(Lista::class, ['asignatura' => $this->mates]);

        // Dentro de la prueba con partes: entra la última, con sus notas.
        $lista->call('soltar', $suelta->id, $ud1->id, 'dentro');
        $this->assertSame(['UD1', '  UD1 Teoría', '  UD1 Práctica', '  Suelta', 'De la segunda'], $arbol());
        $this->assertSame(1, $suelta->notas()->count());

        // Al lado de una parte: se queda dentro, en ese sitio.
        $lista->call('soltar', $suelta->id, $teoria->id, 'antes');
        $this->assertSame(['UD1', '  Suelta', '  UD1 Teoría', '  UD1 Práctica', 'De la segunda'], $arbol());

        // Al lado de una prueba suelta: sale de la prueba.
        $lista->call('soltar', $suelta->id, $ud1->id, 'antes');
        $this->assertSame(['Suelta', 'UD1', '  UD1 Teoría', '  UD1 Práctica', 'De la segunda'], $arbol());
        $this->assertNull($suelta->fresh()->prueba_id);

        // La prueba con partes se mueve con sus partes detrás.
        $lista->call('soltar', $ud1->id, $segunda->id, 'despues');
        $this->assertSame(['Suelta', 'De la segunda', 'UD1', '  UD1 Teoría', '  UD1 Práctica'], $arbol());

        // No entra: otra evaluación, una prueba sin partes como destino, o una prueba con partes dentro de otra.
        $lista->call('soltar', $segunda->id, $ud1->id, 'dentro');
        $lista->call('soltar', $teoria->id, $suelta->id, 'dentro');
        $lista->call('soltar', $ud1->id, $teoria->id, 'antes');
        $this->assertSame(['Suelta', 'De la segunda', 'UD1', '  UD1 Teoría', '  UD1 Práctica'], $arbol());

        // Una parte con notas no se borra; la prueba con partes, sí, con sus partes, sus notas y sus retoques.
        $this->nota($teoria, 6);
        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $ud1])->call('redondear', $this->apunte->id, 1);
        $lista->call('ejecutarEliminarFisico', $teoria->id);
        $this->assertNotNull($teoria->fresh());
        $lista->call('ejecutarEliminarFisico', $ud1->id);
        $this->assertNull($ud1->fresh());
        $this->assertNull($teoria->fresh());
        $this->assertNull($practica->fresh());
        $this->assertSame([$suelta->id], PruebaNota::pluck('prueba_id')->all());
    }

    public function test_el_zip_y_el_pdf_llevan_las_partes(): void
    {
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        // La parte, con un id menor que el de su prueba: en el ZIP va antes que ella.
        $this->prueba('Vieja', $this->primera, '2026-10-05', peso: '10');
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'UD2')->set('fecha', '2026-11-30')->set('peso', '15')->set('con_partes', true)
            ->call('guardar')->assertHasNoErrors();
        $vieja = Prueba::where('nombre', 'Vieja')->firstOrFail();
        $ud2 = Prueba::where('nombre', 'UD2')->firstOrFail();
        Livewire::test(Lista::class, ['asignatura' => $this->mates])->call('soltar', $vieja->id, $ud2->id, 'dentro');
        $this->assertSame($ud2->id, $vieja->fresh()->prueba_id);

        $this->nota($teoria, 6);
        $this->nota($practica, 8);

        $pdf = app(\App\Http\Controllers\PruebasNotasPdfController::class)(
            \Illuminate\Http\Request::create('/', 'GET', ['evaluacion_id' => $this->primera->id]),
            $this->mates
        );
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));

        Storage::fake('coms');
        Storage::fake('local');
        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = Horario::where('id', '!=', $this->horario->id)->firstOrFail();
        $copiadas = Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $copia->id)->select('id'))->get()->keyBy('nombre');
        $this->assertCount(5, $copiadas);
        $this->assertSame($copiadas['UD1']->id, $copiadas['UD1 Teoría']->prueba_id);
        $this->assertSame($copiadas['UD2']->id, $copiadas['Vieja']->prueba_id);
        $this->assertTrue($copiadas['UD1']->con_partes);
        $this->assertSame(7.2, $copiadas['UD1']->notasFinales()[AsignaturaAlumno::whereIn('asignatura_id', Asignatura::where('horario_id', $copia->id)->select('id'))->firstOrFail()->id]['final']);

        app(HorarioEliminador::class)->eliminar($copia);
        $this->assertSame(5, Prueba::count());
    }

    public function test_importar_notas_de_un_csv(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $prueba = Prueba::firstWhere('nombre', 'Tema 1');

        $apunte = function (string $nombre, string $apellido1, string $apellido2) {
            $alumno = Alumno::create(['horario_id' => $this->horario->id, 'nombre' => $nombre, 'apellido1' => $apellido1, 'apellido2' => $apellido2, 'fecha_nacimiento' => '2010-01-01']);

            return AsignaturaAlumno::create(['asignatura_id' => $this->mates->id, 'alumno_id' => $alumno->id, 'grupo' => 'A', 'estado_id' => 1]);
        };
        $yerai = $apunte('Yerai', 'de la Torre', 'Gómez');
        $sergio = $apunte('Sergio', 'García', 'Orvich');
        PruebaNota::create(['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $sergio->id, 'nota' => 3, 'nota_sobre_10' => 1]);

        $csv = <<<'CSV'
            Apelido(s),Nome,"Enderezo de correo",Departamento,Estado,"Arrancado o",Completado,"Tempo levado","Cualificación/10,00","P. 1 /0,33","P. 2 /0,33"
            "de la Torre Gómez",Yerai,y@example.com,,Finalizada,"22 de outubro de 2026  1:02 PM","22 de outubro de 2026  1:42 PM","39 mins 59 segs.","3,50","'-0,17","0,33"
            "Garcia Orvich",Sergio,s@example.com,,Finalizada,"22 de outubro de 2026  1:03 PM","22 de outubro de 2026  1:16 PM","13 mins 42 segs.","8,17","0,33",-
            "Pardo Rey",Kevin,k@example.com,,Finalizada,"22 de outubro de 2026  1:04 PM","22 de outubro de 2026  1:58 PM","53 mins 45 segs.","9,00","0,33","0,33"
            "García López",Ana,a@example.com,,"En curso","22 de outubro de 2026  1:04 PM",-,-,-,-,-
            "Media xeral",,,,,,,,"5,90","0,24","0,24"
            CSV;

        $modal = Livewire::test(ImportarNotas::class, ['pruebaId' => $prueba->id])
            ->call('abrirModal')
            ->set('texto', 'esto no es un csv')
            ->call('revisar')
            ->assertHasErrors(['texto'])
            ->set('texto', $csv)
            ->call('revisar')
            ->assertHasNoErrors()
            ->assertSet('revisado', true);

        // La media no cuenta; Kevin no está en la asignatura y Ana no tiene nota.
        $filas = $modal->get('filas');
        $this->assertCount(4, $filas);
        $this->assertSame([null, null, 'No está en la asignatura', 'Sin nota'], array_column($filas, 'error'));
        $this->assertEquals(10.5, $filas[0]['nota_prueba']);
        $this->assertEquals(3, $filas[1]['nota_actual']);

        $modal->call('importar')->assertDispatched('notas-importadas')->assertSet('abrir', false);

        // La prueba es sobre 30: 3,50 sobre 10 son 10,5; la nota que había se sustituye.
        $this->assertEquals([10.5, 3.5], [$yerai->notas()->first()->nota, $yerai->notas()->first()->nota_sobre_10]);
        $this->assertEquals([24.51, 8.17], [$sergio->notas()->first()->nota, $sergio->notas()->first()->nota_sobre_10]);
        $this->assertSame(2, PruebaNota::where('prueba_id', $prueba->id)->count());

        // La pantalla de notas recoge lo importado y enseña el botón.
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba])
            ->assertSeeHtml('btn-importar-notas')
            ->assertSet("notas.{$yerai->id}.nota", '10,5')
            ->dispatch('notas-importadas')
            ->assertSet("notas.{$sergio->id}.nota10", '8,17');
    }

    public function test_importar_notas_de_un_listado_copiado_de_la_pantalla(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $prueba = Prueba::firstWhere('nombre', 'Tema 1');

        // Mariana acaba igual que Ana: la línea «Ana García López» es de Ana, que coincide entera.
        $alumna = Alumno::create(['horario_id' => $this->horario->id, 'nombre' => 'Mariana', 'apellido1' => 'García', 'apellido2' => 'López', 'fecha_nacimiento' => '2010-01-01']);
        $mariana = AsignaturaAlumno::create(['asignatura_id' => $this->mates->id, 'alumno_id' => $alumna->id, 'grupo' => 'A', 'estado_id' => 1]);

        $listado = "Nome / Apelido(s)\nEnderezo de correo\nDepartamento\nArdora[Eliminación en curso] MEDIDAS\nTarefaTarefa de aula\nProbaExamen TEST - UD1\n"
            ."Ana Garcia López\nana@example.com\n-\n 5,50\n 3,83\n"
            ."MGMariana García López\nmariana@example.com\n-\n-\n 10,00\n"
            ."KPKevin Pardo Rey\nkevin@example.com\n-\n 5,00\n-\n"
            ."Media xeral\t\n-\n5,66 (32)\n";

        $modal = Livewire::test(ImportarNotas::class, ['pruebaId' => $prueba->id])
            ->call('abrirModal')
            ->set('texto', $listado)
            ->call('revisar')
            ->assertHasNoErrors()
            // Solo las columnas con alguna nota; la elige quien importa, y hasta entonces no hay nada que importar.
            ->assertSet('columnas', [2 => 'Tarefa de aula', 3 => 'Examen TEST - UD1'])
            ->assertSet('columna', null)
            ->assertSeeHtml('btn-columna-notas-2')
            ->assertDontSeeHtml('btn-confirmar-importar-notas')
            // Sin columna elegida, Importar no guarda nada.
            ->call('importar')
            ->assertSet('abrir', true)
            ->set('columna', 3);

        $this->assertSame(0, PruebaNota::where('prueba_id', $prueba->id)->count());

        $this->assertSame([null, null, 'Sin nota'], array_column($modal->get('filas'), 'error'));
        $this->assertSame([$this->apunte->id, $mariana->id, null], array_column($modal->get('filas'), 'apunte_id'));

        $modal->set('columna', 2);
        $this->assertSame([null, 'Sin nota', 'No está en la asignatura'], array_column($modal->get('filas'), 'error'));

        $modal->call('importar');

        // Sobre 10 en una prueba sobre 30.
        $this->assertSame(1, PruebaNota::where('prueba_id', $prueba->id)->count());
        $this->assertEquals([16.5, 5.5], [$this->apunte->notas()->first()->nota, $this->apunte->notas()->first()->nota_sobre_10]);
    }

    public function test_el_informe_de_notas_de_la_evaluacion_se_abre_como_pdf(): void
    {
        // Con acceso al horario: la ruta lo exige (ver HorarioActivoValido).
        $this->actingAs(\App\Models\User::factory()->create()->assignRole($this->horario->nombreRol()));
        $this->prueba('Tema 1', $this->primera, '2026-10-10');

        // El botón solo sale con una evaluación elegida en el filtro.
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSeeHtml('btn-imprimir-notas')
            ->set('filtros.evaluacion_id', '')
            ->assertDontSeeHtml('btn-imprimir-notas');

        $respuesta = $this->get(route('asignaturas.pruebas.pdf', ['asignatura' => $this->mates->id, 'evaluacion_id' => $this->primera->id]));
        $respuesta->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline', $respuesta->headers->get('Content-Disposition'));

        // Una evaluación de otro horario no vale.
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $curso = Curso::create(['horario_id' => $otro->id, 'nombre' => 'X', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2027-06-30', 'estado_id' => 1]);
        $ajena = Evaluacion::create(['curso_id' => $curso->id, 'nombre' => '1ª', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2026-12-20', 'estado_id' => 1]);
        $this->get(route('asignaturas.pruebas.pdf', ['asignatura' => $this->mates->id, 'evaluacion_id' => $ajena->id]))->assertNotFound();
    }

    /** Una prueba que se califica con palabras: 2 = Apto / No apto, 3 = Entregado / No entregado. */
    private function conPalabras(string $nombre, int $tipo, ?Prueba $contenedora = null, string $peso = '40'): Prueba
    {
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id, $contenedora?->id)
            ->set('nombre', $nombre)->set('fecha', '2026-10-20')->set('peso', $peso)
            ->set('tipo_calificacion', $tipo)
            ->call('guardar')->assertHasNoErrors();

        return Prueba::where('nombre', $nombre)->firstOrFail();
    }

    public function test_apto_y_entregado_se_guardan_como_1_o_0_y_se_ven_con_palabras(): void
    {
        $id = $this->apunte->id;
        $apto = $this->conPalabras('Exposición', Prueba::CALIFICACION_APTO);
        $entrega = $this->conPalabras('Actividad 1', Prueba::CALIFICACION_ENTREGADO);

        // Son pruebas sobre 1, sin que nadie lo escriba.
        $this->assertSame(1.0, $apto->puntuacion_maxima);
        $this->assertSame(Prueba::CALIFICACION_ENTREGADO, $entrega->tipo_calificacion);
        Livewire::test(Lista::class, ['asignatura' => $this->mates])->assertSee('Apto / No apto')->assertSee('Entregado / No entregado');

        // Apto / No apto: sin calificar no hay nota; no hay casillas de números ni Importar.
        $notas = Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $apto])
            ->assertSet("notas.{$id}.valor", '')
            ->assertDontSeeHtml("nota10-{$id}")
            ->assertDontSeeHtml('btn-importar-notas')
            ->set("notas.{$id}.valor", '1');
        $this->assertSame([1.0, 10.0], [PruebaNota::firstOrFail()->nota, PruebaNota::firstOrFail()->nota_sobre_10]);
        $notas->set("notas.{$id}.valor", '0');
        $this->assertSame([0.0, 0.0], [PruebaNota::firstOrFail()->nota, PruebaNota::firstOrFail()->nota_sobre_10]);
        $this->assertSame('No apto', $apto->notaVisible(0));
        // Un número no entra en una prueba de palabras, ni las flechas la tocan.
        $notas->set("notas.{$id}.nota", '0,5')->call('redondear', $id, 1);
        $this->assertSame(0.0, PruebaNota::firstOrFail()->nota_sobre_10);
        $notas->set("notas.{$id}.valor", '');
        $this->assertSame(0, PruebaNota::count());
        $this->assertSame('', $apto->notaVisible(null));

        // Entregado / No entregado: nunca vacío.
        $notas = Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $entrega])
            ->assertSet("notas.{$id}.valor", false)
            // (El subtítulo dice «Entregado / No entregado»: lo de la fila se distingue por el rojo.)
            ->assertSeeHtml('text-red-600')
            ->set("notas.{$id}.valor", true)
            ->assertDontSeeHtml('text-red-600');
        $this->assertSame(10.0, PruebaNota::firstOrFail()->nota_sobre_10);
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $entrega])->assertSet("notas.{$id}.valor", true);

        // Con notas, no se cambia cómo se califica.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $entrega->id)
            ->set('tipo_calificacion', Prueba::CALIFICACION_NUMERICA)->set('puntuacion_maxima', '10')
            ->call('guardar')->assertHasErrors(['tipo_calificacion']);

        $notas->set("notas.{$id}.valor", false)->assertSeeHtml('text-red-600');
        $this->assertSame(0, PruebaNota::count());
        $this->assertSame('No entregado', $entrega->notaVisible(null));

        // Sin notas sí: pasa a numérica con su puntuación.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $entrega->id)
            ->assertSet('puntuacion_maxima', '')
            ->set('tipo_calificacion', Prueba::CALIFICACION_NUMERICA)
            ->call('guardar')->assertHasErrors(['puntuacion_maxima'])
            ->set('puntuacion_maxima', '20')
            ->call('guardar')->assertHasNoErrors();
        $this->assertSame(20.0, $entrega->fresh()->puntuacion_maxima);

        // No se importan notas a una prueba de palabras.
        Livewire::test(ImportarNotas::class, ['pruebaId' => $apto->id])->call('abrirModal')->assertSet('abrir', false);
    }

    public function test_las_entregas_como_partes_cuentan_0_si_no_se_entregan(): void
    {
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'Actividades')->set('fecha', '2026-10-30')->set('peso', '15')
            ->set('con_partes', true)->set('nota_minima', '0')
            ->call('guardar')->assertHasNoErrors();
        $actividades = Prueba::where('nombre', 'Actividades')->firstOrFail();
        $a1 = $this->conPalabras('A1', Prueba::CALIFICACION_ENTREGADO, $actividades, '50');
        $a2 = $this->conPalabras('A2', Prueba::CALIFICACION_ENTREGADO, $actividades, '25');
        $a3 = $this->conPalabras('A3', Prueba::CALIFICACION_APTO, $actividades, '25');
        $id = $this->apunte->id;

        // Sin entregar nada ya hay nota: un 0.
        $this->assertSame(0.0, $actividades->notasFinales()[$id]['final']);

        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $a1])->set("notas.{$id}.valor", true);
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $a3])->set("notas.{$id}.valor", '1');
        $finales = $actividades->notasFinales()[$id];
        $this->assertSame([$a1->id => 10.0, $a2->id => 0.0, $a3->id => 10.0], $finales['partes']);
        $this->assertSame(7.5, $finales['final']);

        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $actividades])
            ->assertSee('No entregado')->assertSee('Apto')->assertSet("finales.{$id}", '7,5');

        // El ZIP lleva el tipo de calificación.
        Storage::fake('coms');
        Storage::fake('local');
        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');
        $copia = Horario::where('id', '!=', $this->horario->id)->firstOrFail();
        $copiada = Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $copia->id)->select('id'))->where('nombre', 'A3')->firstOrFail();
        $this->assertSame(Prueba::CALIFICACION_APTO, $copiada->tipo_calificacion);

        $pdf = app(\App\Http\Controllers\PruebasNotasPdfController::class)(
            \Illuminate\Http\Request::create('/', 'GET', ['evaluacion_id' => $this->primera->id]),
            $this->mates
        );
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
    }

    /** Otro alumno de Matemáticas. */
    private function alumno(string $nombre, string $apellido1, int $estado = AsignaturaAlumno::ESTADO_ACTIVO): AsignaturaAlumno
    {
        $alumno = Alumno::create(['horario_id' => $this->horario->id, 'nombre' => $nombre, 'apellido1' => $apellido1, 'apellido2' => 'Ruiz', 'fecha_nacimiento' => '2010-01-01']);

        return AsignaturaAlumno::create(['asignatura_id' => $this->mates->id, 'alumno_id' => $alumno->id, 'grupo' => 'A', 'estado_id' => $estado]);
    }

    public function test_la_evaluacion_es_la_media_segun_el_peso_y_se_retoca(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $this->prueba('Tema 2', $this->primera, '2026-10-20');
        [$tema1, $tema2] = [Prueba::where('nombre', 'Tema 1')->firstOrFail(), Prueba::where('nombre', 'Tema 2')->firstOrFail()];
        $ana = $this->apunte;
        $bea = $this->alumno('Bea', 'Álvarez');
        $carlos = $this->alumno('Carlos', 'Zamora', AsignaturaAlumno::ESTADO_BAJA);
        $this->nota($tema1, 6, $ana);
        $this->nota($tema1, 8, $bea);
        $this->nota($tema2, 9, $bea);
        $this->nota($tema1, 2, $carlos);

        // La opción del menú solo sale con una evaluación elegida en el filtro.
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSeeHtml('opcion-evaluacion')
            ->assertSeeHtml(route('asignaturas.pruebas.evaluacion', [$this->mates->id, $this->primera->id]))
            ->set('filtros.evaluacion_id', '')
            ->assertDontSeeHtml('opcion-evaluacion');

        // Los pesos suman 80: la media se reparte entre eso, y la prueba sin nota cuenta 0.
        // Ana: 6 y nada → 3; Bea: 8 y 9 → 8,5; Carlos, de baja: 2 y nada → 1.
        $pantalla = Livewire::test(NotasEvaluacion::class, ['asignatura' => $this->mates, 'evaluacion' => $this->primera])
            ->assertSeeHtml('aviso-suma-pesos')
            ->assertSeeInOrder(['Álvarez Ruiz, Bea', 'García López, Ana', 'Zamora Ruiz, Carlos'])
            ->assertSet("finales.{$ana->id}", '3')
            ->assertSet("finales.{$bea->id}", '8,5')
            ->assertSet("finales.{$carlos->id}", '1');

        // Las medias de cada columna, sin los de baja ni los que no tienen nota.
        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $this->assertSame([$tema1->id => 7.0, $tema2->id => 9.0], $cuadro->medias);
        $this->assertSame(5.75, $cuadro->mediaCalculada);

        // A mano o con las flechas; la media de la Nota sigue al retoque.
        $pantalla->set("finales.{$bea->id}", '9')
            ->call('redondear', $ana->id, 1)
            ->assertSet("finales.{$ana->id}", '4')
            ->assertSet("finales.{$bea->id}", '9')
            ->set("finales.{$ana->id}", '11')
            ->assertHasErrors(["finales.{$ana->id}"]);
        $this->assertSame(['media' => 8.5, 'nota' => 9.0], EvaluacionNota::where('asignatura_alumno_id', $bea->id)->firstOrFail()->only(['media', 'nota']));
        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $this->assertSame(['calculada' => 3.0, 'final' => 4.0, 'retocada' => true], $cuadro->finales[$ana->id]);
        $this->assertSame(6.5, $cuadro->mediaFinal);
        $this->assertSame(5.75, $cuadro->mediaCalculada);

        // Vacía, o bajando hasta la media, vuelve a la media y el retoque desaparece.
        $pantalla->set("finales.{$ana->id}", '')->assertSet("finales.{$ana->id}", '3');
        $this->assertFalse(EvaluacionNota::where('asignatura_alumno_id', $ana->id)->exists());

        // Al cambiar una nota cambia la media y el retoque deja de valer.
        $this->nota($tema2, 10, $bea);
        $this->assertSame(['calculada' => 9.0, 'final' => 9.0, 'retocada' => false], (new CuadroEvaluacion($this->mates, $this->primera))->finales[$bea->id]);

        // Un alumno de otra asignatura no se toca, aunque la evaluación sea la misma.
        $lengua = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Lengua', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $ajeno = AsignaturaAlumno::create(['asignatura_id' => $lengua->id, 'alumno_id' => $ana->alumno_id, 'grupo' => 'A', 'estado_id' => 1]);
        $pantalla->set("finales.{$ajeno->id}", '5');
        $this->assertFalse(EvaluacionNota::where('asignatura_alumno_id', $ajeno->id)->exists());

        // Una evaluación de otro horario no vale.
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $curso = Curso::create(['horario_id' => $otro->id, 'nombre' => 'X', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2027-06-30', 'estado_id' => 1]);
        $ajena = Evaluacion::create(['curso_id' => $curso->id, 'nombre' => '1ª', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2026-12-20', 'estado_id' => 1]);
        Livewire::test(NotasEvaluacion::class, ['asignatura' => $this->mates, 'evaluacion' => $ajena])->assertStatus(404);
    }

    public function test_en_la_evaluacion_las_partes_cuentan_por_su_prueba_y_lo_no_entregado_es_0(): void
    {
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        $entrega = $this->conPalabras('Entrega', Prueba::CALIFICACION_ENTREGADO, peso: '10');
        $this->nota($teoria, 6);
        $this->nota($practica, 8);
        $id = $this->apunte->id;

        // UD1 (15 %): 6 y 8 → 7,2; la Entrega (10 %) sin entregar es un 0 → 7,2 × 15 / 25 = 4,32.
        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $this->assertSame([$teoria->id, $practica->id, $ud1->id, $entrega->id], $cuadro->columnas->pluck('id')->all());
        $this->assertSame([$teoria->id => 6.0, $practica->id => 8.0, $ud1->id => 7.2, $entrega->id => 0.0], $cuadro->notas[$id]);
        $this->assertSame(4.32, $cuadro->finales[$id]['calculada']);
        $this->assertSame(0.0, $cuadro->medias[$entrega->id]);

        Livewire::test(NotasEvaluacion::class, ['asignatura' => $this->mates, 'evaluacion' => $this->primera])
            ->assertSeeHtml('<span class="font-semibold text-red-600">25 %</span>')
            ->assertSee('No entregado')
            ->assertSee('(40 % de UD1)')
            ->assertSet("finales.{$id}", '4,32');

        // Sin pruebas no hay cuadro.
        Livewire::test(NotasEvaluacion::class, ['asignatura' => $this->mates, 'evaluacion' => $this->segunda])
            ->assertSee('Esta evaluación todavía no tiene pruebas.');
    }

    public function test_el_pdf_lleva_la_nota_de_la_evaluacion_y_las_medias(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $this->nota(Prueba::firstOrFail(), 6);
        EvaluacionNota::create(['evaluacion_id' => $this->primera->id, 'asignatura_alumno_id' => $this->apunte->id, 'media' => 6, 'nota' => 7]);

        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $html = view('pdf.pruebas-notas', [
            'cuadro'       => $cuadro,
            'hojas'        => [['columnas' => $cuadro->columnas->concat(['calculada', 'final']), 'apuntes' => $cuadro->apuntes, 'medias' => true]],
            'anchoAlumno'  => 76,
            'anchoColumna' => 16.3,
        ])->render();
        $this->assertMatchesRegularExpression('#<td class="nota final">\s*6\s*</td>\s*<td class="nota final">\s*7\s*</td>#', $html);
        $this->assertMatchesRegularExpression('#<tr class="medias">.*Media.*>6</td>.*>6</td>.*>7</td>\s*</tr>#s', $html);
        $this->assertStringContainsString('40 %', $html);

        $pdf = app(\App\Http\Controllers\PruebasNotasPdfController::class)(
            \Illuminate\Http\Request::create('/', 'GET', ['evaluacion_id' => $this->primera->id]),
            $this->mates
        );
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_las_notas_retocadas_de_la_evaluacion_van_en_el_zip_y_se_borran_con_lo_suyo(): void
    {
        Storage::fake('coms');
        Storage::fake('local');

        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $this->nota(Prueba::firstOrFail(), 6);
        EvaluacionNota::create(['evaluacion_id' => $this->primera->id, 'asignatura_alumno_id' => $this->apunte->id, 'media' => 6, 'nota' => 7]);

        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = Horario::where('id', '!=', $this->horario->id)->firstOrFail();
        $retoqueCopia = EvaluacionNota::where('asignatura_alumno_id', '!=', $this->apunte->id)->sole();
        $this->assertSame($copia->id, $retoqueCopia->evaluacion->curso->horario_id);
        $this->assertSame($copia->id, $retoqueCopia->apunte->alumno->horario_id);
        $this->assertSame(7.0, (new CuadroEvaluacion($retoqueCopia->apunte->asignatura, $retoqueCopia->evaluacion))->finales[$retoqueCopia->asignatura_alumno_id]['final']);

        app(HorarioEliminador::class)->eliminar($copia);
        $this->assertSame(1, EvaluacionNota::count());

        // Sin notas ni pruebas, el retoque que quede ya no vale: no impide borrar al alumno de
        // baja ni la evaluación, y se va con ellos.
        PruebaNota::query()->delete();
        Prueba::query()->delete();
        EvaluacionNota::create(['evaluacion_id' => $this->segunda->id, 'asignatura_alumno_id' => $this->apunte->id, 'media' => 5, 'nota' => 6]);
        $otro = $this->alumno('Bea', 'Álvarez', AsignaturaAlumno::ESTADO_BAJA);
        EvaluacionNota::create(['evaluacion_id' => $this->primera->id, 'asignatura_alumno_id' => $otro->id, 'media' => 5, 'nota' => 6]);

        Livewire::test(\App\Livewire\Alumnos\Lista::class, ['asignatura' => $this->mates])->call('ejecutarEliminarFisico', $otro->id);
        Livewire::test(EvaluacionesLista::class, ['curso' => $this->curso])->call('ejecutarEliminarFisico', $this->segunda->id);

        $this->assertFalse(AsignaturaAlumno::whereKey($otro->id)->exists());
        $this->assertFalse(Evaluacion::whereKey($this->segunda->id)->exists());
        $this->assertSame(1, EvaluacionNota::count());
    }

    private function np(Prueba $prueba, AsignaturaAlumno $apunte): void
    {
        PruebaNota::updateOrCreate(
            ['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $apunte->id],
            ['nota' => Prueba::NP, 'nota_sobre_10' => Prueba::NP]
        );
    }

    public function test_el_np_se_escribe_como_menos_1_y_el_0_es_una_nota(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $prueba = Prueba::firstOrFail();
        $id = $this->apunte->id;

        $notas = Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba])
            ->assertSee('Quien no se ha presentado lleva -1')
            ->set("notas.{$id}.nota", '-1')
            ->assertSet("notas.{$id}.nota", 'NP')
            ->assertSet("notas.{$id}.nota10", 'NP')
            ->assertDontSeeHtml("btn-subir-nota-{$id}");
        $this->assertSame([-1.0, -1.0], [PruebaNota::firstOrFail()->nota, PruebaNota::firstOrFail()->nota_sobre_10]);

        // Las flechas no hacen nada sobre un NP.
        $notas->call('redondear', $id, 1)->assertSet("notas.{$id}.nota10", 'NP');

        // Un número en la de 10 sobre un NP deja la otra vacía; NP en la de 10, NP en las dos.
        $notas->set("notas.{$id}.nota10", '7')->assertSet("notas.{$id}.nota", '')->assertSet("notas.{$id}.nota10", '7');
        $notas->set("notas.{$id}.nota10", 'np')->assertSet("notas.{$id}.nota", 'NP')->assertSet("notas.{$id}.nota10", 'NP');

        // Con otra puntuación máxima, el NP sigue siendo NP.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $prueba->id)->set('puntuacion_maxima', '40')->call('guardar')->assertHasNoErrors();
        $this->assertSame(-1.0, PruebaNota::firstOrFail()->nota_sobre_10);

        // El 0 es una nota, distinta de vacío; otro negativo no vale.
        $notas->set("notas.{$id}.nota", '0')->assertSet("notas.{$id}.nota", '0')->assertSet("notas.{$id}.nota10", '0');
        $this->assertSame(0.0, PruebaNota::firstOrFail()->nota_sobre_10);
        $notas->set("notas.{$id}.nota", '-2')->assertHasErrors(["notas.{$id}.nota"])->assertSee('o -1 (NP)');
        $this->assertSame(0.0, PruebaNota::firstOrFail()->nota);
    }

    public function test_el_np_cuenta_0_en_la_media_del_alumno_y_no_cuenta_en_la_de_la_columna(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $this->prueba('Tema 2', $this->primera, '2026-10-20');
        [$tema1, $tema2] = [Prueba::where('nombre', 'Tema 1')->firstOrFail(), Prueba::where('nombre', 'Tema 2')->firstOrFail()];
        $ana = $this->apunte;
        $bea = $this->alumno('Bea', 'Álvarez');
        // Ana: NP y nada → NP; Bea: NP y 8 → 4.
        $this->np($tema1, $ana);
        $this->np($tema1, $bea);
        $this->nota($tema2, 8, $bea);

        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $this->assertSame(['calculada' => -1.0, 'final' => -1.0, 'retocada' => false], $cuadro->finales[$ana->id]);
        $this->assertSame(4.0, $cuadro->finales[$bea->id]['calculada']);
        $this->assertSame([$tema1->id => null, $tema2->id => 8.0], $cuadro->medias);
        $this->assertSame(4.0, $cuadro->mediaCalculada);

        $pantalla = Livewire::test(NotasEvaluacion::class, ['asignatura' => $this->mates, 'evaluacion' => $this->primera])
            ->assertSet("finales.{$ana->id}", 'NP')
            ->assertSet("finales.{$bea->id}", '4')
            ->assertDontSeeHtml("btn-subir-final-{$ana->id}")
            ->assertSeeHtml("btn-subir-final-{$bea->id}")
            ->call('redondear', $ana->id, 1)
            ->assertSet("finales.{$ana->id}", 'NP');

        // El NP de la evaluación se puede retocar a mano (p. ej. a 1).
        $pantalla->set("finales.{$ana->id}", '1')->assertHasNoErrors()->assertSet("finales.{$ana->id}", '1');
        $this->assertSame(['media' => -1.0, 'nota' => 1.0], EvaluacionNota::where('asignatura_alumno_id', $ana->id)->firstOrFail()->only(['media', 'nota']));
        $this->assertSame(['calculada' => -1.0, 'final' => 1.0, 'retocada' => true], (new CuadroEvaluacion($this->mates, $this->primera))->finales[$ana->id]);

        // En el PDF, NP.
        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $html = view('pdf.pruebas-notas', [
            'cuadro'       => $cuadro,
            'hojas'        => [['columnas' => $cuadro->columnas->concat(['calculada', 'final']), 'apuntes' => $cuadro->apuntes, 'medias' => true]],
            'anchoAlumno'  => 76,
            'anchoColumna' => 16.3,
        ])->render();
        $this->assertMatchesRegularExpression('#García López, Ana.*?<td class="nota">NP</td>\s*<td class="nota"></td>\s*<td class="nota final">NP</td>\s*<td class="nota final">1</td>#s', $html);

        // En una prueba con partes, igual: solo NP es NP; el NP cuenta 0 (también para el mínimo).
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        $this->np($teoria, $ana);
        $this->np($teoria, $bea);
        $this->nota($practica, 10, $bea);
        $finales = $ud1->notasFinales();
        $this->assertSame(-1.0, $finales[$ana->id]['final']);
        $this->assertSame(4.0, $finales[$bea->id]['final']);
        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $ud1])
            ->assertSet("finales.{$ana->id}", 'NP')
            ->assertSeeInOrder(['García López, Ana', 'NP', '0'])
            // Con media NP no se mira el mínimo; Bea (NP y 10 → 4) lleva en rojo el NP.
            ->assertSeeInOrder(['Álvarez Ruiz, Bea', 'text-red-600', 'NP', 'García López, Ana'])
            ->assertDontSeeHtml("btn-subir-final-{$ana->id}");
    }

    public function test_una_prueba_de_peso_0_se_ve_pero_no_cuenta(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10')->assertHasNoErrors();
        $this->prueba('Repaso', $this->primera, '2026-10-20', peso: '0')->assertHasNoErrors();
        $this->prueba('Otra', $this->primera, '2026-10-21', peso: '-1')->assertHasErrors(['peso']);
        [$tema1, $repaso] = [Prueba::where('nombre', 'Tema 1')->firstOrFail(), Prueba::where('nombre', 'Repaso')->firstOrFail()];
        $this->assertSame(0.0, $repaso->peso);
        $ana = $this->apunte;
        $bea = $this->alumno('Bea', 'Álvarez');
        // Ana solo tiene nota en la de peso 0: no tiene nota de evaluación. Bea: 6 y 10 → 6.
        $this->nota($repaso, 2, $ana);
        $this->nota($tema1, 6, $bea);
        $this->nota($repaso, 10, $bea);

        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $this->assertNull($cuadro->finales[$ana->id]['calculada']);
        $this->assertSame(6.0, $cuadro->finales[$bea->id]['calculada']);
        $this->assertSame([$tema1->id => 6.0, $repaso->id => 6.0], $cuadro->medias);

        // Una parte de peso 0 tampoco cuenta para el mínimo: 8, 8 y un 2 en la de peso 0 → 8.
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id, $ud1->id)
            ->set('nombre', 'UD1 Extra')->set('fecha', '2026-10-20')->set('puntuacion_maxima', '10')->set('peso', '0')
            ->call('guardar')->assertHasNoErrors();
        $extra = Prueba::where('nombre', 'UD1 Extra')->firstOrFail();
        $this->nota($teoria, 8, $bea);
        $this->nota($practica, 8, $bea);
        $this->nota($extra, 2, $bea);
        $this->nota($extra, 2, $ana);
        $finales = $ud1->notasFinales();
        $this->assertSame(8.0, $finales[$bea->id]['final']);
        $this->assertNull($finales[$ana->id]['final']);
        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $ud1])
            ->assertDontSeeHtml('text-red-600');
    }

    public function test_importar_np(): void
    {
        $this->prueba('Tema 1', $this->primera, '2026-10-10');
        $prueba = Prueba::firstOrFail();
        $bea = $this->alumno('Bea', 'Álvarez');

        $csv = "Apelido(s),Nome,\"Cualificación/10,00\"\n\"García López\",Ana,NP\n\"Álvarez Ruiz\",Bea,-1\n";
        $this->assertSame([-1.0, -1.0], array_column(app(\App\Services\Horarios\LectorNotasCsv::class)->leer($csv)['filas'], 'nota'));
        $this->assertSame([null, null], array_column(app(\App\Services\Horarios\LectorNotasCsv::class)->leer($csv)['filas'], 'error'));

        $listado = "Ana García López\nana@example.com\nNP\n7,00\nBea Álvarez Ruiz\nbea@example.com\n-1\n-\n";
        $leido = app(\App\Services\Horarios\LectorNotasListado::class)->leer($listado);
        $this->assertSame([1 => -1.0, 2 => 7.0], $leido['filas'][0]['valores']);
        $this->assertSame([1 => -1.0, 2 => null], $leido['filas'][1]['valores']);

        Livewire::test(ImportarNotas::class, ['pruebaId' => $prueba->id])
            ->call('abrirModal')
            ->set('texto', $csv)
            ->call('revisar')
            ->assertHasNoErrors()
            ->call('importar');
        $this->assertSame([[-1.0, -1.0], [-1.0, -1.0]], PruebaNota::orderBy('id')->get()->map(fn ($n) => [$n->nota, $n->nota_sobre_10])->all());
    }

    /** Un test de 40 preguntas en el que cada 3 mal quitan una bien. */
    private function crearTest40(): Prueba
    {
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'Test 1')
            ->set('fecha', '2026-10-10')
            ->set('es_test', true)
            ->assertSee('Preguntas en total')
            ->assertDontSee('Nota sobre (puntuación máxima)')
            ->set('puntuacion_maxima', '40')
            ->set('incorrectas_por_correcta', '3')
            ->set('peso', '20')
            ->call('guardar')
            ->assertHasNoErrors();

        return Prueba::where('nombre', 'Test 1')->sole();
    }

    private function notaGuardada(): array
    {
        $nota = PruebaNota::sole();

        return [$nota->nota, $nota->nota_sobre_10, $nota->aciertos, $nota->fallos];
    }

    public function test_el_test_se_define_en_el_formulario(): void
    {
        $prueba = $this->crearTest40();
        $this->assertTrue($prueba->es_test);
        $this->assertSame(40.0, $prueba->puntuacion_maxima);
        $this->assertSame(3, $prueba->incorrectas_por_correcta);
        $this->assertSame(Prueba::CALIFICACION_NUMERICA, $prueba->tipo_calificacion);

        // Las preguntas son un entero, y lo que resta también.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $prueba->id)
            ->assertSet('es_test', true)
            ->assertSet('puntuacion_maxima', '40')
            ->assertSet('incorrectas_por_correcta', '3')
            ->set('puntuacion_maxima', '40,5')
            ->set('incorrectas_por_correcta', '')
            ->call('guardar')
            ->assertHasErrors(['puntuacion_maxima', 'incorrectas_por_correcta']);

        // Un test no puede tener partes.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'Tema con partes')
            ->set('fecha', '2026-10-10')
            ->set('es_test', true)
            ->set('con_partes', true)
            ->set('peso', '20')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertFalse(Prueba::where('nombre', 'Tema con partes')->sole()->es_test);
    }

    public function test_la_nota_del_test_sale_de_bien_y_mal_con_la_fraccion_exacta(): void
    {
        $prueba = $this->crearTest40();
        $id = $this->apunte->id;

        $notas = Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba])
            ->assertSeeHtml("btn-test-{$id}")
            ->call('abrirTest', $id)
            ->assertSet('dialogoTest', true)
            ->set('aciertos', '33')
            ->set('fallos', '7')
            ->assertSee('En blanco: 0')
            ->assertSee('Nota: 30,67 sobre 40')
            ->assertSee('7,67 sobre 10')
            ->call('guardarTest')
            ->assertHasNoErrors()
            ->assertSet('dialogoTest', false)
            ->assertSet("notas.{$id}.nota", '30,67')
            ->assertSet("notas.{$id}.nota10", '7,67');

        // 92/3 sobre 40 es 7,67 sobre 10, no 7,68 (lo que saldría de 30,67).
        $this->assertSame([30.67, 7.67, 33, 7], $this->notaGuardada());

        // Al volver a abrir, salen las bien y las mal guardadas.
        $notas->call('abrirTest', $id)->assertSet('aciertos', '33')->assertSet('fallos', '7');

        // Más respuestas que preguntas, o algo que no es un entero, no se guarda.
        $notas->set('aciertos', '35')->set('fallos', '6')->call('guardarTest')->assertHasErrors(['fallos'])->assertSet('dialogoTest', true);
        $notas->set('aciertos', '3,5')->call('guardarTest')->assertHasErrors(['aciertos']);
        $this->assertSame([30.67, 7.67, 33, 7], $this->notaGuardada());

        // Negativa, es 0.
        $notas->set('aciertos', '2')->set('fallos', '9')->call('guardarTest')->assertHasNoErrors();
        $this->assertSame([0.0, 0.0, 2, 9], $this->notaGuardada());

        // Retocar la de 10 (a mano o con las flechas) no toca las bien y las mal.
        $notas->call('abrirTest', $id)->set('aciertos', '20')->set('fallos', '2')->call('guardarTest');
        $this->assertSame([19.33, 4.83, 20, 2], $this->notaGuardada());
        $notas->call('redondear', $id, 1);
        $this->assertSame([19.33, 5.0, 20, 2], $this->notaGuardada());
        // Vaciar la de 10 vuelve a la calculada de bien y mal.
        $notas->set("notas.{$id}.nota10", '');
        $this->assertSame([19.33, 4.83, 20, 2], $this->notaGuardada());

        // La nota a mano, o NP, ya no sale de bien y mal.
        $notas->set("notas.{$id}.nota", '25');
        $this->assertSame([25.0, 6.25, null, null], $this->notaGuardada());
        $notas->call('abrirTest', $id)->assertSet('aciertos', '')->set('aciertos', '20')->set('fallos', '2')->call('guardarTest');
        $notas->set("notas.{$id}.nota10", '-1');
        $this->assertSame([-1.0, -1.0, null, null], $this->notaGuardada());
    }

    public function test_cambiar_las_preguntas_o_la_resta_recalcula_el_test(): void
    {
        $prueba = $this->crearTest40();
        $id = $this->apunte->id;
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba])
            ->call('abrirTest', $id)->set('aciertos', '33')->set('fallos', '7')->call('guardarTest');

        $formulario = fn () => Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])->call('editar', $prueba->id);

        // Cada 4 mal quitan una: 33 − 7/4 = 31,25, sobre 10 7,81.
        $formulario()->assertSee('se pierden las retocadas a mano')->set('incorrectas_por_correcta', '4')->call('guardar')->assertHasNoErrors();
        $this->assertSame([31.25, 7.81, 33, 7], $this->notaGuardada());

        // Menos preguntas que bien + mal: se avisa, y sin aceptar no se guarda.
        $formulario()->set('puntuacion_maxima', '39')->call('guardar')->assertHasNoErrors()->assertSee('García López, Ana (33 bien y 7 mal)');
        $this->assertSame(40.0, $prueba->fresh()->puntuacion_maxima);
        $this->assertSame([31.25, 7.81, 33, 7], $this->notaGuardada());

        // 50 preguntas: 31,25 sobre 50, 6,25 sobre 10.
        $formulario()->set('puntuacion_maxima', '50')->call('guardar')->assertHasNoErrors();
        $this->assertSame([31.25, 6.25, 33, 7], $this->notaGuardada());

        // Con 0 las mal no restan.
        $formulario()->set('incorrectas_por_correcta', '0')->call('guardar')->assertHasNoErrors();
        $this->assertSame([33.0, 6.6, 33, 7], $this->notaGuardada());

        // Deja de ser un test: la nota se queda, sin bien ni mal, y ya no hay botón.
        $formulario()->set('es_test', false)->assertSee('Nota sobre (puntuación máxima)')->call('guardar')->assertHasNoErrors();
        $this->assertSame([33.0, 6.6, null, null], $this->notaGuardada());
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba->fresh()])
            ->assertDontSeeHtml("btn-test-{$id}")
            ->call('abrirTest', $id)
            ->assertSet('dialogoTest', false);
    }

    public function test_importar_en_un_test_borra_bien_y_mal_y_el_zip_los_lleva(): void
    {
        Storage::fake('coms');
        Storage::fake('local');

        $prueba = $this->crearTest40();
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $prueba])
            ->call('abrirTest', $this->apunte->id)->set('aciertos', '33')->set('fallos', '7')->call('guardarTest');

        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = Prueba::where('id', '!=', $prueba->id)->sole();
        $this->assertTrue($copia->es_test);
        $this->assertSame(3, $copia->incorrectas_por_correcta);
        $this->assertSame([33, 7], [$copia->notas()->sole()->aciertos, $copia->notas()->sole()->fallos]);

        Livewire::test(ImportarNotas::class, ['pruebaId' => $prueba->id])
            ->call('abrirModal')
            ->set('texto', "Apelido(s),Nome,\"Cualificación/10,00\"\n\"García López\",Ana,5\n")
            ->call('revisar')
            ->call('importar');
        $nota = $prueba->notas()->sole();
        $this->assertSame([20.0, 5.0, null, null], [$nota->nota, $nota->nota_sobre_10, $nota->aciertos, $nota->fallos]);
    }

    /** La repesca de UD1, creada desde su fila: [la repesca, su teoría, su práctica]. */
    private function repescaDeUd1(Prueba $ud1): array
    {
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crearRepesca', $ud1->id)
            ->assertSet('abrir', true)
            ->assertSet('nombre', 'Repesca UD1')
            ->assertSet('con_partes', true)
            ->assertSet('peso', '0')
            ->assertSet('evaluacion_id', $this->primera->id)
            ->call('guardar')->assertHasErrors(['fecha' => 'required'])
            ->set('fecha', '2026-12-10')
            ->call('guardar')->assertHasNoErrors();
        $repesca = Prueba::where('nombre', 'Repesca UD1')->firstOrFail();

        return [$repesca, ...$repesca->partes];
    }

    public function test_la_repesca_se_crea_desde_su_ud_con_copia_de_sus_partes(): void
    {
        [$ud1, $teoria, $practica] = $this->ud1ConPartes();
        $this->prueba('Otra', $this->primera, '2026-11-02', '10', '20');
        $otra = Prueba::where('nombre', 'Otra')->firstOrFail();

        // El botón sale en las pruebas sueltas, no en las partes.
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSeeHtml('id="btn-repesca-'.$ud1->id.'"')
            ->assertSeeHtml('id="btn-repesca-'.$otra->id.'"')
            ->assertDontSeeHtml('id="btn-repesca-'.$teoria->id.'"');

        [$repesca, $rTeoria, $rPractica] = $this->repescaDeUd1($ud1);

        // Sin peso propio ni fecha (la llevan sus partes), y con las partes de la UD.
        $this->assertSame([$ud1->id, 0.0, null, true], [$repesca->repesca_de_id, $repesca->peso, $repesca->fecha, $repesca->con_partes]);
        $this->assertSame(['Repesca UD1 Teoría', 'Repesca UD1 Práctica'], [$rTeoria->nombre, $rPractica->nombre]);
        $this->assertSame([$teoria->id, $practica->id], [$rTeoria->repesca_de_id, $rPractica->repesca_de_id]);
        $this->assertSame([20.0, 40.0, '2026-12-10', $this->primera->id], [$rTeoria->puntuacion_maxima, $rTeoria->peso, $rTeoria->fecha->toDateString(), $rTeoria->evaluacion_id]);

        // Va justo detrás de su UD. Ni la UD ni la repesca tienen ya el botón, a la repesca no se
        // le añaden partes y sus notas se ven en las de su UD.
        $this->assertSame(['UD1', 'Repesca UD1', 'Otra'], Prueba::whereNull('prueba_id')->orderBy('orden')->pluck('nombre')->all());
        Livewire::test(Lista::class, ['asignatura' => $this->mates])
            ->assertSeeInOrder(['UD1 Teoría', 'UD1 Práctica', 'Repesca UD1', 'Repesca UD1 Teoría', 'Repesca UD1 Práctica', 'Otra'])
            ->assertDontSeeHtml('id="btn-repesca-'.$ud1->id.'"')
            ->assertDontSeeHtml('id="btn-repesca-'.$repesca->id.'"')
            ->assertDontSeeHtml('id="btn-nueva-parte-'.$repesca->id.'"')
            ->assertSeeHtml('href="'.route('asignaturas.pruebas.partes', [$this->mates->id, $ud1->id]).'" wire:navigate
            id="btn-notas-prueba-'.$repesca->id.'"');
        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $repesca])->assertStatus(404);

        // Una sola repesca por UD, la repesca no tiene repesca y no se le meten partes.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])->call('crearRepesca', $ud1->id)->assertSet('abrir', false);
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])->call('crearRepesca', $repesca->id)->assertSet('abrir', false);
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])->call('crear', $this->primera->id, $repesca->id)->assertSet('abrir', false);

        // La de una UD sin partes no las tiene. Ni ella ni su UD cambian de evaluación ni pasan a
        // tener partes, y la repesca sigue sin peso.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crearRepesca', $otra->id)
            ->assertSet('puntuacion_maxima', '10')->assertSet('fecha', '')
            ->set('fecha', '2026-12-11')->call('guardar')->assertHasNoErrors();
        $repescaOtra = Prueba::where('nombre', 'Repesca Otra')->firstOrFail();
        $this->assertSame([$otra->id, false, 0.0, '2026-12-11'], [$repescaOtra->repesca_de_id, $repescaOtra->con_partes, $repescaOtra->peso, $repescaOtra->fecha->toDateString()]);
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $repescaOtra->id)->assertSet('repescaDeId', $otra->id)->assertSet('esRepesca', true)
            ->set('peso', '30')->set('con_partes', true)->set('evaluacion_id', $this->segunda->id)->set('fecha', '2027-02-01')
            ->call('guardar')->assertHasErrors(['fecha']);
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $repescaOtra->id)
            ->set('peso', '30')->set('con_partes', true)->set('evaluacion_id', $this->segunda->id)
            ->call('guardar')->assertHasNoErrors();
        $this->assertSame([0.0, false, $this->primera->id], [$repescaOtra->fresh()->peso, $repescaOtra->fresh()->con_partes, $repescaOtra->fresh()->evaluacion_id]);
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $otra->id)->set('con_partes', true)->call('guardar')->assertHasErrors(['con_partes']);
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('editar', $otra->id)->set('evaluacion_id', $this->segunda->id)->set('fecha', '2027-02-01')->call('guardar')->assertHasErrors(['evaluacion_id']);

        // Arrastrando: las partes de la repesca no salen de ella (dentro sí se ordenan), en la
        // repesca no entra nada, y ni la repesca ni la UD con repesca entran en otra prueba.
        $this->prueba('Suelta', $this->primera, '2026-11-03', peso: '10');
        $suelta = Prueba::where('nombre', 'Suelta')->firstOrFail();
        $lista = Livewire::test(Lista::class, ['asignatura' => $this->mates]);
        $lista->call('soltar', $rTeoria->id, $otra->id, 'despues');
        $lista->call('soltar', $suelta->id, $repesca->id, 'dentro');
        $lista->call('soltar', $repescaOtra->id, $ud1->id, 'dentro');
        $lista->call('soltar', $otra->id, $ud1->id, 'dentro');
        $this->assertSame([$repesca->id, null, null, null], [$rTeoria->fresh()->prueba_id, $suelta->fresh()->prueba_id, $repescaOtra->fresh()->prueba_id, $otra->fresh()->prueba_id]);
        $lista->call('soltar', $rPractica->id, $rTeoria->id, 'antes');
        $this->assertSame([$rPractica->id, $rTeoria->id], $repesca->partes()->get()->modelKeys());

        // La parte de la UD que tiene la suya en la repesca no se borra; la UD sí, con todo.
        $this->nota($rTeoria, 8);
        $lista->call('ejecutarEliminarFisico', $teoria->id);
        $this->assertNotNull($teoria->fresh());
        $lista->call('ejecutarEliminarFisico', $ud1->id);
        $this->assertSame(['Otra', 'Repesca Otra', 'Suelta'], Prueba::orderBy('orden')->pluck('nombre')->all());
        $this->assertSame(0, PruebaNota::count());
    }

    public function test_la_ud_con_partes_se_queda_parte_por_parte_con_la_mas_alta(): void
    {
        // Un test y unas cuestiones al 50 %, con mínimo de 5 en cada parte; todos sacaron 7 y 2,5.
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'Examen')->set('peso', '40')->set('con_partes', true)
            ->call('guardar')->assertHasNoErrors();
        $examen = Prueba::where('nombre', 'Examen')->firstOrFail();
        foreach (['Test', 'Cuestiones'] as $nombre) {
            Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
                ->call('crear', $this->primera->id, $examen->id)
                ->set('nombre', $nombre)->set('fecha', '2026-10-20')->set('puntuacion_maxima', '10')->set('peso', '50')
                ->call('guardar')->assertHasNoErrors();
        }
        [$test, $cuestiones] = $examen->partes;

        $ana = $this->apunte;
        $bea = $this->alumno('Bea', 'Álvarez');
        $carlos = $this->alumno('Carlos', 'Zamora');
        $dani = $this->alumno('Dani', 'Pérez');
        $eva = $this->alumno('Eva', 'Muñoz');
        foreach ([$ana, $bea, $carlos, $dani, $eva] as $apunte) {
            $this->nota($test, 7, $apunte);
            $this->nota($cuestiones, 2.5, $apunte);
        }
        // A Ana y a Bea se les subió a mano la nota de la UD a 5.
        Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $examen])
            ->set("finales.{$ana->id}", '5')->set("finales.{$bea->id}", '5');

        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crearRepesca', $examen->id)->set('fecha', '2026-12-10')->call('guardar')->assertHasNoErrors();
        $repesca = Prueba::where('nombre', 'Repesca Examen')->firstOrFail();
        [$rTest, $rCuestiones] = $repesca->partes;

        // Bea repesca solo las cuestiones; Carlos, todo (en el test saca menos); Dani deja el
        // test en NP; Eva repesca todo, pero en las cuestiones no llega al mínimo.
        $this->nota($rCuestiones, 6, $bea);
        $this->nota($rTest, 5, $carlos);
        $this->nota($rCuestiones, 6, $carlos);
        $this->np($rTest, $dani);
        $this->nota($rCuestiones, 6, $dani);
        $this->nota($rTest, 8, $eva);
        $this->nota($rCuestiones, 4, $eva);

        $finales = $examen->notasFinales();
        // La nota de la UD es la media de las partes; la final parte de la de con repesca y es
        // la que cuenta. Ana no se ha presentado: su retoque sigue valiendo.
        $this->assertSame([4.75, 4.75, 5.0, true], [$finales[$ana->id]['calculada'], $finales[$ana->id]['conRepesca'], $finales[$ana->id]['final'], $finales[$ana->id]['retocada']]);
        // A Bea la repesca le cambia la media de la que partía su retoque: deja de valer.
        $this->assertSame([4.75, 6.5, 6.5, false], [$finales[$bea->id]['calculada'], $finales[$bea->id]['conRepesca'], $finales[$bea->id]['final'], $finales[$bea->id]['retocada']]);
        $this->assertSame([$test->id => 7.0, $cuestiones->id => 2.5], $finales[$carlos->id]['partes']);
        $this->assertSame([$test->id => 5.0, $cuestiones->id => 6.0], $finales[$carlos->id]['repesca']);
        $this->assertSame([$test->id => 7.0, $cuestiones->id => 6.0], $finales[$carlos->id]['quedan']);
        $this->assertSame([4.75, 6.5, 6.5], [$finales[$carlos->id]['calculada'], $finales[$carlos->id]['conRepesca'], $finales[$carlos->id]['final']]);
        $this->assertSame((float) Prueba::NP, $finales[$dani->id]['quedan'][$test->id]);
        $this->assertSame(3.0, $finales[$dani->id]['conRepesca']);
        $this->assertSame(4.0, $finales[$eva->id]['conRepesca']);

        // En la evaluación, la UD sale con la media de sus partes, las partes de la repesca con lo
        // que sacó cada uno en ella, y detrás «Examen con repesca», con la nota final, que es con
        // la que cuenta la UD.
        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $conRepesca = "con-repesca-{$examen->id}";
        $this->assertSame([$test->id, $cuestiones->id, $examen->id, $rTest->id, $rCuestiones->id, $conRepesca], $cuadro->columnas->pluck('id')->all());
        $this->assertSame('Examen con repesca', $cuadro->columnas->last()->nombre);
        $this->assertSame([5.0, 6.5, 6.5, 3.0, 4.0], array_map(fn ($a) => $cuadro->finales[$a->id]['final'], [$ana, $bea, $carlos, $dani, $eva]));
        $this->assertSame([7.0, 4.75, 5.0, 6.5, null], [$cuadro->notas[$carlos->id][$test->id], $cuadro->notas[$carlos->id][$examen->id], $cuadro->notas[$carlos->id][$rTest->id], $cuadro->notas[$carlos->id][$conRepesca], $cuadro->notas[$bea->id][$rTest->id]]);
        $this->assertSame([4.75, 5.0], [$cuadro->notas[$ana->id][$examen->id], $cuadro->notas[$ana->id][$conRepesca]]);
        $this->assertSame(route('asignaturas.pruebas.partes', [$this->mates->id, $examen->id]), $cuadro->enlace($cuadro->columnas->last()));
        $this->assertSame(40.0, $cuadro->sumaPesos);
        $pdf = app(\App\Http\Controllers\PruebasNotasPdfController::class)(
            \Illuminate\Http\Request::create('/', 'GET', ['evaluacion_id' => $this->primera->id]),
            $this->mates
        );
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));

        // La pantalla de la UD lleva, detrás de las partes, la nota de la UD, las partes de la
        // repesca, la nota con repesca y, al final, la nota final, que es la que se retoca.
        $pantalla = Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $examen])
            ->assertSeeInOrder(['Test', 'Cuestiones', 'Nota Examen', 'Repesca Test', 'Repesca Cuestiones', 'Examen con repesca', 'Nota final'])
            ->assertSeeHtml('id="nota-ud-'.$ana->id.'" style="">4,75</td>')
            ->assertSeeHtml('id="con-repesca-'.$carlos->id.'" style="">6,5</td>')
            ->assertSet("finales.{$ana->id}", '5')
            ->assertSet("finales.{$carlos->id}", '6,5');

        // A Carlos se le sube a mano la final a 7: cuenta en la evaluación; la UD sigue con su media.
        $pantalla->set("finales.{$carlos->id}", '7')->assertHasNoErrors();
        $this->assertSame([6.5, 7.0, true], [$examen->notasFinales()[$carlos->id]['conRepesca'], $examen->notasFinales()[$carlos->id]['final'], $examen->notasFinales()[$carlos->id]['retocada']]);
        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $this->assertSame([4.75, 7.0, 7.0], [$cuadro->notas[$carlos->id][$examen->id], $cuadro->notas[$carlos->id][$conRepesca], $cuadro->finales[$carlos->id]['final']]);

        // Si cambia su nota en la repesca, la media de la que partía el retoque ya no es la misma.
        $this->nota($rCuestiones, 8, $carlos);
        $this->assertSame([7.5, 7.5, false], [$examen->notasFinales()[$carlos->id]['conRepesca'], $examen->notasFinales()[$carlos->id]['final'], $examen->notasFinales()[$carlos->id]['retocada']]);
    }

    public function test_las_columnas_fijas_se_recuerdan_por_usuario_y_pantalla(): void
    {
        $profe = \App\Models\User::factory()->create();
        $this->actingAs($profe);
        $this->prueba('Tema 1', $this->primera, '2026-10-10')->assertHasNoErrors();
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id)
            ->set('nombre', 'Examen')->set('peso', '40')->set('con_partes', true)
            ->call('guardar')->assertHasNoErrors();
        $examen = Prueba::where('nombre', 'Examen')->firstOrFail();
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crear', $this->primera->id, $examen->id)
            ->set('nombre', 'Test')->set('fecha', '2026-10-20')->set('puntuacion_maxima', '10')->set('peso', '100')
            ->call('guardar')->assertHasNoErrors();
        $evaluacion = fn () => Livewire::test(NotasEvaluacion::class, ['asignatura' => $this->mates, 'evaluacion' => $this->primera]);
        $partes = fn () => Livewire::test(NotasPartes::class, ['asignatura' => $this->mates, 'prueba' => $examen]);

        // De entrada, solo el alumno, con su chincheta oscura; la del grupo, clara.
        $evaluacion()->assertSet('fijas', 1)
            ->assertSeeHtml('style="position: sticky; left: var(--izq-0, 0px); z-index: 1; background-color: inherit; box-shadow')
            ->assertDontSeeHtml('--izq-1,')
            ->assertSeeHtml('title="Soltar esta columna y las de su derecha"')
            ->assertSeeHtml('title="Fijar esta columna y las de su izquierda"')
            // La chincheta de la tercera columna la fija con el alumno y el grupo, y se guarda.
            ->call('fijar', 2)->assertSet('fijas', 3)->assertSeeHtml('left: var(--izq-2, 0px)');
        $evaluacion()->assertSet('fijas', 3)
            // En una fija, la suelta con las de su derecha.
            ->call('fijar', 1)->assertSet('fijas', 1);
        // La del alumno lo suelta: ninguna fija.
        $evaluacion()->assertSet('fijas', 1)->call('fijar', 0)->assertSet('fijas', 0)->assertDontSeeHtml('position: sticky');
        $evaluacion()->assertSet('fijas', 0);

        // La pantalla de la UD lleva las suyas.
        $partes()->assertSet('fijas', 1)->call('fijar', 3)->assertSet('fijas', 4);
        $this->assertSame([0, 4], [$evaluacion()->get('fijas'), $partes()->get('fijas')]);

        // Y cada usuario, las suyas.
        $this->actingAs(\App\Models\User::factory()->create());
        $this->assertSame([1, 1], [$evaluacion()->get('fijas'), $partes()->get('fijas')]);
    }

    public function test_la_ud_sin_partes_se_queda_con_la_mas_alta(): void
    {
        $this->prueba('Parcial', $this->primera, '2026-10-10', '10', '40');
        $parcial = Prueba::where('nombre', 'Parcial')->firstOrFail();
        Livewire::test(Formulario::class, ['asignaturaId' => $this->mates->id])
            ->call('crearRepesca', $parcial->id)->set('fecha', '2026-12-10')->call('guardar')->assertHasNoErrors();
        $repesca = Prueba::where('nombre', 'Repesca Parcial')->firstOrFail();

        $ana = $this->apunte;
        $bea = $this->alumno('Bea', 'Álvarez');
        $carlos = $this->alumno('Carlos', 'Zamora');
        $dani = $this->alumno('Dani', 'Pérez');
        $eva = $this->alumno('Eva', 'Muñoz');
        $fran = $this->alumno('Fran', 'Gil');
        $this->nota($parcial, 4, $ana);
        $this->nota($parcial, 6, $bea);
        $this->nota($parcial, 5, $carlos);
        $this->nota($parcial, 5, $eva);

        // Las notas de la repesca se ponen como en cualquier prueba, NP incluido.
        Livewire::test(Notas::class, ['asignatura' => $this->mates, 'prueba' => $repesca])
            ->set("notas.{$ana->id}.nota", '3')
            ->set("notas.{$bea->id}.nota", '8')
            ->set("notas.{$carlos->id}.nota", 'NP')
            ->set("notas.{$dani->id}.nota", '7')
            ->assertHasNoErrors();

        // La más alta de las dos; NP es NP; sin nota en la repesca, la de la UD; sin nota en ninguna, nada.
        $notas = $parcial->notasConRepesca();
        ksort($notas);
        $this->assertSame([$ana->id => 4.0, $bea->id => 8.0, $carlos->id => (float) Prueba::NP, $dani->id => 7.0, $eva->id => 5.0], $notas);

        // En la evaluación, la columna de la UD lleva su nota, la de la repesca lo que sacó en ella
        // y «Parcial con repesca», la que queda, que es con la que cuenta.
        $cuadro = new CuadroEvaluacion($this->mates, $this->primera);
        $conRepesca = "con-repesca-{$parcial->id}";
        $this->assertSame([$parcial->id, $repesca->id, $conRepesca], $cuadro->columnas->pluck('id')->all());
        $this->assertSame([4.0, 3.0, 4.0], [$cuadro->notas[$ana->id][$parcial->id], $cuadro->notas[$ana->id][$repesca->id], $cuadro->notas[$ana->id][$conRepesca]]);
        $this->assertSame([null, 7.0, 7.0], [$cuadro->notas[$dani->id][$parcial->id], $cuadro->notas[$dani->id][$repesca->id], $cuadro->notas[$dani->id][$conRepesca]]);
        $this->assertSame(
            [4.0, 8.0, (float) Prueba::NP, 7.0, 5.0, null],
            array_map(fn ($a) => $cuadro->finales[$a->id]['final'], [$ana, $bea, $carlos, $dani, $eva, $fran])
        );
    }

    public function test_el_zip_y_el_borrado_del_horario_llevan_las_repescas(): void
    {
        [$ud1, $teoria] = $this->ud1ConPartes();
        [$repesca, $rTeoria] = $this->repescaDeUd1($ud1);
        $this->nota($teoria, 4);
        $this->nota($rTeoria, 9);

        Storage::fake('coms');
        Storage::fake('local');
        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = Horario::where('id', '!=', $this->horario->id)->firstOrFail();
        $copiadas = Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $copia->id)->select('id'))->get()->keyBy('nombre');
        $this->assertSame($copiadas['UD1']->id, $copiadas['Repesca UD1']->repesca_de_id);
        $this->assertSame($copiadas['UD1 Teoría']->id, $copiadas['Repesca UD1 Teoría']->repesca_de_id);
        $this->assertSame($copiadas['Repesca UD1']->id, $copiadas['Repesca UD1 Teoría']->prueba_id);
        $this->assertNull($copiadas['UD1']->repesca_de_id);
        $apunte = AsignaturaAlumno::whereIn('asignatura_id', Asignatura::where('horario_id', $copia->id)->select('id'))->firstOrFail();
        $this->assertSame(9.0, $copiadas['UD1']->notasFinales()[$apunte->id]['quedan'][$copiadas['UD1 Teoría']->id]);

        app(HorarioEliminador::class)->eliminar($copia);
        $this->assertSame(6, Prueba::count());
    }

    /** Las hojas de un PDF (cuenta los objetos /Page, no /Pages). */
    private function hojasPdf(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    /** El PDF de la primera evaluación, normal o compacto. */
    private function pdfEvaluacion(bool $compacto = false): string
    {
        return app(\App\Http\Controllers\PruebasNotasPdfController::class)(
            \Illuminate\Http\Request::create('/', 'GET', ['evaluacion_id' => $this->primera->id] + ($compacto ? ['compacto' => 1] : [])),
            $this->mates
        )->getContent();
    }

    /** $pruebas pruebas de nombre largo (para que la cabecera ocupe varias líneas) y alumnos hasta $alumnos. */
    private function evaluacionGrande(int $pruebas, int $alumnos): void
    {
        foreach (range(1, $pruebas) as $n) {
            $this->prueba("Prueba de la evaluación número {$n}", $this->primera, '2026-10-10', '10', '8');
            $this->nota(Prueba::where('nombre', "Prueba de la evaluación número {$n}")->firstOrFail(), 5);
        }
        foreach (range(2, $alumnos) as $n) {
            $this->alumno("Alumno {$n}", sprintf('Apellido%02d', $n));
        }
    }

    public function test_el_pdf_compacto_saca_todas_las_columnas_en_una_hoja(): void
    {
        // 12 pruebas, más la evaluación y la nota: 14 columnas, que en el normal van en dos
        // hojas a lo ancho y en el compacto en una, con la letra a escala. Así caben 24 alumnos
        // por hoja sin desbordarse: 24 van en una hoja y 25 en dos.
        $this->evaluacionGrande(12, 24);
        $this->assertSame(1, $this->hojasPdf($this->pdfEvaluacion(compacto: true)));
        $this->assertSame(4, $this->hojasPdf($this->pdfEvaluacion()));
        $this->alumno('Alumno 25', 'Apellido25');
        $this->assertSame(2, $this->hojasPdf($this->pdfEvaluacion(compacto: true)));

        // La casilla sale junto al Imprimir, en la lista y en la pantalla de la evaluación.
        Livewire::test(Lista::class, ['asignatura' => $this->mates])->assertSeeHtml('id="chk-imprimir-compacto"');
        Livewire::test(NotasEvaluacion::class, ['asignatura' => $this->mates, 'evaluacion' => $this->primera])->assertSeeHtml('id="chk-imprimir-compacto"');
    }

    public function test_el_pdf_compacto_con_pocas_columnas_lleva_la_letra_normal(): void
    {
        // 8 pruebas: 10 columnas, que caben con la letra normal y llenan el ancho. Con la mitad
        // de margen caben 21 alumnos por hoja sin desbordarse: 21 van en una hoja y 22 en dos.
        $this->evaluacionGrande(8, 21);
        $this->assertSame(1, $this->hojasPdf($this->pdfEvaluacion(compacto: true)));
        $this->alumno('Alumno 22', 'Apellido22');
        $this->assertSame(2, $this->hojasPdf($this->pdfEvaluacion(compacto: true)));
    }
}

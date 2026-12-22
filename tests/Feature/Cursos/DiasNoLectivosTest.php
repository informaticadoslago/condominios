<?php

namespace Tests\Feature\Cursos;

use App\Livewire\Cursos\Formulario as CursoFormulario;
use App\Livewire\Cursos\Lista as CursosLista;
use App\Livewire\DiasNoLectivos\Formulario;
use App\Livewire\DiasNoLectivos\Lista;
use App\Models\Curso;
use App\Models\DiaNoLectivo;
use App\Models\Horario;
use App\Models\TipoHorario;
use App\Services\Horarios\HorarioEliminador;
use App\Services\Horarios\HorarioExportador;
use App\Services\Horarios\ImportadorZipHorario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DiasNoLectivosTest extends TestCase
{
    use RefreshDatabase;

    private Horario $horario;

    private Curso $curso;

    protected function setUp(): void
    {
        parent::setUp();

        $this->horario = Horario::create(['nombre' => 'Profesor', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->curso = Curso::create([
            'horario_id'   => $this->horario->id,
            'nombre'       => '2026/2027',
            'fecha_inicio' => '2026-09-15',
            'fecha_fin'    => '2027-06-22',
            'estado_id'    => Curso::ESTADO_ACTIVO,
        ]);

        session(['horario_actual_id' => $this->horario->id]);
    }

    private function periodo(string $inicio, string $fin, string $descripcion = 'Festivo', ?Curso $curso = null)
    {
        return Livewire::test(Formulario::class, ['cursoId' => ($curso ?? $this->curso)->id])
            ->call('crear')
            ->set('fecha_inicio', $inicio)
            ->set('fecha_fin', $fin)
            ->set('descripcion', $descripcion)
            ->call('guardar');
    }

    public function test_la_pantalla_solo_existe_en_cursos_del_horario_abierto_de_profesor(): void
    {
        $this->periodo('2026-12-08', '2026-12-08', 'Inmaculada')->assertHasNoErrors();

        Livewire::test(CursosLista::class)->assertSeeHtml('id="btn-dias-no-lectivos-curso-'.$this->curso->id.'"');
        Livewire::test(Lista::class, ['curso' => $this->curso])->assertSee('Inmaculada')->assertSee('08/12/2026');

        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        session(['horario_actual_id' => $otro->id]);
        Livewire::test(Lista::class, ['curso' => $this->curso])->assertStatus(404);

        session(['horario_actual_id' => $this->horario->id]);
        $this->horario->update(['tipo_horario_id' => TipoHorario::ALUMNO]);
        // fresh(): el modelo de arriba ya tiene cargado el horario cuando era de profesor.
        Livewire::test(Lista::class, ['curso' => $this->curso->fresh()])->assertStatus(404);
    }

    public function test_hasta_se_rellena_con_desde_si_esta_vacio_o_queda_antes(): void
    {
        $formulario = Livewire::test(Formulario::class, ['cursoId' => $this->curso->id])
            ->call('crear')
            ->set('fecha_inicio', '2026-12-23')
            ->assertSet('fecha_fin', '2026-12-23')
            ->set('fecha_fin', '2027-01-07')
            // Con hasta ya puesto y posterior, cambiar desde no lo toca.
            ->set('fecha_inicio', '2026-12-22')
            ->assertSet('fecha_fin', '2027-01-07')
            // Si desde pasa de hasta, hasta se iguala.
            ->set('fecha_inicio', '2027-01-10')
            ->assertSet('fecha_fin', '2027-01-10');

        // Sin tocar hasta, un festivo de un día se guarda tal cual.
        $formulario->call('crear')
            ->set('fecha_inicio', '2026-10-12')
            ->set('descripcion', 'Fiesta Nacional')
            ->call('guardar')
            ->assertHasNoErrors();

        $periodo = DiaNoLectivo::sole();
        $this->assertSame('2026-10-12', $periodo->fecha_inicio->toDateString());
        $this->assertSame('2026-10-12', $periodo->fecha_fin->toDateString());
    }

    public function test_los_periodos_caen_dentro_del_curso_y_no_se_solapan(): void
    {
        $this->periodo('2026-12-23', '2027-01-07', 'Navidad')->assertHasNoErrors();
        $this->periodo('2026-12-08', '2026-12-08', 'Inmaculada')->assertHasNoErrors();

        // Solapes: un día dentro, el borde de inicio, el de fin y uno que lo envuelve.
        $this->periodo('2026-12-31', '2026-12-31')->assertHasErrors(['fecha_inicio']);
        $this->periodo('2026-12-20', '2026-12-23')->assertHasErrors(['fecha_inicio']);
        $this->periodo('2027-01-07', '2027-01-10')->assertHasErrors(['fecha_inicio']);
        $this->periodo('2026-12-01', '2027-01-31')->assertHasErrors(['fecha_inicio']);

        // Fuera del curso, por delante y por detrás (también un día antes del inicio).
        $this->periodo('2026-09-14', '2026-09-15')->assertHasErrors(['fecha_inicio']);
        $this->periodo('2027-06-22', '2027-06-23')->assertHasErrors(['fecha_inicio']);

        // Hasta antes que desde, o sin descripción.
        $this->periodo('2027-03-20', '2027-03-19')->assertHasErrors(['fecha_fin']);
        $this->periodo('2027-03-19', '2027-03-19', '')->assertHasErrors(['descripcion']);

        // Los primeros y últimos días del curso sí valen.
        $this->periodo('2026-09-15', '2026-09-15')->assertHasNoErrors();
        $this->periodo('2027-06-22', '2027-06-22')->assertHasNoErrors();

        $this->assertSame(4, DiaNoLectivo::count());

        // Modificar un periodo no choca consigo mismo, pero sí con los demás.
        $navidad = DiaNoLectivo::where('descripcion', 'Navidad')->value('id');
        Livewire::test(Formulario::class, ['cursoId' => $this->curso->id])
            ->call('editar', $navidad)
            ->set('fecha_fin', '2027-01-08')
            ->call('guardar')
            ->assertHasNoErrors();
        Livewire::test(Formulario::class, ['cursoId' => $this->curso->id])
            ->call('editar', $navidad)
            ->set('fecha_inicio', '2026-12-08')
            ->call('guardar')
            ->assertHasErrors(['fecha_inicio']);

        $this->assertSame('2027-01-08', DiaNoLectivo::find($navidad)->fecha_fin->toDateString());
    }

    public function test_los_periodos_de_otro_curso_no_cuentan_ni_se_tocan(): void
    {
        $siguiente = Curso::create([
            'horario_id'   => $this->horario->id,
            'nombre'       => '2027/2028',
            'fecha_inicio' => '2027-09-15',
            'fecha_fin'    => '2028-06-22',
            'estado_id'    => Curso::ESTADO_ACTIVO,
        ]);
        $this->periodo('2026-10-12', '2026-10-12', 'Del primero')->assertHasNoErrors();
        $this->periodo('2027-10-12', '2027-10-12', 'Del segundo', $siguiente)->assertHasNoErrors();
        $delSegundo = DiaNoLectivo::where('curso_id', $siguiente->id)->value('id');

        // Desde el primer curso, el del segundo ni se edita ni se borra.
        Livewire::test(Formulario::class, ['cursoId' => $this->curso->id])
            ->call('editar', $delSegundo)
            ->assertSet('itemId', null);
        Livewire::test(Lista::class, ['curso' => $this->curso])->call('borrar', $delSegundo);
        $this->assertTrue(DiaNoLectivo::whereKey($delSegundo)->exists());

        // Con otro horario abierto, el formulario no guarda en este curso.
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        session(['horario_actual_id' => $otro->id]);
        $this->periodo('2026-11-02', '2026-11-02');
        $this->assertSame(2, DiaNoLectivo::count());
    }

    public function test_borrar_con_confirmacion(): void
    {
        $this->periodo('2026-12-08', '2026-12-08', 'Inmaculada');
        $periodo = DiaNoLectivo::sole();

        Livewire::test(Lista::class, ['curso' => $this->curso])
            ->call('confirmarBorrar', $periodo->id)
            ->assertDispatched('swalConfirm');
        $this->assertTrue(DiaNoLectivo::whereKey($periodo->id)->exists());

        Livewire::test(Lista::class, ['curso' => $this->curso])->call('borrar', $periodo->id);
        $this->assertSame(0, DiaNoLectivo::count());
    }

    public function test_el_curso_no_se_encoge_dejando_fuera_un_periodo(): void
    {
        $this->periodo('2026-09-15', '2026-09-15', 'Primer día');
        $this->periodo('2027-06-21', '2027-06-22', 'Últimos días');

        Livewire::test(CursoFormulario::class)
            ->call('editar', $this->curso->id)
            ->set('fecha_inicio', '2026-09-16')
            ->call('guardar')
            ->assertHasErrors(['fecha_inicio']);
        Livewire::test(CursoFormulario::class)
            ->call('editar', $this->curso->id)
            ->set('fecha_fin', '2027-06-21')
            ->call('guardar')
            ->assertHasErrors(['fecha_inicio']);

        $this->assertSame('2026-09-15', $this->curso->fresh()->fecha_inicio->toDateString());
        $this->assertSame('2027-06-22', $this->curso->fresh()->fecha_fin->toDateString());

        // Agrandarlo sí se puede.
        Livewire::test(CursoFormulario::class)
            ->call('editar', $this->curso->id)
            ->set('fecha_inicio', '2026-09-01')
            ->call('guardar')
            ->assertHasNoErrors();
    }

    public function test_se_van_con_el_curso_y_el_zip_y_el_borrado_del_horario_los_llevan(): void
    {
        Storage::fake('coms');
        Storage::fake('local');

        $this->periodo('2026-12-23', '2027-01-07', 'Navidad');

        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = Horario::where('id', '!=', $this->horario->id)->firstOrFail();
        $cursoCopia = Curso::where('horario_id', $copia->id)->sole();
        $periodoCopia = $cursoCopia->diasNoLectivos()->sole();
        $this->assertSame('Navidad', $periodoCopia->descripcion);
        $this->assertSame('2026-12-23', $periodoCopia->fecha_inicio->toDateString());
        $this->assertSame('2027-01-07', $periodoCopia->fecha_fin->toDateString());

        app(HorarioEliminador::class)->eliminar($this->horario);

        $this->assertSame(1, DiaNoLectivo::count());
        $this->assertSame($cursoCopia->id, DiaNoLectivo::sole()->curso_id);

        // El borrado definitivo del curso (Mayús+clic) se los lleva.
        session(['horario_actual_id' => $copia->id]);
        Livewire::test(CursosLista::class)->call('ejecutarEliminarFisico', $cursoCopia->id);
        $this->assertSame(0, Curso::count());
        $this->assertSame(0, DiaNoLectivo::count());
    }
}

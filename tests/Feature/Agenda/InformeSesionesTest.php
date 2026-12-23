<?php

namespace Tests\Feature\Agenda;

use App\Livewire\Asignaturas\InformeSesiones;
use App\Livewire\Asignaturas\Lista as AsignaturasLista;
use App\Models\AgendaDia;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\DiaNoLectivo;
use App\Models\Horario;
use App\Models\HorarioSesion;
use App\Models\TipoHorario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class InformeSesionesTest extends TestCase
{
    use RefreshDatabase;

    private Horario $horario;
    private Asignatura $mates;
    private Asignatura $fisica;

    protected function setUp(): void
    {
        parent::setUp();

        // Lunes 21/12/2026.
        $this->travelTo('2026-12-21 10:00:00');

        $this->horario = Horario::create(['nombre' => 'Profesor', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->mates = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Matemáticas', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $this->fisica = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Física', 'estado_id' => Asignatura::ESTADO_ACTIVO]);

        // Matemáticas: lunes dos sesiones, miércoles una y viernes dos (5 a la semana).
        foreach ([[1, 1], [1, 2], [3, 3], [5, 1], [5, 2]] as [$dia, $numero]) {
            $this->sesion($this->mates, $dia, $numero);
        }

        // Física: el martes una (1 a la semana).
        $this->sesion($this->fisica, 2, 1);

        session(['horario_actual_id' => $this->horario->id]);
    }

    private function sesion(Asignatura $asignatura, int $dia, int $numero): void
    {
        HorarioSesion::create([
            'horario_id'    => $this->horario->id,
            'dia_semana'    => $dia,
            'sesion_numero' => $numero,
            'asignatura_id' => $asignatura->id,
        ]);
    }

    private function apunte(Asignatura $asignatura, string $fecha, int $sesiones, ?string $realizado, ?string $previsto = null): void
    {
        AgendaDia::create([
            'asignatura_id' => $asignatura->id,
            'fecha'         => $fecha,
            'sesiones'      => $sesiones,
            'previsto'      => $previsto,
            'realizado'     => $realizado,
        ]);
    }

    private function curso(): Curso
    {
        return Curso::create([
            'horario_id'   => $this->horario->id,
            'nombre'       => '2026-2027',
            'fecha_inicio' => '2026-09-01',
            'fecha_fin'    => '2027-06-30',
            'estado_id'    => Curso::ESTADO_ACTIVO,
        ]);
    }

    /** [nombre de la asignatura => [disponibles, consumidas, totales]] de lo que se ve. */
    private function filas($informe): array
    {
        $filas = [];

        foreach ($informe->viewData('filas') as $fila) {
            $filas[$fila['asignatura']->nombre] = [$fila['disponibles'], $fila['consumidas'], $fila['totales']];
        }

        return $filas;
    }

    /** Si el desplegable de la asignatura lleva el atributo disabled (no la clase disabled:…). */
    private function filtroBloqueado($informe): bool
    {
        $this->assertSame(1, preg_match('/<select [^>]*id="informe-sesiones-asignatura"[^>]*>/', $informe->html(), $etiqueta));

        return (bool) preg_match('/\sdisabled(?=[\s>=])/', $etiqueta[0]);
    }

    private function abrirTodas(string $desde, string $hasta)
    {
        return Livewire::test(InformeSesiones::class)
            ->call('mostrar')
            ->set('desde', $desde)
            ->set('hasta', $hasta);
    }

    public function test_los_botones_solo_en_horarios_de_profesor(): void
    {
        Livewire::test(AsignaturasLista::class)
            ->assertSeeHtml('id="btn-informe-sesiones"')
            ->assertSeeHtml('id="btn-sesiones-asignatura-'.$this->mates->id.'"');

        $this->horario->update(['tipo_horario_id' => TipoHorario::ALUMNO]);

        Livewire::test(AsignaturasLista::class)
            ->assertDontSeeHtml('id="btn-informe-sesiones"')
            ->assertDontSeeHtml('id="btn-sesiones-asignatura-'.$this->mates->id.'"');

        Livewire::test(InformeSesiones::class)
            ->call('mostrar')
            ->assertSet('abrir', false)
            ->call('mostrar', $this->mates->id)
            ->assertSet('abrir', false);
    }

    public function test_se_abre_con_las_fechas_del_curso_actual_y_sin_curso_de_hoy_al_domingo(): void
    {
        Livewire::test(InformeSesiones::class)
            ->call('mostrar')
            ->assertSet('abrir', true)
            ->assertSet('desde', '2026-12-21')
            ->assertSet('hasta', '2026-12-27');

        $this->curso();

        Livewire::test(InformeSesiones::class)
            ->call('mostrar')
            ->assertSet('desde', '2026-09-01')
            ->assertSet('hasta', '2027-06-30');
    }

    public function test_totales_consumidas_y_disponibles_entre_las_dos_fechas(): void
    {
        $this->apunte($this->mates, '2026-12-21', 2, 'Tema 1');
        // Solo previsto: no está consumida.
        $this->apunte($this->mates, '2026-12-23', 1, null, 'Tema 2');
        // Apuntado con 3 sesiones: mandan las guardadas, no la del horario semanal.
        $this->apunte($this->mates, '2026-12-30', 3, 'Tema 2');
        // Fuera de las fechas: no cuenta.
        $this->apunte($this->mates, '2027-01-08', 2, 'Tema 3');
        $this->apunte($this->fisica, '2026-12-22', 1, 'Tema 1');

        // Dos semanas: Matemáticas 5 + (2 + 3 + 2), Física 1 + 1.
        $informe = $this->abrirTodas('2026-12-21', '2027-01-03');

        $this->assertSame([
            'Física'      => [1, 1, 2],
            'Matemáticas' => [7, 5, 12],
        ], $this->filas($informe));

        $informe->assertSeeHtml('id="informe-sesiones-total"')
            ->assertSee('No lectivos: 0 días');
        $this->assertMatchesRegularExpression(
            '/id="informe-sesiones-total">\s*<td[^>]*>Total<\/td>\s*<td[^>]*>8<\/td>\s*<td[^>]*>6<\/td>\s*<td[^>]*>14<\/td>/',
            $informe->html(),
        );

        // Al mover las fechas se recalcula: solo la primera semana.
        $informe->set('hasta', '2026-12-27');

        $this->assertSame([
            'Física'      => [0, 1, 1],
            'Matemáticas' => [3, 2, 5],
        ], $this->filas($informe));
    }

    public function test_los_dias_no_lectivos_no_cuentan_y_se_dice_cuantos_hay(): void
    {
        $curso = $this->curso();
        DiaNoLectivo::create(['curso_id' => $curso->id, 'fecha_inicio' => '2026-12-24', 'fecha_fin' => '2027-01-06', 'descripcion' => 'Navidad']);

        $this->apunte($this->mates, '2026-12-21', 2, 'Tema 1');
        // Un día no lectivo con realizado no se consume.
        $this->apunte($this->mates, '2026-12-25', 2, 'Repaso');

        // Lectivos con clase: Matemáticas el 21 (2) y el 23 (1); Física el 22 (1).
        // No lectivos del 24/12 al 03/01: 11 días.
        $informe = $this->abrirTodas('2026-12-21', '2027-01-03');

        $this->assertSame([
            'Física'      => [1, 0, 1],
            'Matemáticas' => [1, 2, 3],
        ], $this->filas($informe));
        $informe->assertSee('No lectivos: 11 días');

        $informe->set('desde', '2026-12-24')->set('hasta', '2026-12-24');
        $informe->assertSee('No lectivos: 1 día');
    }

    public function test_se_filtra_por_una_asignatura_o_por_todas(): void
    {
        $informe = $this->abrirTodas('2026-12-21', '2026-12-27')
            ->set('asignaturaId', $this->mates->id);

        $this->assertSame(['Matemáticas' => [5, 0, 5]], $this->filas($informe));
        $informe->assertDontSeeHtml('id="informe-sesiones-total"');

        $informe->set('asignaturaId', 0);

        $this->assertSame(['Física' => [1, 0, 1], 'Matemáticas' => [5, 0, 5]], $this->filas($informe));
        $informe->assertSeeHtml('id="informe-sesiones-total"');
    }

    public function test_desde_la_fila_de_una_asignatura_el_filtro_no_se_puede_quitar(): void
    {
        $informe = Livewire::test(InformeSesiones::class)
            ->call('mostrar', $this->mates->id)
            ->assertSet('asignaturaFija', $this->mates->id)
            ->set('desde', '2026-12-21')
            ->set('hasta', '2026-12-27');

        $this->assertSame(['Matemáticas' => [5, 0, 5]], $this->filas($informe));
        $this->assertTrue($this->filtroBloqueado($informe));
        $informe->assertDontSeeHtml('<option value="0">');

        // Aunque se cambie el filtro a mano, sigue siendo esa asignatura.
        $informe->set('asignaturaId', 0);
        $this->assertSame(['Matemáticas' => [5, 0, 5]], $this->filas($informe));

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $informe->set('asignaturaFija', null);
    }

    public function test_abierto_desde_el_boton_el_filtro_se_puede_cambiar(): void
    {
        $informe = $this->abrirTodas('2026-12-21', '2026-12-27')->assertSet('asignaturaFija', null);

        $this->assertFalse($this->filtroBloqueado($informe));
        $informe->assertSeeHtml('<option value="0">');
    }

    public function test_las_asignaturas_de_otro_horario_no_se_ven(): void
    {
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $ajena = Asignatura::create(['horario_id' => $otro->id, 'nombre' => 'Química', 'estado_id' => Asignatura::ESTADO_ACTIVO]);

        Livewire::test(InformeSesiones::class)
            ->call('mostrar', $ajena->id)
            ->assertSet('abrir', false);

        $informe = $this->abrirTodas('2026-12-21', '2026-12-27')->set('asignaturaId', $ajena->id);

        $this->assertSame([], $this->filas($informe));
        $informe->assertDontSee('Química');
    }

    public function test_las_fechas(): void
    {
        $informe = $this->abrirTodas('2026-12-21', '2026-12-27');

        // Desde después de hasta: hasta se pone igual.
        $informe->set('desde', '2026-12-28')->assertSet('hasta', '2026-12-28')->assertHasNoErrors();

        // Hasta antes de desde: error y no se cuenta nada.
        $informe->set('hasta', '2026-12-20')->assertHasErrors('hasta');
        $this->assertSame([], $this->filas($informe));

        // Sin desde: error.
        $informe->set('hasta', '2026-12-31')->set('desde', '')->assertHasErrors('desde');
        $this->assertSame([], $this->filas($informe));

        // Más de dos años: error.
        $informe->set('desde', '0202-12-21')->set('hasta', '2026-12-27')->assertHasErrors('hasta');
        $this->assertSame([], $this->filas($informe));

        // Con las fechas bien, vuelve a contar.
        $informe->set('desde', '2026-12-21')->assertHasNoErrors();
        $this->assertCount(2, $this->filas($informe));
    }
}

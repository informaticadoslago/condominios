<?php

namespace Tests\Feature\Cursos;

use App\Livewire\DiasNoLectivos\ImportarExportar;
use App\Livewire\DiasNoLectivos\Lista;
use App\Models\Curso;
use App\Models\DiaNoLectivo;
use App\Models\Horario;
use App\Models\TipoHorario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DiasNoLectivosImportarExportarTest extends TestCase
{
    use RefreshDatabase;

    private Horario $horario;

    private Curso $curso;

    protected function setUp(): void
    {
        parent::setUp();

        $this->horario = Horario::create(['nombre' => 'Profesor', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->curso = $this->curso($this->horario, '2026/2027');

        session(['horario_actual_id' => $this->horario->id]);
    }

    private function curso(Horario $horario, string $nombre): Curso
    {
        return Curso::create([
            'horario_id'   => $horario->id,
            'nombre'       => $nombre,
            'fecha_inicio' => '2026-09-15',
            'fecha_fin'    => '2027-06-22',
            'estado_id'    => Curso::ESTADO_ACTIVO,
        ]);
    }

    private function periodo(string $inicio, string $fin, string $descripcion, ?Curso $curso = null): DiaNoLectivo
    {
        return DiaNoLectivo::create(['curso_id' => ($curso ?? $this->curso)->id, 'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'descripcion' => $descripcion]);
    }

    /** Los periodos del curso como [inicio, fin, descripción], por fecha. */
    private function periodos(?Curso $curso = null): array
    {
        return DiaNoLectivo::where('curso_id', ($curso ?? $this->curso)->id)->orderBy('fecha_inicio')->get()
            ->map(fn ($p) => [$p->fecha_inicio->toDateString(), $p->fecha_fin->toDateString(), $p->descripcion])
            ->all();
    }

    private function importar(string $json, string $modo = ImportarExportar::COMBINAR)
    {
        return Livewire::test(ImportarExportar::class, ['cursoId' => $this->curso->id])
            ->call('abrirImportar')
            ->set('json', $json)
            ->set('modo', $modo)
            ->call('importar');
    }

    public function test_el_menu_de_la_lista_tiene_importar_y_exportar(): void
    {
        Livewire::test(Lista::class, ['curso' => $this->curso])
            ->assertSeeHtml('id="btn-menu-dias-no-lectivos"')
            ->assertSeeHtml('id="opcion-importar-dias-no-lectivos"')
            ->assertSeeHtml('id="opcion-exportar-dias-no-lectivos"')
            ->assertSeeLivewire(ImportarExportar::class);
    }

    public function test_exportar_da_todos_los_periodos_del_curso_en_json(): void
    {
        $this->periodo('2026-12-23', '2027-01-07', 'Navidad «larga»');
        $this->periodo('2026-10-12', '2026-10-12', 'Fiesta Nacional');
        $this->periodo('2026-11-02', '2026-11-02', 'Otro curso', $this->curso($this->horario, 'Otro'));

        $componente = Livewire::test(ImportarExportar::class, ['cursoId' => $this->curso->id])
            ->call('exportar')
            ->assertSet('verExportar', true)
            ->assertSet('nombreFichero', 'dias-no-lectivos-2026-2027.json');

        $this->assertSame([
            ['fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-12', 'descripcion' => 'Fiesta Nacional'],
            ['fecha_inicio' => '2026-12-23', 'fecha_fin' => '2027-01-07', 'descripcion' => 'Navidad «larga»'],
        ], json_decode($componente->get('jsonExportado'), true));
        $this->assertStringContainsString('«larga»', $componente->get('jsonExportado'));
        $componente->assertSeeHtml('id="btn-copiar-dias-no-lectivos"')->assertSeeHtml('id="btn-guardar-dias-no-lectivos"');
    }

    public function test_lo_exportado_se_importa_en_otro_curso_tal_cual(): void
    {
        $this->periodo('2026-12-23', '2027-01-07', 'Navidad');
        $this->periodo('2026-10-12', '2026-10-12', 'Fiesta Nacional');
        $json = Livewire::test(ImportarExportar::class, ['cursoId' => $this->curso->id])->call('exportar')->get('jsonExportado');

        $original = $this->periodos();
        $this->curso = $this->curso($this->horario, 'Nuevo');
        $this->importar($json)->assertSet('errores', [])->assertSet('verImportar', false)->assertDispatched('dia-no-lectivo-guardado');

        $this->assertSame($original, $this->periodos());
    }

    public function test_combinar_anade_y_salta_los_identicos(): void
    {
        $this->periodo('2026-10-12', '2026-10-12', 'Fiesta Nacional');

        $this->importar(json_encode([
            ['fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-12', 'descripcion' => 'Fiesta Nacional'],
            ['fecha_inicio' => '2026-12-08', 'fecha_fin' => '2026-12-08', 'descripcion' => '  Inmaculada  '],
        ]))->assertSet('errores', [])->assertDispatched('toast-success');

        $this->assertSame([
            ['2026-10-12', '2026-10-12', 'Fiesta Nacional'],
            ['2026-12-08', '2026-12-08', 'Inmaculada'],
        ], $this->periodos());
    }

    public function test_combinar_no_importa_nada_si_uno_se_solapa_con_los_que_hay(): void
    {
        $this->periodo('2026-12-23', '2027-01-07', 'Navidad');

        $componente = $this->importar(json_encode([
            ['fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-12', 'descripcion' => 'Fiesta Nacional'],
            ['fecha_inicio' => '2027-01-07', 'fecha_fin' => '2027-01-08', 'descripcion' => 'Reyes largo'],
        ]))->assertSet('verImportar', true)->assertNotDispatched('dia-no-lectivo-guardado');

        $this->assertSame(['Periodo 2: se solapa con «Navidad» (23/12/2026 – 07/01/2027), que ya está en el curso.'], $componente->get('errores'));
        $componente->assertSeeHtml('id="dnl-errores-importar"');
        $this->assertSame([['2026-12-23', '2027-01-07', 'Navidad']], $this->periodos());
    }

    public function test_sustituir_pide_confirmacion_y_conserva_los_identicos(): void
    {
        $navidad = $this->periodo('2026-12-23', '2027-01-07', 'Navidad');
        $this->periodo('2026-10-12', '2026-10-12', 'Fiesta Nacional');
        $this->periodo('2027-03-19', '2027-03-19', 'San José');

        $componente = $this->importar(json_encode([
            ['fecha_inicio' => '2026-12-23', 'fecha_fin' => '2027-01-07', 'descripcion' => 'Navidad'],
            // Se solaparía con San José, pero San José se borra: no es un error.
            ['fecha_inicio' => '2027-03-18', 'fecha_fin' => '2027-03-19', 'descripcion' => 'Fallas'],
        ]), ImportarExportar::SUSTITUIR)
            ->assertSet('errores', [])
            ->assertDispatched('swalConfirm', fn ($nombre, $params) => $params[0]['confirmCallback'] === 'ejecutarImportarDiasNoLectivos'
                && $params[0]['text'] === 'Se borrarán 2 periodos del curso que no están en el texto.')
            ->assertNotDispatched('dia-no-lectivo-guardado');

        // Hasta confirmar no cambia nada.
        $this->assertCount(3, $this->periodos());

        $componente->call('ejecutarImportar', $this->curso->id)->assertDispatched('dia-no-lectivo-guardado');
        $this->assertSame([
            ['2026-12-23', '2027-01-07', 'Navidad'],
            ['2027-03-18', '2027-03-19', 'Fallas'],
        ], $this->periodos());
        // El idéntico se ha conservado, no se ha borrado y vuelto a crear.
        $this->assertTrue(DiaNoLectivo::whereKey($navidad->id)->exists());
    }

    public function test_sustituir_sin_nada_que_borrar_importa_sin_preguntar(): void
    {
        $this->periodo('2026-10-12', '2026-10-12', 'Fiesta Nacional');

        $this->importar(json_encode([
            ['fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-12', 'descripcion' => 'Fiesta Nacional'],
            ['fecha_inicio' => '2026-12-08', 'fecha_fin' => '2026-12-08', 'descripcion' => 'Inmaculada'],
        ]), ImportarExportar::SUSTITUIR)->assertNotDispatched('swalConfirm')->assertDispatched('dia-no-lectivo-guardado');

        $this->assertCount(2, $this->periodos());
    }

    public function test_los_errores_de_cada_periodo_y_no_se_importa_nada(): void
    {
        $this->importar(json_encode([
            ['fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-12', 'descripcion' => 'Bueno'],
            ['fecha_inicio' => '2027-02-30', 'fecha_fin' => '12/03/2027', 'descripcion' => ''],
            ['fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-09', 'descripcion' => str_repeat('x', 101)],
            'texto suelto',
        ]))->assertSet('errores', [
            'Periodo 2: fecha_inicio no es una fecha válida (aaaa-mm-dd).',
            'Periodo 2: fecha_fin no es una fecha válida (aaaa-mm-dd).',
            'Periodo 2: falta la descripción.',
            'Periodo 3: la descripción pasa de 100 caracteres.',
            'Periodo 3: fecha_fin es anterior a fecha_inicio.',
            'Periodo 4: tiene que ser un objeto con fecha_inicio, fecha_fin y descripcion.',
        ]);

        $this->assertSame([], $this->periodos());
    }

    public function test_se_importan_periodos_fuera_de_las_fechas_del_curso(): void
    {
        // El curso va del 15/09/2026 al 22/06/2027.
        $this->importar(json_encode([
            ['fecha_inicio' => '2026-09-08', 'fecha_fin' => '2026-09-08', 'descripcion' => 'Antes del curso'],
            ['fecha_inicio' => '2027-06-20', 'fecha_fin' => '2027-06-30', 'descripcion' => 'Medio fuera'],
        ]))->assertSet('errores', [])->assertDispatched('dia-no-lectivo-guardado');

        $this->assertSame([
            ['2026-09-08', '2026-09-08', 'Antes del curso'],
            ['2027-06-20', '2027-06-30', 'Medio fuera'],
        ], $this->periodos());
    }

    public function test_los_del_texto_no_se_solapan_entre_si(): void
    {
        $this->importar(json_encode([
            ['fecha_inicio' => '2026-12-23', 'fecha_fin' => '2027-01-07', 'descripcion' => 'Navidad'],
            ['fecha_inicio' => '2027-01-06', 'fecha_fin' => '2027-01-06', 'descripcion' => 'Reyes'],
            ['fecha_inicio' => '2026-12-23', 'fecha_fin' => '2027-01-07', 'descripcion' => 'Navidad'],
        ]))->assertSet('errores', [
            'Periodo 2: se solapa con el periodo 1 del texto.',
            'Periodo 3: se solapa con el periodo 1 del texto.',
            'Periodo 3: se solapa con el periodo 2 del texto.',
        ]);

        $this->assertSame([], $this->periodos());
    }

    public function test_texto_vacio_mal_formado_o_que_no_es_una_lista(): void
    {
        $this->importar('  ')->assertSet('errores', ['Pegue el JSON o lea un fichero.']);
        $this->importar('[{"fecha_inicio": ')->assertSet('errores', ['El texto no es un JSON válido.']);
        $this->importar('{"fecha_inicio": "2026-10-12"}')->assertSet('errores', ['El JSON tiene que ser una lista de periodos, entre corchetes [ ].']);
        $this->importar('[]')->assertSet('errores', ['El JSON no trae ningún periodo.']);

        $this->assertSame([], $this->periodos());
    }

    public function test_no_toca_cursos_de_otro_horario(): void
    {
        $json = json_encode([['fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-12', 'descripcion' => 'Fiesta Nacional']]);
        $componente = Livewire::test(ImportarExportar::class, ['cursoId' => $this->curso->id])
            ->call('abrirImportar')
            ->set('json', $json)
            ->set('modo', ImportarExportar::SUSTITUIR);
        $this->periodo('2026-12-08', '2026-12-08', 'Inmaculada');

        // Con otro horario abierto (otra pestaña), ni importa, ni borra, ni exporta.
        $otro = Horario::create(['nombre' => 'Otro', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        session(['horario_actual_id' => $otro->id]);

        $componente->call('importar')->call('ejecutarImportar', $this->curso->id)->call('exportar')
            ->assertNotDispatched('dia-no-lectivo-guardado')
            ->assertSet('verExportar', false);
        $this->assertSame([['2026-12-08', '2026-12-08', 'Inmaculada']], $this->periodos());

        // El curso no se puede cambiar desde el navegador.
        session(['horario_actual_id' => $this->horario->id]);
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $componente->set('cursoId', $this->curso->id + 1);
    }
}

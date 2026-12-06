<?php

namespace Tests\Feature\Pruebas;

use App\Livewire\Pruebas\Formulario;
use App\Livewire\Pruebas\Moodle;
use App\Livewire\Pruebas\Notas;
use App\Models\Alumno;
use App\Models\Asignatura;
use App\Models\AsignaturaAlumno;
use App\Models\Curso;
use App\Models\Evaluacion;
use App\Models\Horario;
use App\Models\Prueba;
use App\Models\PruebaAlumno;
use App\Models\PruebaHojaMoodle;
use App\Models\PruebaNota;
use App\Models\TipoHorario;
use App\Services\Horarios\HojaMoodle;
use App\Services\Horarios\HorarioEliminador;
use App\Services\Horarios\HorarioExportador;
use App\Services\Horarios\ImportadorZipHorario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MoodleTest extends TestCase
{
    use RefreshDatabase;

    private Horario $horario;
    private Asignatura $asignatura;
    private Prueba $prueba;
    private AsignaturaAlumno $ana;
    private AsignaturaAlumno $luis;
    private AsignaturaAlumno $juan;

    /** Cabecera de la hoja de calificaciones de una tarea, como la descarga Moodle en gallego. */
    private const CABECERA = 'Identificador,"Nome completo","Enderezo de correo",Departamento,Estado,Cualificación,"Cualificación máxima","A cualificación pode seren cambiada","Última modificación (entrega)","Última modificación (cualificación)",Comentarios';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 10:00:00');

        $this->horario = Horario::create(['nombre' => 'Profesor', 'tipo_horario_id' => TipoHorario::PROFESOR, 'duracion_sesion_minutos' => 50]);
        $this->asignatura = Asignatura::create(['horario_id' => $this->horario->id, 'nombre' => 'Despliegue', 'estado_id' => Asignatura::ESTADO_ACTIVO]);
        $curso = Curso::create(['horario_id' => $this->horario->id, 'nombre' => '2026/2027', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2027-06-30', 'estado_id' => 1]);
        $evaluacion = Evaluacion::create(['curso_id' => $curso->id, 'nombre' => '1ª', 'fecha_inicio' => '2026-09-01', 'fecha_fin' => '2026-12-20', 'estado_id' => 1]);

        $this->ana = $this->alumno('Ana', 'García', 'López');
        $this->luis = $this->alumno('Luis', 'Pérez', 'Gómez');
        $this->juan = $this->alumno('Juan Manuel', 'Suárez', 'Ríos');

        session(['horario_actual_id' => $this->horario->id]);

        Livewire::test(Formulario::class, ['asignaturaId' => $this->asignatura->id])
            ->call('crear', $evaluacion->id)
            ->set('nombre', 'Tarea 1')
            ->set('fecha', '2026-10-10')
            ->set('puntuacion_maxima', '40')
            ->set('peso', '20')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->prueba = Prueba::sole();
    }

    private function alumno(string $nombre, string $apellido1, string $apellido2): AsignaturaAlumno
    {
        $alumno = Alumno::create(['horario_id' => $this->horario->id, 'nombre' => $nombre, 'apellido1' => $apellido1, 'apellido2' => $apellido2, 'fecha_nacimiento' => '2008-01-01']);

        return AsignaturaAlumno::create(['asignatura_id' => $this->asignatura->id, 'alumno_id' => $alumno->id, 'grupo' => 'A', 'estado_id' => 1]);
    }

    /** Una hoja con una línea por participante: [número, nombre, nota, comentario]. */
    private function hoja(array $participantes): string
    {
        $lineas = [self::CABECERA];
        foreach ($participantes as [$numero, $nombre, $nota, $comentario]) {
            $lineas[] = "Participante{$numero},\"{$nombre}\",correo{$numero}@example.com,,\"Entregado para cualificacións -  - \",\"{$nota}\",\"10,00\",Si,-,-,\"{$comentario}\"";
        }

        return implode("\n", $lineas)."\n";
    }

    private function moodle(string $hoja)
    {
        return Livewire::test(Moodle::class, ['pruebaId' => $this->prueba->id])
            ->call('abrirModal', 'importar')
            ->set('fichero', UploadedFile::fake()->createWithContent('Cualificacións-Tarea 1.csv', $hoja));
    }

    /** [número => [alumno emparejado (id del apunte) o null, error]] de la revisión. */
    private function emparejados($componente): array
    {
        return collect($componente->get('filas'))->mapWithKeys(fn (array $f) => [$f['participante'] => [$f['apunte_id'], $f['error']]])->all();
    }

    public function test_lee_la_hoja_de_calificaciones(): void
    {
        $hoja = app(HojaMoodle::class)->leer("\xEF\xBB\xBF".$this->hoja([
            [297035, 'Ana García López', '', ''],
            [297053, 'Luis Pérez Gómez', '7,25', '<p>Bien</p>'],
        ]));

        $this->assertTrue($hoja['comentarios']);
        $this->assertSame([
            ['participante' => 297035, 'nombre' => 'Ana García López', 'nota' => null, 'maxima' => 10.0, 'comentario' => ''],
            ['participante' => 297053, 'nombre' => 'Luis Pérez Gómez', 'nota' => 7.25, 'maxima' => 10.0, 'comentario' => '<p>Bien</p>'],
        ], $hoja['filas']);

        // Sin identificador o sin nota no es una hoja de calificaciones.
        $this->assertNull(app(HojaMoodle::class)->leer("Apelidos,Nome,Cualificación\nGarcía,Ana,5\n"));
    }

    public function test_empareja_por_nombre_y_a_mano_y_trae_notas_y_comentarios(): void
    {
        $moodle = $this->moodle($hoja = $this->hoja([
            [100, 'Ana García López', '8,00', '<p>Muy <strong>bien</strong></p>'],
            [101, 'Luis Pérez Gómez', '', ''],
            [102, 'Juanma Suárez', '5,50', ''],
        ]));

        $this->assertSame([
            100 => [$this->ana->id, null],
            101 => [$this->luis->id, null],
            102 => [null, 'Sin emparejar'],
        ], $this->emparejados($moodle));

        // El que no casa por nombre se elige a mano.
        $moodle->set('elegidos.102', (string) $this->juan->id);
        $this->assertSame([$this->juan->id, null], $this->emparejados($moodle)[102]);

        // El mismo alumno en dos participantes: los dos en error.
        $moodle->set('elegidos.101', (string) $this->juan->id);
        $this->assertSame('El alumno está en más de un participante', $this->emparejados($moodle)[101][1]);
        $this->assertSame('El alumno está en más de un participante', $this->emparejados($moodle)[102][1]);
        $moodle->set('elegidos.101', (string) $this->luis->id);

        // Sin nada en la prueba, se importa de entrada; Luis no trae nada que importar.
        $this->assertSame([100 => true, 102 => true], $moodle->get('importarFila'));

        $moodle->call('importar')->assertDispatched('notas-importadas')->assertSet('abrir', false);

        // La hoja queda guardada tal cual, con su nombre.
        $guardada = PruebaHojaMoodle::where('prueba_id', $this->prueba->id)->sole();
        $this->assertSame(['Cualificacións-Tarea 1.csv', $hoja], [$guardada->fichero, $guardada->contenido]);

        // 8 sobre 10 son 32 sobre 40; el comentario, con sus etiquetas.
        $nota = PruebaNota::where('asignatura_alumno_id', $this->ana->id)->sole();
        $this->assertSame([32.0, 8.0], [$nota->nota, $nota->nota_sobre_10]);
        $this->assertSame(22.0, PruebaNota::where('asignatura_alumno_id', $this->juan->id)->sole()->nota);
        // Sin nota en Moodle, no se le pone ninguna.
        $this->assertFalse(PruebaNota::where('asignatura_alumno_id', $this->luis->id)->exists());

        $this->assertSame('<p>Muy <strong>bien</strong></p>', PruebaAlumno::where('asignatura_alumno_id', $this->ana->id)->sole()->comentario);
        $this->assertSame(
            [100 => $this->ana->id, 101 => $this->luis->id, 102 => $this->juan->id],
            PruebaAlumno::where('prueba_id', $this->prueba->id)->orderBy('participante_moodle')->pluck('asignatura_alumno_id', 'participante_moodle')->all()
        );
    }

    public function test_al_importar_se_elige_si_se_pisa_lo_de_la_prueba(): void
    {
        PruebaNota::create(['prueba_id' => $this->prueba->id, 'asignatura_alumno_id' => $this->ana->id, 'nota' => 20, 'nota_sobre_10' => 5]);
        PruebaAlumno::guardarComentario($this->prueba->id, $this->ana->id, '<p>Mío</p>');
        PruebaNota::create(['prueba_id' => $this->prueba->id, 'asignatura_alumno_id' => $this->luis->id, 'nota' => 24, 'nota_sobre_10' => 6]);

        $hoja = $this->hoja([
            [100, 'Ana García López', '8,00', '<p>De Moodle</p>'],
            // La misma nota que en la prueba: no hay nada que importar.
            [101, 'Luis Pérez Gómez', '6,00', ''],
            [102, 'Juan Manuel Suárez Ríos', '7,00', ''],
        ]);
        $moodle = $this->moodle($hoja);

        // Ana pisaría su nota y su comentario: sin marcar, y en ámbar.
        $this->assertSame([100 => false, 102 => true], $moodle->get('importarFila'));
        $fila = fn ($componente, $numero) => preg_match('#<tr wire:key="moodle-'.$numero.'".*?</tr>#s', $componente->html(), $m) ? $m[0] : '';
        $this->assertSame(2, substr_count($fila($moodle, 100), 'bg-amber-100'));
        $this->assertStringContainsString('id="chk-importar-100"', $fila($moodle, 100));
        $this->assertStringNotContainsString('bg-amber-100', $fila($moodle, 102));
        $this->assertStringNotContainsString('chk-importar-101', $fila($moodle, 101));
        $this->assertDoesNotMatchRegularExpression('#<input[^>]*id="chk-importar-todas"[^>]*checked#', $moodle->html());

        // La cabecera las marca y las desmarca todas.
        $moodle->call('marcarTodas', true)->assertSet('importarFila', [100 => true, 102 => true]);
        $this->assertMatchesRegularExpression('#<input[^>]*id="chk-importar-todas"[^>]*checked#', $moodle->html());
        $moodle->call('marcarTodas', false)->assertSet('importarFila', [100 => false, 102 => false]);

        // Solo Juan: Ana mantiene lo de la prueba.
        $moodle->set('importarFila.102', true)->call('importar');
        $this->assertSame([20.0, 28.0], [PruebaNota::where('asignatura_alumno_id', $this->ana->id)->sole()->nota, PruebaNota::where('asignatura_alumno_id', $this->juan->id)->sole()->nota]);
        $this->assertSame('<p>Mío</p>', PruebaAlumno::where('asignatura_alumno_id', $this->ana->id)->sole()->comentario);
        // Los números se guardan aunque la fila no se importe.
        $this->assertSame(3, PruebaAlumno::where('prueba_id', $this->prueba->id)->whereNotNull('participante_moodle')->count());

        // Otra vez la misma hoja: ya solo queda Ana, y marcada se importa.
        $moodle = $this->moodle($hoja)->assertSet('importarFila', [100 => false]);
        $moodle->set('importarFila.100', true)->call('importar');
        $this->assertSame(32.0, PruebaNota::where('asignatura_alumno_id', $this->ana->id)->sole()->nota);
        $this->assertSame('<p>De Moodle</p>', PruebaAlumno::where('asignatura_alumno_id', $this->ana->id)->sole()->comentario);
    }

    public function test_la_siguiente_vez_empareja_por_el_numero_guardado(): void
    {
        PruebaAlumno::create(['prueba_id' => $this->prueba->id, 'asignatura_alumno_id' => $this->juan->id, 'participante_moodle' => 102]);
        // Luis tiene el 105 en la prueba: aunque su nombre case con otro participante, ya es de aquel.
        PruebaAlumno::create(['prueba_id' => $this->prueba->id, 'asignatura_alumno_id' => $this->luis->id, 'participante_moodle' => 105]);

        $moodle = $this->moodle($this->hoja([
            [102, 'Juanma Suárez', '', ''],
            [103, 'Luis Pérez Gómez', '', ''],
            [105, 'Luis P.', '', ''],
        ]));

        $this->assertSame([
            102 => [$this->juan->id, null],
            103 => [null, 'Sin emparejar'],
            105 => [$this->luis->id, null],
        ], $this->emparejados($moodle));

        // Cambiado a mano, el número pasa al otro alumno al importar: Luis deja el 105 por el
        // 103, y el 102 de Juan pasa a Ana (Juan se queda sin número).
        $moodle->set('elegidos.105', '')->set('elegidos.103', (string) $this->luis->id)->set('elegidos.102', (string) $this->ana->id)->call('importar');
        $this->assertSame(
            [102 => $this->ana->id, 103 => $this->luis->id],
            PruebaAlumno::where('prueba_id', $this->prueba->id)->orderBy('participante_moodle')->pluck('asignatura_alumno_id', 'participante_moodle')->all()
        );

        // Una hoja con otros números (de otra tarea): los que tienen guardado un número que
        // no está en ella se buscan por nombre, y al importar se quedan con el nuevo.
        $moodle = $this->moodle($this->hoja([
            [200, 'Ana García López', '', ''],
            [201, 'Luis Pérez Gómez', '', ''],
            [202, 'Juanma Suárez', '', ''],
        ]));
        $this->assertSame([
            200 => [$this->ana->id, null],
            201 => [$this->luis->id, null],
            202 => [null, 'Sin emparejar'],
        ], $this->emparejados($moodle));

        $moodle->call('importar');
        $this->assertSame(
            [200 => $this->ana->id, 201 => $this->luis->id],
            PruebaAlumno::where('prueba_id', $this->prueba->id)->orderBy('participante_moodle')->pluck('asignatura_alumno_id', 'participante_moodle')->all()
        );
    }

    public function test_exporta_la_hoja_importada_con_las_notas_y_comentarios_de_la_prueba(): void
    {
        $marta = $this->alumno('Marta', 'Ríos', 'Vila');

        // Sin hoja importada no se exporta: la opción sale desactivada y no abre nada.
        $notas = fn () => Livewire::test(Notas::class, ['asignatura' => $this->asignatura, 'prueba' => $this->prueba]);
        $opcion = fn () => preg_match('#<(a|span)[^>]*id="opcion-moodle-exportar"#', $notas()->html(), $m) ? $m[1] : null;
        $this->assertSame('span', $opcion());
        Livewire::test(Moodle::class, ['pruebaId' => $this->prueba->id])->call('abrirModal', 'exportar')->assertSet('abrir', false);

        $this->moodle($this->hoja([
            [100, 'Ana García López', '', ''],
            [101, 'Luis Pérez Gómez', '', ''],
            [102, 'Juan Manuel Suárez Ríos', '6,00', '<p>De Moodle</p>'],
            [103, 'Nadie Que Conste', '', ''],
            [104, 'Marta Ríos Vila', '', '<p>Vieja</p>'],
        ]))->call('importar');
        $this->assertSame('a', $opcion());

        // Después de importar se califica en la prueba. Ana: 30 sobre 40 (7,5) retocada a 8 en
        // la de 10, que es la que va. Luis: NP. Juan: de 6 a 7 y sin el comentario que trajo,
        // que en Moodle se queda (lo vacío no borra). Marta: comentario cambiado pero sin nota.
        PruebaNota::create(['prueba_id' => $this->prueba->id, 'asignatura_alumno_id' => $this->ana->id, 'nota' => 30, 'nota_sobre_10' => 8]);
        PruebaAlumno::guardarComentario($this->prueba->id, $this->ana->id, '<div>Hola, "Ana"</div>');
        PruebaNota::create(['prueba_id' => $this->prueba->id, 'asignatura_alumno_id' => $this->luis->id, 'nota' => Prueba::NP, 'nota_sobre_10' => Prueba::NP]);
        PruebaNota::where('asignatura_alumno_id', $this->juan->id)->update(['nota' => 28, 'nota_sobre_10' => 7]);
        PruebaAlumno::guardarComentario($this->prueba->id, $this->juan->id, '');
        PruebaAlumno::guardarComentario($this->prueba->id, $marta->id, '<p>Nueva</p>');

        $exportar = Livewire::test(Moodle::class, ['pruebaId' => $this->prueba->id])->call('abrirModal', 'exportar')->assertSet('abrir', true);
        $this->assertSame(
            [100 => Moodle::VA_NOTA, 101 => Moodle::VA_NP, 102 => Moodle::VA_NOTA, 103 => Moodle::VA_SIN_EMPAREJAR, 104 => Moodle::VA_SIN_NOTA],
            collect($exportar->viewData('exportacion')['filas'])->pluck('va', 'participante')->all()
        );
        $exportar->assertSeeHtml('<strong>2 alumnos con nota</strong>')
            ->assertSee('1 con NP no va en la hoja.')
            ->assertSee('2 líneas se quedan como vinieron de Moodle.');

        $exportar->call('descargar')->assertFileDownloaded('Cualificacións-Tarea 1.csv');
        $lineas = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), explode("\n", trim(base64_decode(data_get($exportar->effects, 'download.content')))));

        $this->assertSame(str_getcsv(self::CABECERA, ',', '"', ''), $lineas[0]);
        $this->assertSame(
            [['Participante100', '8,00', '<div>Hola, "Ana"</div>'], ['Participante102', '7,00', '<p>De Moodle</p>'], ['Participante103', '', ''], ['Participante104', '', '<p>Vieja</p>']],
            array_map(fn ($l) => [$l[0], $l[5], $l[10]], array_slice($lineas, 1))
        );
        // El resto de la línea, como venía.
        $this->assertSame(['Participante100', 'Ana García López', 'correo100@example.com', '', 'Entregado para cualificacións -  - ', '8,00', '10,00', 'Si', '-', '-', '<div>Hola, "Ana"</div>'], $lineas[1]);
    }

    public function test_el_comentario_se_escribe_desde_la_pantalla_de_notas(): void
    {
        $notas = fn () => Livewire::test(Notas::class, ['asignatura' => $this->asignatura, 'prueba' => $this->prueba]);
        $boton = fn ($componente) => preg_match('#<button[^>]*id="btn-comentario-'.$this->ana->id.'"[^>]*>\s*<i class="([^"]*)"#', $componente->html(), $m) ? [$m[0], $m[1]] : null;

        [$etiqueta, $icono] = $boton($notas());
        $this->assertStringContainsString('text-gray-400', $etiqueta);
        $this->assertStringContainsString('tabindex="-1"', $etiqueta);
        $this->assertSame('fa-comment fa-regular', $icono);

        $notas()->call('abrirComentario', $this->ana->id)
            ->assertSet('dialogoComentario', true)
            ->assertSeeHtml('<trix-editor input="comentario-'.$this->ana->id.'"')
            ->set('comentario', '<div>Bien <strong>hecho</strong></div>')
            ->call('guardarComentario')
            ->assertSet('dialogoComentario', false);
        $this->assertSame('<div>Bien <strong>hecho</strong></div>', PruebaAlumno::sole()->comentario);

        [$etiqueta, $icono] = $boton($notas());
        $this->assertStringContainsString('text-green-600', $etiqueta);
        $this->assertSame('fa-comment fa-solid', $icono);

        // Al volver a abrirlo, el editor arranca con lo guardado.
        $notas()->call('abrirComentario', $this->ana->id)
            ->assertSeeHtml('value="&lt;div&gt;Bien &lt;strong&gt;hecho&lt;/strong&gt;&lt;/div&gt;"');

        // Vacío (o solo etiquetas), el alumno se queda sin comentario.
        $notas()->call('abrirComentario', $this->ana->id)->set('comentario', '<div><br></div>')->call('guardarComentario');
        $this->assertSame(0, PruebaAlumno::count());
    }

    public function test_el_zip_y_los_borrados_llevan_comentarios_numeros_y_hoja(): void
    {
        Storage::fake('coms');
        Storage::fake('local');

        PruebaAlumno::create(['prueba_id' => $this->prueba->id, 'asignatura_alumno_id' => $this->ana->id, 'participante_moodle' => 100, 'comentario' => '<p>Bien</p>']);
        PruebaHojaMoodle::create(['prueba_id' => $this->prueba->id, 'fichero' => 'hoja.csv', 'contenido' => 'Identificador,Cualificación']);

        $zip = app(HorarioExportador::class)->exportar($this->horario);
        Storage::disk('local')->put('tmp/horario.zip', Storage::disk('coms')->get($zip));
        app(ImportadorZipHorario::class)->importar('tmp/horario.zip');

        $copia = PruebaAlumno::where('prueba_id', '!=', $this->prueba->id)->sole();
        $this->assertNotSame($this->ana->id, $copia->asignatura_alumno_id);
        $this->assertSame('Ana', $copia->apunte->alumno->nombre);
        $this->assertNotSame($this->horario->id, $copia->prueba->asignatura->horario_id);
        $this->assertSame([100, '<p>Bien</p>'], [$copia->participante_moodle, $copia->comentario]);
        $hoja = PruebaHojaMoodle::where('prueba_id', $copia->prueba_id)->sole();
        $this->assertSame(['hoja.csv', 'Identificador,Cualificación'], [$hoja->fichero, $hoja->contenido]);

        app(HorarioEliminador::class)->eliminar($this->horario);
        $this->assertSame([1, 1], [PruebaAlumno::count(), PruebaHojaMoodle::count()]);

        // Con la prueba se va lo suyo.
        $copia->prueba->delete();
        $this->assertSame([0, 0], [PruebaAlumno::count(), PruebaHojaMoodle::count()]);
    }
}

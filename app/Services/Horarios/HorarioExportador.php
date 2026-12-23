<?php

namespace App\Services\Horarios;

use App\Models\AgendaDia;
use App\Models\Alumno;
use App\Models\Asignatura;
use App\Models\AsignaturaAlumno;
use App\Models\Curso;
use App\Models\DiaNoLectivo;
use App\Models\Evaluacion;
use App\Models\EvaluacionNota;
use App\Models\Evento;
use App\Models\Horario;
use App\Models\HorarioSesion;
use App\Models\Jornada;
use App\Models\JornadaRecreo;
use App\Models\Modulo;
use App\Models\Prueba;
use App\Models\PruebaAlumno;
use App\Models\PruebaHojaMoodle;
use App\Models\PruebaNota;
use App\Models\TipoEvento;
use App\Models\UnidadDidactica;
use App\Services\Exportacion\ExportadorZip;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * El equivalente, para Horarios, de ContabilidadExportador: se lleva un horario entero
 * (jornadas y sus recreos, módulos, asignaturas, las sesiones que las asignan a cada día/hueco,
 * los alumnos con sus apuntes en cada asignatura, los cursos con sus evaluaciones y sus días
 * no lectivos, las pruebas evaluables con sus notas, los comentarios y números de Moodle de
 * cada alumno en ellas, la
 * hoja de Moodle importada en cada una, las notas de evaluación retocadas a mano, las unidades
 * didácticas y la agenda de cada asignatura, y los eventos del calendario con sus tipos) a un
 * .zip en el disco
 * 'coms'. Horario no tiene FK a Comunidad ni a la contabilidad, así que no hay
 * ningún enlace con otro módulo que resolver.
 *
 * No hay ficheros.json: este módulo no guarda adjuntos.
 */
class HorarioExportador extends ExportadorZip
{
    /**
     * Devuelve el nombre del .zip generado dentro del disco 'coms'. Con contraseña, su
     * contenido va cifrado con AES-256.
     */
    public function exportar(Horario $horario, ?string $contrasena = null): string
    {
        $datos = $this->recopilar($horario);

        return $this->empaquetar($this->nombreZip($horario), [
            'datos.xml' => $this->generarXml('horario_export', [
                'version'      => '1',
                'horario_id'   => (string) $horario->id,
                'exportado_en' => now()->toIso8601String(),
            ], $datos),
            'indice.md' => $this->generarIndice($horario, $datos),
        ], $contrasena);
    }

    private function nombreZip(Horario $horario): string
    {
        $slug = Str::slug($horario->nombre ?: 'horario');

        return "horario-{$horario->id}-{$slug}-" . now()->format('Ymd_His') . '.zip';
    }

    /** @return array<string, Collection> */
    private function recopilar(Horario $horario): array
    {
        return [
            'horarios'         => collect([$horario]),
            'modulos'          => Modulo::where('horario_id', $horario->id)->orderBy('id')->get(),
            'asignaturas'      => Asignatura::where('horario_id', $horario->id)->orderBy('id')->get(),
            'jornadas'         => Jornada::where('horario_id', $horario->id)->orderBy('id')->get(),
            'jornada_recreos'  => JornadaRecreo::whereIn('jornada_id', Jornada::where('horario_id', $horario->id)->select('id'))
                ->orderBy('id')
                ->get(),
            'horario_sesiones' => HorarioSesion::where('horario_id', $horario->id)->orderBy('id')->get(),
            'alumnos'          => Alumno::where('horario_id', $horario->id)->orderBy('id')->get(),
            'asignatura_alumnos' => AsignaturaAlumno::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))
                ->orderBy('id')
                ->get(),
            'cursos'           => Curso::where('horario_id', $horario->id)->orderBy('id')->get(),
            'evaluaciones'     => Evaluacion::whereIn('curso_id', Curso::where('horario_id', $horario->id)->select('id'))
                ->orderBy('id')
                ->get(),
            'pruebas_evaluables' => Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))
                ->orderBy('id')
                ->get(),
            'prueba_evaluable_notas' => PruebaNota::whereIn('prueba_id', Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->select('id'))
                ->orderBy('id')
                ->get(),
            'prueba_evaluable_alumnos' => PruebaAlumno::whereIn('prueba_id', Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->select('id'))
                ->orderBy('id')
                ->get(),
            'prueba_evaluable_hojas_moodle' => PruebaHojaMoodle::whereIn('prueba_id', Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->select('id'))
                ->orderBy('id')
                ->get(),
            'evaluacion_notas' => EvaluacionNota::whereIn('asignatura_alumno_id', AsignaturaAlumno::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->select('id'))
                ->orderBy('id')
                ->get(),
            'unidades_didacticas' => UnidadDidactica::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))
                ->orderBy('id')
                ->get(),
            'agenda_dias'      => AgendaDia::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))
                ->orderBy('id')
                ->get(),
            // Los tipos son una lista común de la base de datos, no del horario: van solo los que
            // usan sus eventos, con su descripción, para buscarlos por ella al importar.
            'tipo_eventos'     => TipoEvento::whereIn('id', Evento::where('horario_id', $horario->id)->select('tipo_evento_id'))
                ->orderBy('id')
                ->get(['id', 'descripcion']),
            'eventos'          => Evento::where('horario_id', $horario->id)->orderBy('id')->get(),
            'dias_no_lectivos' => DiaNoLectivo::whereIn('curso_id', Curso::where('horario_id', $horario->id)->select('id'))
                ->orderBy('id')
                ->get(),
        ];
    }

    /** @param array<string, Collection> $datos */
    private function generarIndice(Horario $horario, array $datos): string
    {
        $lineasTablas = collect($datos)
            ->map(fn (Collection $filas, string $tabla) => "- **{$tabla}**: {$filas->count()} fila(s)")
            ->implode("\n");

        return <<<MD
        # Exportación de horario: {$horario->nombre} (id {$horario->id})

        Generado el {$horario->freshTimestamp()->toDateTimeString()} por `condominios:horario-exportar`.

        ## Contenido del .zip

        - `datos.xml`: todas las filas de base de datos de este horario, una tabla por elemento
          raíz y una fila por `<fila>`, con sus columnas tal cual están en la base de datos (sin
          campos calculados). Los valores nulos se representan como `<columna nulo="true"/>`.
        - `indice.md`: este fichero.

        ## Tablas incluidas en datos.xml

        {$lineasTablas}

        ## Orden recomendado para reconstruir en otro sistema

        1. `horarios` (la fila de `horarios`)
        2. `modulos`
        3. `asignaturas` (referencia `modulos`)
        4. `jornadas`
        5. `jornada_recreos` (referencia `jornadas`)
        6. `horario_sesiones` (referencia `asignaturas`; a `jornadas` solo indirectamente, por
           día de la semana y número de sesión, no por id)
        7. `alumnos`
        8. `asignatura_alumnos` (referencia `asignaturas` y `alumnos`)
        9. `cursos`
        10. `evaluaciones` (referencia `cursos`)
        11. `pruebas_evaluables` (referencia `asignaturas` y `evaluaciones`, y a otras filas de
            `pruebas_evaluables` en `prueba_id`, la prueba de la que es parte, y en `repesca_de_id`,
            la prueba o parte que repesca; las dos pueden venir después en el fichero)
        12. `prueba_evaluable_notas` (referencia `pruebas_evaluables` y `asignatura_alumnos`)
        13. `prueba_evaluable_alumnos` (referencia `pruebas_evaluables` y `asignatura_alumnos`)
        14. `prueba_evaluable_hojas_moodle` (referencia `pruebas_evaluables`)
        15. `evaluacion_notas` (referencia `evaluaciones` y `asignatura_alumnos`)
        16. `unidades_didacticas` (referencia `asignaturas`)
        17. `agenda_dias` (referencia `asignaturas` y, en `unidad_didactica_id`, `unidades_didacticas`)
        18. `tipo_eventos` (solo los que usan los eventos; no son del horario: en el destino se
            busca cada uno por su `descripcion` y, si no está, se crea)
        19. `eventos` (referencia `horarios`, `tipo_eventos` y, si tiene, `asignaturas`)
        20. `dias_no_lectivos` (referencia `cursos`)

        ## NO incluido en la exportación

        - **El rol de acceso** `{$horario->nombreRol()}`: es una credencial, no un dato del
          horario. En el destino se crea de nuevo (lo hace `Horario::booted()` al dar de alta la
          fila desde la aplicación, o el propio importador si se inserta en crudo).
        MD;
    }
}

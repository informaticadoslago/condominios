<?php

namespace App\Services\Horarios;

use App\Models\AccesoDirecto;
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
use App\Models\Modulo;
use App\Models\Prueba;
use App\Models\PruebaAlumno;
use App\Models\PruebaHojaMoodle;
use App\Models\PruebaNota;
use App\Models\UnidadDidactica;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Borra un horario. Jornadas, módulos, asignaturas, horario_sesiones y eventos tienen ON DELETE
 * CASCADE hacia horarios (ver sus migraciones), así que en teoría la base de datos se
 * encarga de ellas sola; en la práctica, horario_sesiones.asignatura_id y
 * eventos.asignatura_id son RESTRICT hacia asignaturas, y MySQL no garantiza en qué
 * orden aplica varias cascadas que cuelgan del mismo padre: si intenta borrar la
 * asignatura antes que la sesión o el evento que aún la referencian, el borrado del
 * horario entero falla con un 1451. Lo mismo con asignaturas.modulo_id, RESTRICT hacia
 * modulos. Por eso aquí se borran horario_sesiones, eventos, asignaturas y modulos
 * explícitamente, en ese orden, antes de tocar el horario; jornadas sí puede cascada
 * sola (nada tiene un FK RESTRICT hacia ella). Los apuntes de alumnos (asignatura_alumnos)
 * son RESTRICT hacia asignaturas y hacia alumnos, así que van los primeros, y detrás los
 * alumnos del horario. Las evaluaciones son RESTRICT hacia cursos: se borran antes que ellos.
 * La agenda (agenda_dias) es RESTRICT hacia asignaturas y hacia unidades_didacticas, y estas
 * hacia asignaturas: primero la agenda, luego las UD y después las asignaturas.
 */
class HorarioEliminador
{
    public function eliminar(Horario $horario): void
    {
        DB::transaction(function () use ($horario) {
            $url = route('horario.entrar', $horario, false);

            AccesoDirecto::where('tipo', AccesoDirecto::TIPO_HORARIO)->where('url', $url)->delete();
            Role::where('name', $horario->nombreRol())->delete();

            HorarioSesion::where('horario_id', $horario->id)->delete();
            Evento::where('horario_id', $horario->id)->delete();
            // Notas y pruebas, y las notas retocadas de las evaluaciones, antes que los apuntes,
            // las asignaturas y las evaluaciones a los que apuntan (todas sus FK son RESTRICT).
            $pruebas = Prueba::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'));
            PruebaNota::whereIn('prueba_id', (clone $pruebas)->select('id'))->delete();
            PruebaAlumno::whereIn('prueba_id', (clone $pruebas)->select('id'))->delete();
            PruebaHojaMoodle::whereIn('prueba_id', (clone $pruebas)->select('id'))->delete();
            // Las repescas apuntan a lo que repescan: se sueltan antes de borrar nada.
            (clone $pruebas)->whereNotNull('repesca_de_id')->update(['repesca_de_id' => null]);
            // Primero las partes: cada una apunta a la prueba que la lleva dentro.
            (clone $pruebas)->whereNotNull('prueba_id')->delete();
            $pruebas->delete();
            EvaluacionNota::whereIn('asignatura_alumno_id', AsignaturaAlumno::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->select('id'))->delete();
            AsignaturaAlumno::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->delete();
            AgendaDia::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->delete();
            UnidadDidactica::whereIn('asignatura_id', Asignatura::where('horario_id', $horario->id)->select('id'))->delete();
            Alumno::where('horario_id', $horario->id)->delete();
            Asignatura::where('horario_id', $horario->id)->delete();
            Modulo::where('horario_id', $horario->id)->delete();
            Evaluacion::whereIn('curso_id', Curso::where('horario_id', $horario->id)->select('id'))->delete();
            // Tienen ON DELETE CASCADE hacia cursos, pero se borran aquí a la vista, como lo demás.
            DiaNoLectivo::whereIn('curso_id', Curso::where('horario_id', $horario->id)->select('id'))->delete();
            Curso::where('horario_id', $horario->id)->delete();

            $horario->delete();
        });
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lo que se guarda de un alumno (por su apunte en la asignatura) en una prueba aparte de
 * la nota: el comentario, en HTML, y su número de participante en la tarea de Moodle con
 * la que se enlaza la prueba (ver Pruebas\Moodle). Sin ninguno de los dos, la fila sobra
 * y se borra.
 */
class PruebaAlumno extends Model
{
    protected $table = 'prueba_evaluable_alumnos';

    protected $fillable = [
        'prueba_id',
        'asignatura_alumno_id',
        'participante_moodle',
        'comentario',
    ];

    protected $casts = [
        'participante_moodle' => 'integer',
    ];

    public function prueba()
    {
        return $this->belongsTo(Prueba::class);
    }

    public function apunte()
    {
        return $this->belongsTo(AsignaturaAlumno::class, 'asignatura_alumno_id');
    }

    /**
     * Guarda el comentario del alumno en la prueba tal cual llega (el HTML del editor o el
     * de Moodle). Sin texto (vacío o solo etiquetas y espacios) es no tener comentario.
     */
    public static function guardarComentario(int $pruebaId, int $apunteId, ?string $html): void
    {
        $html = self::sinTexto($html) ? null : $html;
        $fila = self::where('prueba_id', $pruebaId)->where('asignatura_alumno_id', $apunteId)->first();

        if ($fila) {
            $fila->comentario = $html;
            $fila->guardarOBorrar();
        } elseif ($html !== null) {
            self::create(['prueba_id' => $pruebaId, 'asignatura_alumno_id' => $apunteId, 'comentario' => $html]);
        }
    }

    /** Guarda la fila, o la borra si ya no lleva ni comentario ni número de Moodle. */
    public function guardarOBorrar(): void
    {
        if ($this->comentario === null && $this->participante_moodle === null) {
            $this->exists && $this->delete();

            return;
        }

        $this->save();
    }

    /** El comentario sin etiquetas, para enseñarlo como texto (en un title, por ejemplo). */
    public static function texto(?string $html): string
    {
        $texto = html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/li|/h\d)\b[^>]*>#i', "\n", (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace(["/[ \t\x{A0}]+/u", "/\n\s*\n+/"], [' ', "\n"], $texto));
    }

    public static function sinTexto(?string $html): bool
    {
        return self::texto($html) === '';
    }
}

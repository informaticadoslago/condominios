<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Nota de un alumno (por su apunte en la asignatura) en una prueba. En una prueba tipo
 * test, aciertos y fallos son de lo que sale la nota (ver Prueba::notaTest); vacíos si la
 * nota se ha escrito a mano, se ha importado o es NP.
 */
class PruebaNota extends Model
{
    protected $table = 'prueba_evaluable_notas';

    protected $fillable = [
        'prueba_id',
        'asignatura_alumno_id',
        'nota',
        'nota_sobre_10',
        'aciertos',
        'fallos',
    ];

    protected $casts = [
        'nota'          => 'float',
        'nota_sobre_10' => 'float',
        'aciertos'      => 'integer',
        'fallos'        => 'integer',
    ];

    public function prueba()
    {
        return $this->belongsTo(Prueba::class);
    }

    public function apunte()
    {
        return $this->belongsTo(AsignaturaAlumno::class, 'asignatura_alumno_id');
    }
}

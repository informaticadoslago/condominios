<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * La hoja de calificaciones de Moodle importada en una prueba, tal cual se subió (ver
 * Pruebas\Moodle): al exportar se devuelve esa misma hoja con las notas de la prueba.
 */
class PruebaHojaMoodle extends Model
{
    protected $table = 'prueba_evaluable_hojas_moodle';

    protected $fillable = [
        'prueba_id',
        'fichero',
        'contenido',
    ];

    public function prueba()
    {
        return $this->belongsTo(Prueba::class);
    }
}

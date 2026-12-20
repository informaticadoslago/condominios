<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Una unidad didáctica de una asignatura (UD1, UD2…): lo que se quiere dar en ella, sus
 * sesiones previstas y su peso en la evaluación. Las filas las crea y las borra el
 * formulario de la asignatura según cuántas UD se le pongan.
 */
class UnidadDidactica extends Model
{
    /** Lo más largo que se guarda en el contenido. */
    const MAXIMO_CONTENIDO = 20000;

    /** Las UD que se pueden poner a una asignatura, como mucho. */
    const MAXIMO_UNIDADES = 30;

    protected $table = 'unidades_didacticas';

    protected $fillable = [
        'asignatura_id',
        'numero',
        'contenido',
        'sesiones',
        'peso',
    ];

    protected $casts = [
        'numero'   => 'integer',
        'sesiones' => 'integer',
        'peso'     => 'float',
    ];

    public function asignatura()
    {
        return $this->belongsTo(Asignatura::class);
    }

    /** Los días de la agenda en los que se cambió a esta UD. */
    public function diasAgenda()
    {
        return $this->hasMany(AgendaDia::class);
    }

    public function nombre(): string
    {
        return 'UD'.$this->numero;
    }

    /** ¿Tiene algo escrito o está marcada en la agenda? Entonces no se puede quitar. */
    public function tieneDatos(): bool
    {
        return trim((string) $this->contenido) !== ''
            || $this->sesiones !== null
            || $this->peso !== null
            || $this->diasAgenda()->exists();
    }
}

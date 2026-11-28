<?php

namespace App\Models;

use App\Models\Traits\ConHistorialEstado;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * Prueba evaluable de una asignatura en una evaluación.
 *
 * Una prueba «con partes» (con_partes) no tiene puntuación máxima ni notas propias: lleva
 * dentro otras pruebas (sus partes, prueba_id), cada una con su peso dentro de ella, y su
 * nota es la media de las partes. Solo hay un nivel: una parte no tiene partes.
 */
class Prueba extends Model
{
    use ConHistorialEstado;

    const
        ESTADO_ACTIVO = 1,
        ESTADO_BAJA = 2;

    /** Con alguna parte por debajo del mínimo, una media aprobada (5 o más) se queda en 4. */
    const
        NOTA_APROBADO = 5,
        NOTA_CON_PARTE_SUSPENSA = 4;

    /**
     * No presentado: en las pruebas numéricas, la nota -1 (en la nota y en la de 10), que se
     * enseña como NP. En la media del alumno cuenta como 0, y si todo lo que tiene es NP la
     * media es NP; en la media de una columna no cuenta.
     */
    const NP = -1;

    /**
     * Cómo se califica. Las que no son numéricas son pruebas sobre 1: su nota es 1 o 0 (y
     * la de 10, 10 o 0) y se enseñan con palabras (ver notaVisible).
     *  - Apto / No apto: sin calificar no hay nota, como en las numéricas.
     *  - Entregado / No entregado: no hay «sin calificar»; sin nota es No entregado y
     *    cuenta como 0.
     */
    const
        CALIFICACION_NUMERICA = 1,
        CALIFICACION_APTO = 2,
        CALIFICACION_ENTREGADO = 3;

    protected $table = 'pruebas_evaluables';

    protected $fillable = [
        'asignatura_id',
        'evaluacion_id',
        'prueba_id',
        'nombre',
        'fecha',
        'puntuacion_maxima',
        'tipo_calificacion',
        'es_test',
        'incorrectas_por_correcta',
        'peso',
        'con_partes',
        'nota_minima',
        'orden',
        'estado_id',
    ];

    protected $casts = [
        'fecha'             => 'date',
        'puntuacion_maxima' => 'float',
        'tipo_calificacion' => 'integer',
        'es_test'           => 'boolean',
        'incorrectas_por_correcta' => 'integer',
        'peso'              => 'float',
        'con_partes'        => 'boolean',
        'nota_minima'       => 'float',
    ];

    public function asignatura()
    {
        return $this->belongsTo(Asignatura::class);
    }

    public function evaluacion()
    {
        return $this->belongsTo(Evaluacion::class);
    }

    public function estado()
    {
        return $this->belongsTo(Estado::class);
    }

    public function notas()
    {
        return $this->hasMany(PruebaNota::class);
    }

    /** Las pruebas que lleva dentro, en su orden. */
    public function partes()
    {
        return $this->hasMany(self::class, 'prueba_id')->orderBy('orden')->orderBy('id');
    }

    /** La prueba de la que es parte, si lo es. */
    public function contenedora()
    {
        return $this->belongsTo(self::class, 'prueba_id');
    }

    protected static function booted(): void
    {
        // La prueba nueva va al final del orden de su asignatura (ver Pruebas\Lista::soltar).
        static::creating(function (self $prueba) {
            $prueba->orden ??= (int) self::where('asignatura_id', $prueba->asignatura_id)->max('orden') + 1;
        });

        // Lo único que una prueba con partes guarda en notas son los retoques a mano de la
        // nota final (ver notasFinales): se van con ella.
        static::deleting(function (self $prueba) {
            if ($prueba->con_partes) {
                $prueba->notas()->delete();
            }
        });
    }

    /**
     * La nota sobre 10 de una prueba con partes para un alumno, a partir de sus notas
     * sobre 10 en cada parte ([id de la parte => nota o null]):
     *  - las partes de peso 0 no cuentan para nada (ni para el mínimo);
     *  - sin nota en ninguna parte, no hay nota; con solo NP, es NP;
     *  - la parte sin nota y la NP cuentan como 0;
     *  - es la media según el peso de cada parte, repartida entre el peso que haya (si
     *    las partes aún no suman 100, se pondera con lo que hay);
     *  - con alguna parte por debajo de la nota mínima, una media aprobada se queda en 4
     *    y una suspensa se deja como sale.
     *
     * @param  \Illuminate\Support\Collection<int, self>  $partes  las partes que cuentan (las activas)
     */
    public function mediaDePartes($partes, array $notas): ?float
    {
        $partes = $partes->filter(fn (self $parte) => $parte->peso > 0);
        $pesoTotal = (float) $partes->sum('peso');
        $conNota = $partes->map(fn (self $parte) => $notas[$parte->id] ?? null)->reject(fn ($nota) => $nota === null);

        if ($pesoTotal <= 0 || $conNota->isEmpty()) {
            return null;
        }
        if ($conNota->every(fn ($nota) => self::esNp($nota))) {
            return (float) self::NP;
        }

        $valor = fn (self $parte) => self::valorEnMedia($notas[$parte->id] ?? null);
        $media = round($partes->sum(fn (self $parte) => $valor($parte) * $parte->peso) / $pesoTotal, 2);

        $algunaPorDebajo = $this->nota_minima > 0
            && $partes->contains(fn (self $parte) => $valor($parte) < $this->nota_minima);

        return $algunaPorDebajo && $media >= self::NOTA_APROBADO ? (float) self::NOTA_CON_PARTE_SUSPENSA : $media;
    }

    /**
     * Las notas de una prueba con partes, por alumno (id de su apunte en la asignatura):
     *   'partes'    => [id de la parte => nota sobre 10 o null]
     *   'calculada' => la media (ver mediaDePartes)
     *   'final'     => la retocada a mano si la hay y sigue valiendo; si no, la calculada
     *   'retocada'  => si 'final' es un retoque
     * Solo salen los alumnos con nota en alguna parte activa; con alguna parte de
     * Entregado / No entregado, todos los activos.
     *
     * El retoque se guarda en prueba_evaluable_notas con la media de la que partía (columna nota) y
     * la nota puesta a mano (nota_sobre_10): si la media ya no es aquella —ha cambiado la
     * nota de una parte, un peso, el mínimo…—, el retoque deja de valer, igual que la nota
     * sobre 10 de una prueba suelta se recalcula al tocar su nota.
     *
     * @return array<int, array{partes: array<int, ?float>, calculada: ?float, final: ?float, retocada: bool}>
     */
    public function notasFinales(): array
    {
        $partes = $this->partes()->where('estado_id', self::ESTADO_ACTIVO)->get();
        $retoques = $this->notas()->get()->keyBy('asignatura_alumno_id');

        $porApunte = [];
        foreach (PruebaNota::whereIn('prueba_id', $partes->modelKeys())->get() as $nota) {
            $porApunte[$nota->asignatura_alumno_id][$nota->prueba_id] = $nota->nota_sobre_10;
        }

        // Una parte de Entregado / No entregado no tiene «sin nota»: quien no la tiene es
        // que no ha entregado, y eso es un 0 para todos los alumnos activos.
        $entregables = $partes->filter(fn (self $parte) => $parte->esDeEntrega());
        if ($entregables->isNotEmpty()) {
            $activos = AsignaturaAlumno::where('asignatura_id', $this->asignatura_id)
                ->where('estado_id', AsignaturaAlumno::ESTADO_ACTIVO)
                ->pluck('id');
            foreach ($activos as $apunteId) {
                $porApunte[$apunteId] ??= [];
            }
        }

        $finales = [];
        foreach ($porApunte as $apunteId => $notas) {
            $notas = $partes->mapWithKeys(fn (self $parte) => [
                $parte->id => $notas[$parte->id] ?? ($parte->esDeEntrega() ? 0.0 : null),
            ])->all();
            $calculada = $this->mediaDePartes($partes, $notas);
            $retoque = $retoques->get($apunteId);
            $vale = $retoque && $calculada !== null && abs((float) $retoque->nota - $calculada) < 0.005;

            $finales[$apunteId] = [
                'partes'    => $notas,
                'calculada' => $calculada,
                'final'     => $vale ? $retoque->nota_sobre_10 : $calculada,
                'retocada'  => $vale,
            ];
        }

        return $finales;
    }

    /** Título del historial de estados (ver ConHistorialEstadoModal). */
    protected function nombreCompleto(): Attribute
    {
        return Attribute::get(fn () => $this->nombre);
    }

    /** [tipo de calificación => su nombre], para elegirlo en el formulario. */
    public static function tiposCalificacion(): array
    {
        return [
            self::CALIFICACION_NUMERICA  => __('Numérica'),
            self::CALIFICACION_APTO      => __('Apto / No apto'),
            self::CALIFICACION_ENTREGADO => __('Entregado / No entregado'),
        ];
    }

    public function esNumerica(): bool
    {
        return $this->tipo_calificacion === self::CALIFICACION_NUMERICA;
    }

    public function esDeEntrega(): bool
    {
        return $this->tipo_calificacion === self::CALIFICACION_ENTREGADO;
    }

    /**
     * Las dos palabras con las que se califica una prueba que no es numérica: [la buena, la mala].
     *
     * @return array{0: string, 1: string}
     */
    public function palabras(): array
    {
        return $this->esDeEntrega()
            ? [__('Entregado'), __('No entregado')]
            : [__('Apto'), __('No apto')];
    }

    /**
     * Una nota de esta prueba como se enseña: el número, o la palabra si la prueba no es
     * numérica (vale igual la nota sobre 1 que la de 10: lo que cuenta es si es 0 o no).
     * Sin nota, vacío; salvo en las de entrega, que es No entregado.
     */
    public function notaVisible(?float $nota): string
    {
        if ($this->esNumerica()) {
            return self::nota($nota);
        }
        if ($nota === null && ! $this->esDeEntrega()) {
            return '';
        }

        return $this->palabras()[$nota > 0 ? 0 : 1];
    }

    /**
     * Los datos de la nota de un test (para guardarlos en PruebaNota): cada bien suma 1 y
     * cada mal quita 1/n, con n = incorrectas_por_correcta (0: las mal no restan). Las dos
     * notas salen de la fracción exacta, (bien × n − mal) / n, y solo se redondea al final:
     * 33 bien y 7 mal de 40 con n = 3 son 92/3, que es 30,67 sobre 40 y 7,67 sobre 10 (de
     * 30,67 saldría 7,6675). Si sale negativa, es 0.
     *
     * @return array{nota: float, nota_sobre_10: float, aciertos: int, fallos: int}
     */
    public function notaTest(int $aciertos, int $fallos): array
    {
        // Todo en enteros (en n-ésimos de punto) hasta la única división.
        $n = max(1, $this->incorrectas_por_correcta);
        $puntos = max(0, $aciertos * $n - ($this->incorrectas_por_correcta > 0 ? $fallos : 0));

        return [
            'nota'          => round($puntos / $n, 2),
            'nota_sobre_10' => round($puntos * 10 / ($n * $this->puntuacion_maxima), 2),
            'aciertos'      => $aciertos,
            'fallos'        => $fallos,
        ];
    }

    /** La nota sobre 10 que corresponde a una nota sobre la puntuación máxima; NP sigue siendo NP. */
    public function sobre10(float $nota): float
    {
        return self::esNp($nota) ? (float) self::NP : round($nota * 10 / $this->puntuacion_maxima, 2);
    }

    public static function esNp(float|string|null $nota): bool
    {
        return $nota !== null && $nota !== '' && (float) $nota == self::NP;
    }

    /** Lo que vale una nota en la media del alumno: sin nota y NP, 0. */
    public static function valorEnMedia(?float $nota): float
    {
        return self::esNp($nota) ? 0.0 : (float) $nota;
    }

    /** Una nota como se enseña: NP, o el número (ver numero). */
    public static function nota(float|string|null $valor): string
    {
        return self::esNp($valor) ? __('NP') : self::numero($valor);
    }

    /**
     * Una nota escrita a mano: '' → null; «7,5» → 7.5; «-1» o «NP» → NP; lo que no sea un
     * número entre 0 y $maximo → false.
     */
    public static function leerNota(string $texto, float $maximo): float|false|null
    {
        $texto = str_replace(',', '.', trim($texto));

        return match (true) {
            $texto === ''                                                      => null,
            strcasecmp($texto, 'NP') === 0 || (is_numeric($texto) && $texto == self::NP) => (float) self::NP,
            is_numeric($texto) && $texto >= 0 && $texto <= $maximo             => round((float) $texto, 2),
            default                                                            => false,
        };
    }

    /** El error de una nota mal escrita (ver leerNota). */
    public static function errorNota(float $maximo): string
    {
        return __('Un número entre 0 y :maximo, o -1 (NP) si no se ha presentado', ['maximo' => self::numero($maximo)]);
    }

    /** Un número sin ceros de más: 30 y no 30.00, 7,5 y no 7.50. */
    public static function numero(float|string|null $valor): string
    {
        return $valor === null || $valor === '' ? '' : str_replace('.', ',', (string) round((float) $valor, 2));
    }
}

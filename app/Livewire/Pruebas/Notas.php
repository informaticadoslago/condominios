<?php

namespace App\Livewire\Pruebas;

use App\Models\Asignatura;
use App\Models\AsignaturaAlumno;
use App\Models\Prueba;
use App\Models\PruebaAlumno;
use App\Models\PruebaHojaMoodle;
use App\Models\PruebaNota;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Notas de una prueba: una fila por alumno de la asignatura, con la nota sobre la
 * puntuación máxima de la prueba y la nota sobre 10. Cada casilla se guarda al salir de
 * ella. Al escribir la primera se calcula la segunda; la segunda se puede retocar a mano
 * (o con las flechas, al entero de arriba o de abajo) y se queda así hasta que se vuelva
 * a tocar la primera.
 *
 * En una prueba que no es numérica (Apto / No apto, Entregado / No entregado) no hay
 * casillas: se elige la palabra, y por dentro se guarda 1 o 0 (y 10 o 0 sobre 10).
 *
 * En una prueba tipo test, un botón junto a la nota abre un diálogo para escribir las bien
 * y las mal del alumno, y de ellas salen las dos notas (ver Prueba::notaTest). Escribir la
 * nota a mano, importarla o poner NP borra las bien y las mal: la nota ya no sale de ellas.
 *
 * Cada alumno tiene además un comentario, que se escribe con formato en un diálogo (ver
 * PruebaAlumno) y va y viene de Moodle con la nota (ver Moodle).
 */
class Notas extends Component
{
    #[Locked]
    public int $pruebaId;

    /**
     * [id del apunte => ['nota' => '', 'nota10' => '', 'valor' => '']]: las notas como texto y
     * con coma decimal; 'valor' es lo elegido en una prueba que no es numérica: '1', '0' o ''
     * (sin calificar) en Apto / No apto, y marcado o no en Entregado / No entregado.
     */
    public array $notas = [];

    /** Si la prueba es de Entregado / No entregado: ver pintar. */
    #[Locked]
    public bool $deEntrega = false;

    /** El diálogo de bien y mal de un test, y de qué alumno (id de su apunte) es. */
    public bool $dialogoTest = false;

    #[Locked]
    public ?int $testApunteId = null;

    public string $aciertos = '';
    public string $fallos = '';

    /** El diálogo del comentario, de qué alumno (id de su apunte) es y el HTML que lleva el editor. */
    public bool $dialogoComentario = false;

    #[Locked]
    public ?int $comentarioApunteId = null;

    public string $comentario = '';

    public function mount(Asignatura $asignatura, Prueba $prueba)
    {
        // Solo pruebas de esa asignatura, del horario abierto, y solo si es de profesor. Las
        // pruebas con partes no tienen notas propias: las suyas se ven en NotasPartes.
        abort_unless(
            ! $prueba->con_partes
                && $prueba->asignatura_id == $asignatura->id
                && $asignatura->horario_id == session('horario_actual_id')
                && $asignatura->horario?->esDeProfesor(),
            404
        );

        $this->pruebaId = $prueba->id;
        $this->deEntrega = $prueba->esDeEntrega();
        $this->cargar();
    }

    /** Las notas guardadas, a las casillas; también tras importar (ver ImportarNotas). */
    #[On('notas-importadas')]
    public function cargar()
    {
        $this->resetValidation();
        $this->notas = [];

        foreach ($this->apuntes($this->prueba()) as $apunte) {
            $this->pintar($apunte->id, $apunte->notas->first());
        }
    }

    /**
     * Los alumnos activos de la asignatura y, además, los inactivos que ya tengan nota en
     * esta prueba; con su nota en la prueba cargada en 'notas'.
     */
    private function apuntes(Prueba $prueba)
    {
        return AsignaturaAlumno::with(['alumno', 'notas' => fn ($q) => $q->where('prueba_id', $prueba->id)])
            ->where('asignatura_id', $prueba->asignatura_id)
            ->where(fn ($q) => $q
                ->where('estado_id', AsignaturaAlumno::ESTADO_ACTIVO)
                ->orWhereHas('notas', fn ($q) => $q->where('prueba_id', $prueba->id)))
            ->get()
            ->sortBy(fn (AsignaturaAlumno $a) => mb_strtolower("{$a->alumno->apellido1} {$a->alumno->apellido2} {$a->alumno->nombre}"))
            ->values();
    }

    private function pintar(int $apunteId, ?PruebaNota $nota): void
    {
        $this->notas[$apunteId] = [
            'nota'   => Prueba::nota($nota?->nota),
            'nota10' => Prueba::nota($nota?->nota_sobre_10),
            'valor'  => $this->deEntrega
                ? (float) $nota?->nota > 0
                : ($nota?->nota === null ? '' : ($nota->nota > 0 ? '1' : '0')),
        ];
    }

    private function prueba(): Prueba
    {
        return Prueba::findOrFail($this->pruebaId);
    }

    /** El apunte, solo si es de la asignatura de la prueba. */
    private function apunteValido(Prueba $prueba, $apunteId): bool
    {
        return AsignaturaAlumno::where('asignatura_id', $prueba->asignatura_id)->whereKey($apunteId)->exists();
    }

    /**
     * Se guarda la casilla que se acaba de dejar: $clave es «<apunte>.nota» o «<apunte>.nota10»
     * y, en una prueba que no es numérica, «<apunte>.valor».
     */
    public function updatedNotas($valor, $clave)
    {
        [$apunteId, $campo] = explode('.', $clave) + [null, null];
        $prueba = $this->prueba();

        // Cada tipo de prueba, solo con sus casillas.
        $campos = $prueba->esNumerica() ? ['nota', 'nota10'] : ['valor'];
        if (! in_array($campo, $campos, true) || ! $this->apunteValido($prueba, $apunteId)) {
            return;
        }

        if ($campo === 'valor') {
            $this->guardarPalabra($prueba, (int) $apunteId, $valor);

            return;
        }

        $this->resetValidation("notas.{$apunteId}.nota");
        $this->resetValidation("notas.{$apunteId}.nota10");

        $maximo = $campo === 'nota' ? $prueba->puntuacion_maxima : 10;
        $numero = Prueba::leerNota((string) $valor, $maximo);

        if ($numero === false) {
            $this->addError("notas.{$clave}", Prueba::errorNota($maximo));

            return;
        }

        $nota = PruebaNota::where('prueba_id', $prueba->id)->where('asignatura_alumno_id', $apunteId)->first();

        // La nota escrita a mano (o NP) ya no sale de las bien y las mal de un test.
        $sinTest = ['aciertos' => null, 'fallos' => null];

        if ($campo === 'nota') {
            // Tocar la nota sobre la puntuación máxima recalcula siempre la de 10 (NP, NP).
            $datos = $numero === null
                ? null
                : ['nota' => $numero, 'nota_sobre_10' => $prueba->sobre10($numero)] + $sinTest;
        } else {
            // La de 10 a mano: se queda como se escribe. Vacía, vuelve a la calculada (o
            // desaparece la nota entera si tampoco hay nota sobre la puntuación máxima).
            // NP en una casilla es NP en las dos; un número sobre un NP deja la otra vacía.
            // Retocar la de 10 no toca las bien y las mal: la nota sigue saliendo de ellas.
            $datos = match (true) {
                Prueba::esNp($numero) => ['nota' => $numero, 'nota_sobre_10' => $numero] + $sinTest,
                $numero !== null      => ['nota' => Prueba::esNp($nota?->nota) ? null : $nota?->nota, 'nota_sobre_10' => $numero],
                $prueba->es_test && $nota?->aciertos !== null => $prueba->notaTest($nota->aciertos, $nota->fallos),
                $nota?->nota !== null => ['nota' => $nota->nota, 'nota_sobre_10' => $prueba->sobre10($nota->nota)],
                default               => null,
            };
        }

        $this->guardar($prueba, (int) $apunteId, $nota, $datos);
    }

    /**
     * Lo elegido en una prueba que no es numérica: 1 la palabra buena, 0 la mala y nada, sin
     * calificar. En las de entrega solo hay entregado o no, y el «no» es no tener nota: así
     * la prueba en la que nadie ha entregado nada sigue sin notas.
     */
    private function guardarPalabra(Prueba $prueba, int $apunteId, $valor): void
    {
        $buena = $valor === true || $valor === 1 || $valor === '1';
        $mala = ! $prueba->esDeEntrega() && ($valor === 0 || $valor === '0');

        $nota = PruebaNota::where('prueba_id', $prueba->id)->where('asignatura_alumno_id', $apunteId)->first();
        $datos = match (true) {
            $buena  => ['nota' => 1, 'nota_sobre_10' => 10],
            $mala   => ['nota' => 0, 'nota_sobre_10' => 0],
            default => null,
        };

        $this->guardar($prueba, $apunteId, $nota, $datos);
    }

    /** Las flechas junto a la nota sobre 10: al entero siguiente (+1) o al anterior (-1). */
    public function redondear($apunteId, int $sentido)
    {
        $prueba = $this->prueba();
        $nota = PruebaNota::where('prueba_id', $prueba->id)->where('asignatura_alumno_id', $apunteId)->first();

        // Sobre un NP no hay entero al que ir.
        if (! $nota || ! $prueba->esNumerica() || Prueba::esNp($nota->nota_sobre_10)) {
            return;
        }

        $entero = $sentido > 0
            ? min(10, floor($nota->nota_sobre_10) + 1)
            : max(0, ceil($nota->nota_sobre_10) - 1);

        $this->resetValidation("notas.{$apunteId}.nota10");
        $this->guardar($prueba, (int) $apunteId, $nota, ['nota' => $nota->nota, 'nota_sobre_10' => $entero]);
    }

    /** El botón junto a la nota de un test: el diálogo, con las bien y las mal que ya tenga. */
    public function abrirTest($apunteId)
    {
        $prueba = $this->prueba();
        if (! $prueba->es_test || ! $this->apunteValido($prueba, $apunteId)) {
            return;
        }

        $nota = PruebaNota::where('prueba_id', $prueba->id)->where('asignatura_alumno_id', $apunteId)->first();
        $this->testApunteId = (int) $apunteId;
        $this->aciertos = (string) ($nota?->aciertos ?? '');
        $this->fallos = (string) ($nota?->fallos ?? '');
        $this->resetValidation(['aciertos', 'fallos']);
        $this->dialogoTest = true;
    }

    /** Las bien y las mal escritas en el diálogo, como enteros; null si no valen. */
    private function respuestasTest(Prueba $prueba): ?array
    {
        $aciertos = trim($this->aciertos);
        $fallos = trim($this->fallos);
        if (! ctype_digit($aciertos) || ! ctype_digit($fallos) || (int) $aciertos + (int) $fallos > $prueba->puntuacion_maxima) {
            return null;
        }

        return [(int) $aciertos, (int) $fallos];
    }

    public function guardarTest()
    {
        $prueba = $this->prueba();
        if (! $prueba->es_test || ! $this->testApunteId || ! $this->apunteValido($prueba, $this->testApunteId)) {
            return;
        }

        $this->resetValidation(['aciertos', 'fallos']);
        foreach (['aciertos' => __('las bien'), 'fallos' => __('las mal')] as $campo => $nombre) {
            if (! ctype_digit(trim($this->{$campo}))) {
                $this->addError($campo, __('Escribe :campo: un número entero, 0 o más.', ['campo' => $nombre]));
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $respuestas = $this->respuestasTest($prueba);
        if (! $respuestas) {
            $this->addError('fallos', __('Las bien y las mal no pueden pasar de :preguntas preguntas.', ['preguntas' => Prueba::numero($prueba->puntuacion_maxima)]));

            return;
        }

        $nota = PruebaNota::where('prueba_id', $prueba->id)->where('asignatura_alumno_id', $this->testApunteId)->first();
        $this->resetValidation(["notas.{$this->testApunteId}.nota", "notas.{$this->testApunteId}.nota10"]);
        $this->guardar($prueba, $this->testApunteId, $nota, $prueba->notaTest(...$respuestas));
        $this->dialogoTest = false;
    }

    public function cerrarTest()
    {
        $this->dialogoTest = false;
    }

    /** El botón del comentario de un alumno: el diálogo, con el que ya tenga. */
    public function abrirComentario($apunteId)
    {
        $prueba = $this->prueba();
        if (! $this->apunteValido($prueba, $apunteId)) {
            return;
        }

        $this->comentarioApunteId = (int) $apunteId;
        $this->comentario = (string) PruebaAlumno::where('prueba_id', $prueba->id)->where('asignatura_alumno_id', $apunteId)->value('comentario');
        $this->dialogoComentario = true;
    }

    /** Se guarda tal cual lo deja el editor; vacío, el alumno se queda sin comentario. */
    public function guardarComentario()
    {
        $prueba = $this->prueba();
        if (! $this->comentarioApunteId || ! $this->apunteValido($prueba, $this->comentarioApunteId)) {
            return;
        }

        PruebaAlumno::guardarComentario($prueba->id, $this->comentarioApunteId, $this->comentario);
        $this->dialogoComentario = false;
    }

    public function cerrarComentario()
    {
        $this->dialogoComentario = false;
    }

    private function guardar(Prueba $prueba, int $apunteId, ?PruebaNota $nota, ?array $datos): void
    {
        if ($datos === null) {
            $nota?->delete();
            $nota = null;
        } elseif ($nota) {
            $nota->update($datos);
        } else {
            $nota = PruebaNota::create($datos + ['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $apunteId]);
        }

        $this->pintar($apunteId, $nota);
    }

    public function render()
    {
        $prueba = Prueba::with(['asignatura.modulo', 'evaluacion.curso'])->findOrFail($this->pruebaId);

        $apuntes = $this->apuntes($prueba);

        // Lo que va saliendo en el diálogo del test mientras se escribe.
        $respuestas = $prueba->es_test && $this->dialogoTest ? $this->respuestasTest($prueba) : null;

        return view('livewire.pruebas.notas', [
            'prueba'      => $prueba,
            'apuntes'     => $apuntes,
            // [id del apunte => true] de los que tienen comentario: su botón sale en verde.
            'comentados'  => PruebaAlumno::where('prueba_id', $prueba->id)->whereNotNull('comentario')->pluck('asignatura_alumno_id')->flip()->all(),
            // Con una hoja de Moodle importada se puede exportar (ver Moodle).
            'hojaMoodle'  => PruebaHojaMoodle::where('prueba_id', $prueba->id)->exists(),
            'alumnoComentario' => $this->dialogoComentario ? $apuntes->firstWhere('id', $this->comentarioApunteId)?->alumno : null,
            'alumnoTest'  => $this->dialogoTest ? $apuntes->firstWhere('id', $this->testApunteId)?->alumno : null,
            'enBlanco'    => $respuestas ? $prueba->puntuacion_maxima - array_sum($respuestas) : null,
            'notaTest'    => $respuestas ? $prueba->notaTest(...$respuestas) : null,
        ]);
    }
}

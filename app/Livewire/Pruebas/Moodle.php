<?php

namespace App\Livewire\Pruebas;

use App\Models\AsignaturaAlumno;
use App\Models\Prueba;
use App\Models\PruebaAlumno;
use App\Models\PruebaHojaMoodle;
use App\Models\PruebaNota;
use App\Services\Horarios\HojaMoodle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Enlaza una prueba con una tarea de Moodle a través de su hoja de calificaciones (ver
 * HojaMoodle), en dos tareas:
 *
 *  - Importar: se sube la hoja recién descargada de Moodle (vale la plantilla vacía), se
 *    revisa con qué alumno va cada participante y qué filas se importan (ver importarFila),
 *    y al confirmar se traen a la prueba las notas y los comentarios de esas filas, y la
 *    hoja se guarda en la prueba (ver PruebaHojaMoodle). Importar otra la sustituye.
 *  - Exportar: sin subir nada, un resumen de lo que va y la hoja guardada, con su nombre, con
 *    la nota y el comentario de la prueba en la línea de cada alumno con nota, para subirla
 *    a Moodle. La línea del que no tiene nota se queda como vino; la del NP (que no tiene
 *    equivalente en Moodle) no va.
 *
 * Moodle da a cada alumno un número distinto en cada tarea, que no cambia dentro de ella:
 * se guarda en la prueba (ver PruebaAlumno) al importar. Al importar, el participante se
 * empareja por él si ya lo tiene; si no, por el nombre, y lo que no case se elige a mano en
 * la revisión (también se puede cambiar lo emparejado). Al exportar, solo por el número.
 *
 * La nota de Moodle es sobre su nota máxima: al importarla se pasa a la puntuación máxima de
 * la prueba, como al importar notas (ver ImportarNotas), y se exporta la nota sobre 10 de la
 * prueba (la que cuenta, con su retoque) pasada a la nota máxima de Moodle. Lo que en un
 * lado está vacío no borra lo que haya en el otro.
 */
class Moodle extends Component
{
    use WithFileUploads;

    const
        MODO_IMPORTAR = 'importar',
        MODO_EXPORTAR = 'exportar';

    /** Qué va en la línea de cada participante al exportar (ver exportacion). */
    const
        VA_NOTA = 'nota',
        VA_NP = 'np',
        VA_SIN_NOTA = 'sin_nota',
        VA_SIN_EMPAREJAR = 'sin_emparejar',
        VA_SIN_MAXIMA = 'sin_maxima';

    #[Locked]
    public int $pruebaId;

    public bool $abrir = false;

    #[Locked]
    public string $modo = self::MODO_IMPORTAR;

    public $fichero = null;

    /** Importar: lo leído de la hoja subida y emparejado (ver cotejar); vacío mientras no se ha subido. */
    public array $filas = [];

    /** Importar: [número de participante => id del apunte, o '' si no es ninguno], los desplegables de la revisión. */
    public array $elegidos = [];

    /**
     * Importar: [número de participante => si se importa], las casillas de la revisión; solo
     * de las filas en las que importar cambia algo de la prueba. Sin marcar, se mantiene lo
     * de la prueba. De entrada se marcan las que no pisan nada (ver marcadaDeEntrada).
     */
    public array $importarFila = [];

    public function mount(int $pruebaId)
    {
        $prueba = Prueba::with('asignatura.horario')->findOrFail($pruebaId);

        abort_unless(
            $prueba->esNumerica()
                && ! $prueba->con_partes
                && $prueba->asignatura->horario_id == session('horario_actual_id')
                && $prueba->asignatura->horario?->esDeProfesor(),
            404
        );

        $this->pruebaId = $prueba->id;
    }

    /** Las dos opciones del botón Moodle. Exportar, solo si hay una hoja importada. */
    #[On('abrir-moodle')]
    public function abrirModal(string $modo = self::MODO_IMPORTAR)
    {
        $this->reset(['fichero', 'filas', 'elegidos', 'importarFila']);
        $this->resetValidation();
        $this->modo = $modo === self::MODO_EXPORTAR ? self::MODO_EXPORTAR : self::MODO_IMPORTAR;

        if ($this->modo === self::MODO_EXPORTAR && ! $this->hojaGuardada()) {
            return;
        }

        $this->abrir = true;
    }

    private function prueba(): Prueba
    {
        return Prueba::findOrFail($this->pruebaId);
    }

    private function hojaGuardada(): ?PruebaHojaMoodle
    {
        return PruebaHojaMoodle::where('prueba_id', $this->pruebaId)->first();
    }

    /**
     * Los apuntes de la asignatura, con su nota y lo guardado del alumno en la prueba; por
     * apellidos y nombre, como en la pantalla de notas.
     */
    private function apuntes(Prueba $prueba): Collection
    {
        return AsignaturaAlumno::with([
            'alumno',
            'notas'         => fn ($q) => $q->where('prueba_id', $prueba->id),
            'pruebaAlumnos' => fn ($q) => $q->where('prueba_id', $prueba->id),
        ])
            ->where('asignatura_id', $prueba->asignatura_id)
            ->get()
            ->sortBy(fn (AsignaturaAlumno $a) => mb_strtolower("{$a->alumno->apellido1} {$a->alumno->apellido2} {$a->alumno->nombre}"))
            ->values();
    }

    // ---------------------------------------------------------------- Importar

    /** Al elegir la hoja, se lee y se empareja para revisarla. */
    public function updatedFichero()
    {
        $this->filas = [];
        $this->elegidos = [];
        $this->importarFila = [];
        $this->resetValidation();

        $hoja = $this->leer();
        if (! $hoja) {
            return;
        }

        $this->filas = $this->cotejar($hoja);
        $this->elegidos = collect($this->filas)->mapWithKeys(fn (array $fila) => [$fila['participante'] => (string) ($fila['apunte_id'] ?? '')])->all();
        $this->importarFila = collect($this->filas)->where('cambia', true)
            ->mapWithKeys(fn (array $fila) => [$fila['participante'] => $this->marcadaDeEntrada($fila)])->all();
    }

    /**
     * Al cambiar a mano con quién va un participante, se rehace la revisión, y su casilla
     * vuelve a como sale de entrada con el alumno nuevo.
     */
    public function updatedElegidos($valor, $participante)
    {
        if (! $hoja = $this->leer()) {
            return;
        }

        $this->filas = $this->cotejar($hoja);
        $fila = collect($this->filas)->firstWhere('participante', (int) $participante);
        unset($this->importarFila[$participante]);
        if ($fila && $fila['cambia']) {
            $this->importarFila[$participante] = $this->marcadaDeEntrada($fila);
        }
    }

    /** Sin nada de la prueba que se pierda, se importa; si pisa algo distinto, se mantiene lo de la prueba. */
    private function marcadaDeEntrada(array $fila): bool
    {
        return ! $fila['pisa_nota'] && ! $fila['pisa_comentario'];
    }

    /** La casilla de la cabecera: todas las filas que cambian algo, marcadas o sin marcar. */
    public function marcarTodas(bool $marcar)
    {
        foreach ($this->filas as $fila) {
            if ($fila['cambia']) {
                $this->importarFila[$fila['participante']] = $marcar;
            }
        }
    }

    /** Otra hoja. */
    public function volver()
    {
        $this->reset(['fichero', 'filas', 'elegidos', 'importarFila']);
        $this->resetValidation();
    }

    /**
     * La hoja subida, leída (ver HojaMoodle::leer). Se lee del fichero que está en el
     * servidor, no de lo que manda el navegador. Null, con el error puesto, si no vale.
     */
    private function leer(): ?array
    {
        $this->validate(
            ['fichero' => ['required', 'file', 'extensions:csv,txt', 'max:5120']],
            [],
            ['fichero' => __('hoja de calificaciones')]
        );

        $hoja = app(HojaMoodle::class)->leer($this->contenido());

        if (! $hoja || ! $hoja['filas']) {
            $this->addError('fichero', __('No es una hoja de calificaciones de Moodle, o no trae participantes.'));

            return null;
        }

        return $hoja;
    }

    private function contenido(): string
    {
        return (string) $this->fichero->get();
    }

    /**
     * Cada participante de la hoja con su alumno, sus notas y comentarios de los dos lados.
     * El alumno sale de lo elegido en la revisión; si no, del número guardado en la prueba
     * y, si no, del nombre: uno solo que case y que no vaya ya con otro participante de la
     * hoja. El que tiene guardado un número que no está en la hoja (de otra hoja importada
     * antes) sí se busca por nombre, y al importar se queda con el nuevo. Sin alumno, o con
     * el alumno de otro participante, la fila lleva error y no se toca.
     */
    private function cotejar(array $hoja): array
    {
        $prueba = $this->prueba();
        $apuntes = $this->apuntes($prueba)->keyBy('id');
        $guardados = PruebaAlumno::where('prueba_id', $prueba->id)->whereNotNull('participante_moodle')
            ->pluck('asignatura_alumno_id', 'participante_moodle');

        // Primero lo elegido a mano y lo guardado; los nombres, con los alumnos que quedan.
        $emparejados = [];
        foreach ($hoja['filas'] as $fila) {
            $numero = $fila['participante'];
            if (array_key_exists($numero, $this->elegidos)) {
                $elegido = (int) $this->elegidos[$numero];
                $emparejados[$numero] = $apuntes->has($elegido) ? $elegido : null;
            } elseif ($apuntes->has($guardados[$numero] ?? 0)) {
                $emparejados[$numero] = $guardados[$numero];
            }
        }

        $ocupados = array_count_values(array_filter($emparejados));
        $libres = $apuntes->reject(fn (AsignaturaAlumno $a) => isset($ocupados[$a->id]));
        foreach ($hoja['filas'] as $fila) {
            if (! array_key_exists($fila['participante'], $emparejados)) {
                $porNombre = $this->buscar($libres, $fila['nombre']);
                $emparejados[$fila['participante']] = $porNombre->count() === 1 ? $porNombre->first()->id : null;
            }
        }

        $veces = array_count_values(array_filter($emparejados));

        return array_map(function (array $fila) use ($prueba, $apuntes, $guardados, $emparejados, $veces) {
            $apunteId = $emparejados[$fila['participante']];
            $apunte = $apunteId ? $apuntes[$apunteId] : null;
            $maxima = $fila['maxima'] > 0 ? $fila['maxima'] : null;
            $error = match (true) {
                ! $apunte              => __('Sin emparejar'),
                $veces[$apunteId] > 1 => __('El alumno está en más de un participante'),
                default                => null,
            };

            // La de Moodle, pasada a la puntuación máxima de la prueba; null si no hay nota, si
            // no es un número de 0 a la máxima o si la tarea no se califica con puntos.
            $notaTraer = $maxima && $fila['nota'] !== null && $fila['nota'] >= 0 && $fila['nota'] <= $maxima
                ? round($fila['nota'] * $prueba->puntuacion_maxima / $maxima, 2)
                : null;
            $notaActual = $apunte?->notas->first()?->nota;
            $comentarioActual = $apunte?->pruebaAlumnos->first()?->comentario;

            // Lo que importar cambiaría en la prueba, y si es pisando algo distinto que ya tiene.
            $cambiaNota = $error === null && $notaTraer !== null && ($notaActual === null || abs($notaActual - $notaTraer) >= 0.005);
            $cambiaComentario = $error === null && ! PruebaAlumno::sinTexto($fila['comentario']) && $fila['comentario'] !== $comentarioActual;

            return [
                'participante'      => $fila['participante'],
                'nombre'            => $fila['nombre'],
                'apunte_id'         => $apunteId,
                'guardado'          => $apunteId && ($guardados[$fila['participante']] ?? null) == $apunteId,
                'error'             => $error,
                'maxima'            => $maxima,
                'nota_moodle'       => $fila['nota'],
                'nota_traer'        => $notaTraer,
                'comentario_moodle' => PruebaAlumno::texto($fila['comentario']),
                'nota_actual'       => $notaActual,
                'comentario_actual' => PruebaAlumno::texto($comentarioActual),
                'cambia_nota'       => $cambiaNota,
                'cambia_comentario' => $cambiaComentario,
                'cambia'            => $cambiaNota || $cambiaComentario,
                'pisa_nota'         => $cambiaNota && $notaActual !== null,
                'pisa_comentario'   => $cambiaComentario && $comentarioActual !== null,
            ];
        }, $hoja['filas']);
    }

    /**
     * Los apuntes cuyo alumno es el del nombre completo de Moodle, sin distinguir
     * mayúsculas ni acentos: «Nombre Apellido1 Apellido2» o «Apellido1 Apellido2 Nombre»
     * (según cómo tenga Moodle configurado el nombre completo), con o sin coma.
     */
    private function buscar(Collection $apuntes, string $nombre): Collection
    {
        $nombre = $this->limpiar(str_replace(',', ' ', $nombre));
        if ($nombre === '') {
            return collect();
        }

        return $apuntes->filter(function (AsignaturaAlumno $a) use ($nombre) {
            $apellidos = "{$a->alumno->apellido1} {$a->alumno->apellido2}";

            return in_array($nombre, [$this->limpiar("{$a->alumno->nombre} {$apellidos}"), $this->limpiar("{$apellidos} {$a->alumno->nombre}")], true);
        })->values();
    }

    private function limpiar(string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($texto))));
    }

    /** Las filas que se tocan: con alumno y sin error. */
    private function validas(array $filas): array
    {
        return array_filter($filas, fn (array $fila) => $fila['error'] === null);
    }

    /** Se guarda con qué número va cada alumno de las filas, para emparejarlos así la próxima vez. */
    private function guardarParticipantes(Prueba $prueba, array $filas): void
    {
        foreach ($filas as $fila) {
            // El número ya no es de quien lo tuviera (lo han cambiado a mano en la revisión).
            PruebaAlumno::where('prueba_id', $prueba->id)
                ->where('participante_moodle', $fila['participante'])
                ->where('asignatura_alumno_id', '!=', $fila['apunte_id'])
                ->get()
                ->each(function (PruebaAlumno $otro) {
                    $otro->participante_moodle = null;
                    $otro->guardarOBorrar();
                });

            $propio = PruebaAlumno::firstOrNew(['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $fila['apunte_id']]);
            $propio->participante_moodle = $fila['participante'];
            $propio->save();
        }
    }

    /**
     * Trae a la prueba las notas y los comentarios de Moodle de las filas marcadas, guarda
     * los números de todos los participantes emparejados y guarda la hoja para exportarla
     * después. La nota sustituye a la que hubiera (y en un test deja vacías las bien y las
     * mal: ya no sale de ellas); sin nota o sin comentario en Moodle, no se toca lo de la
     * prueba.
     */
    public function importar()
    {
        $hoja = $this->leer();
        $prueba = $this->prueba();
        if (! $hoja) {
            return;
        }

        $filas = $this->validas($this->cotejar($hoja));
        if (! $filas) {
            return;
        }

        // El comentario se guarda como viene, con sus etiquetas: el texto de cotejar es solo para verlo.
        $comentarios = collect($hoja['filas'])->pluck('comentario', 'participante');
        $notas = 0;
        $traidos = 0;

        DB::transaction(function () use ($prueba, $filas, $comentarios, &$notas, &$traidos) {
            $this->guardarParticipantes($prueba, $filas);

            foreach ($filas as $fila) {
                if (! $fila['cambia'] || ($this->importarFila[$fila['participante']] ?? false) !== true) {
                    continue;
                }

                if ($fila['cambia_nota']) {
                    PruebaNota::updateOrCreate(
                        ['prueba_id' => $prueba->id, 'asignatura_alumno_id' => $fila['apunte_id']],
                        ['nota' => $fila['nota_traer'], 'nota_sobre_10' => $prueba->sobre10($fila['nota_traer']), 'aciertos' => null, 'fallos' => null]
                    );
                    $notas++;
                }

                if ($fila['cambia_comentario']) {
                    PruebaAlumno::guardarComentario($prueba->id, $fila['apunte_id'], $comentarios[$fila['participante']]);
                    $traidos++;
                }
            }

            PruebaHojaMoodle::updateOrCreate(
                ['prueba_id' => $prueba->id],
                ['fichero' => $this->fichero->getClientOriginalName() ?: 'moodle.csv', 'contenido' => $this->contenido()]
            );
        });

        $this->dispatch('toast-success', ['title' => __('Hoja de Moodle importada: :notas notas y :comentarios comentarios', ['notas' => $notas, 'comentarios' => $traidos])]);
        $this->dispatch('notas-importadas');
        $this->cerrar();
    }

    // ---------------------------------------------------------------- Exportar

    /**
     * Lo que lleva la hoja guardada al exportarla: cada participante, con su alumno (por el
     * número guardado) y qué va en su línea (VA_*): con nota, la nota sobre 10 de la prueba
     * pasada a la máxima de Moodle y el comentario de la prueba si lo tiene; el NP se quita;
     * sin nota, sin alumno o en una tarea que no se califica con puntos, la línea no cambia.
     *
     * @return array{fichero: string, contenido: string, filas: array<int, array>, cambios: array<int, false|array>}|null
     */
    private function exportacion(): ?array
    {
        $guardada = $this->hojaGuardada();
        $hoja = $guardada ? app(HojaMoodle::class)->leer($guardada->contenido) : null;
        if (! $hoja) {
            return null;
        }

        $prueba = $this->prueba();
        $apuntes = $this->apuntes($prueba)->keyBy('id');
        $numeros = PruebaAlumno::where('prueba_id', $prueba->id)->whereNotNull('participante_moodle')
            ->pluck('asignatura_alumno_id', 'participante_moodle');

        $filas = [];
        $cambios = [];
        foreach ($hoja['filas'] as $fila) {
            $apunte = $apuntes[$numeros[$fila['participante']] ?? 0] ?? null;
            $nota = $apunte?->notas->first();
            $comentario = $apunte?->pruebaAlumnos->first()?->comentario;
            $maxima = $fila['maxima'] > 0 ? $fila['maxima'] : null;

            $va = match (true) {
                ! $apunte                             => self::VA_SIN_EMPAREJAR,
                ! $nota                               => self::VA_SIN_NOTA,
                Prueba::esNp($nota->nota_sobre_10)    => self::VA_NP,
                ! $maxima                             => self::VA_SIN_MAXIMA,
                default                               => self::VA_NOTA,
            };
            $notaMoodle = $va === self::VA_NOTA ? round($nota->nota_sobre_10 * $maxima / 10, 2) : null;

            if ($va === self::VA_NP) {
                $cambios[$fila['participante']] = false;
            } elseif ($va === self::VA_NOTA) {
                $cambios[$fila['participante']] = ['nota' => $notaMoodle, 'comentario' => $comentario];
            }

            $filas[] = [
                'participante' => $fila['participante'],
                'nombre'       => $fila['nombre'],
                'alumno'       => $apunte?->alumno->nombreCompleto,
                'va'           => $va,
                'nota'         => $notaMoodle,
                'maxima'       => $maxima,
                'comentario'   => $va === self::VA_NOTA ? PruebaAlumno::texto($comentario) : '',
            ];
        }

        return ['fichero' => $guardada->fichero, 'contenido' => $guardada->contenido, 'filas' => $filas, 'cambios' => $cambios];
    }

    /** La hoja guardada con lo de la prueba (ver exportacion), con el nombre con que se importó. */
    public function descargar()
    {
        $exportacion = $this->exportacion();
        if (! $exportacion) {
            return null;
        }

        $contenido = app(HojaMoodle::class)->escribir($exportacion['contenido'], $exportacion['cambios']);

        return response()->streamDownload(function () use ($contenido) {
            echo $contenido;
        }, $exportacion['fichero'], ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function cerrar()
    {
        $this->abrir = false;
    }

    public function render()
    {
        $prueba = $this->prueba();
        $exportacion = $this->abrir && $this->modo === self::MODO_EXPORTAR ? $this->exportacion() : null;

        return view('livewire.pruebas.moodle', [
            'prueba'      => $prueba,
            'alumnos'     => $this->filas ? $this->apuntes($prueba) : collect(),
            'validos'     => count($this->validas($this->filas)),
            'exportacion' => $exportacion,
            // [VA_* => cuántos], para el resumen de la exportación.
            'cuantos'     => $exportacion ? array_count_values(array_column($exportacion['filas'], 'va')) : [],
        ]);
    }
}

<?php

namespace App\Livewire\Pruebas;

use App\Models\Evaluacion;
use App\Models\Prueba;
use App\Models\PruebaNota;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Formulario extends Component
{
    #[Locked]
    public int $asignaturaId;

    public bool $abrir = false;
    public ?int $itemId = null;

    /** Si la prueba que se modifica ya tiene notas: cambiar la puntuación máxima las recalcula. */
    public bool $tieneNotas = false;

    /** Si la prueba que se modifica lleva partes dentro: ya no puede dejar de ser «con partes» ni cambiar de evaluación. */
    public bool $tienePartes = false;

    /** La prueba de la que es parte (o va a serlo, si es nueva); null si es una prueba suelta. */
    #[Locked]
    public ?int $contenedoraId = null;

    public string $contenedoraNombre = '';

    /**
     * La UD que repesca la repesca que se crea o se modifica (las partes de una repesca no lo
     * llevan aquí: van con su prueba). La repesca es un examen igual que su UD, en su misma
     * evaluación y sin peso propio; al crearla se copian sus partes (ver colocarRepesca).
     */
    #[Locked]
    public ?int $repescaDeId = null;

    public string $repescaDeNombre = '';

    /** Si es una repesca o la parte de una: no tiene peso ni nota mínima que poner (cuentan los de la UD). */
    #[Locked]
    public bool $esRepesca = false;

    /** Si la prueba que se modifica tiene repesca: ya no cambia de evaluación ni pasa a tener o no partes. */
    public bool $tieneRepesca = false;

    public $evaluacion_id = '';
    public string $nombre = '';
    public string $fecha = '';
    public string $puntuacion_maxima = '';
    public string $peso = '';

    /** Cómo se califica (ver Prueba::CALIFICACION_*): con un número o con palabras. Con notas ya puestas no se cambia. */
    public $tipo_calificacion = Prueba::CALIFICACION_NUMERICA;

    /**
     * Prueba tipo test: se califica con un número, la puntuación máxima es el número de
     * preguntas y la nota de cada alumno sale de sus bien y sus mal (ver Prueba::notaTest).
     */
    public bool $es_test = false;

    /** En un test, cuántas mal quitan una bien (3: cada mal resta 1/3); 0, las mal no restan. */
    public string $incorrectas_por_correcta = '3';

    /** Prueba con partes: sin puntuación máxima ni notas propias; su nota es la media de sus partes. */
    public bool $con_partes = false;

    /** La nota sobre 10 que hay que sacar en cada parte para que la media valga; 0 = sin mínimo. */
    public string $nota_minima = '5';

    /**
     * Las notas que no caben en lo que se va a guardar (más nota que la puntuación máxima o,
     * en un test, más respuestas que preguntas): [id de la nota => «alumno (lo que tiene)»].
     * Se enseñan para aceptar que se borran (guardar(true)); cualquier cambio en el
     * formulario las quita, y al volver a guardar se miran otra vez.
     */
    #[Locked]
    public array $notasQueNoCaben = [];

    /** Las evaluaciones de los cursos del horario abierto. */
    private function evaluaciones()
    {
        return Evaluacion::with('curso')
            ->whereHas('curso', fn ($q) => $q->where('horario_id', session('horario_actual_id')))
            ->get()
            ->sortBy(fn (Evaluacion $e) => $e->curso->fecha_inicio->toDateString().$e->fecha_inicio->toDateString())
            ->values();
    }

    protected function rules()
    {
        return [
            'evaluacion_id' => ['required', Rule::in($this->evaluaciones()->pluck('id')->all())],
            'nombre' => [
                'required', 'string', 'max:100',
                Rule::unique('pruebas_evaluables', 'nombre')
                    ->where('asignatura_id', $this->asignaturaId)
                    ->where('evaluacion_id', $this->evaluacion_id ?: 0)
                    ->ignore($this->itemId),
            ],
            // La prueba con partes no lleva fecha (la llevan sus partes); las demás, sí. La de
            // una repesca nueva con partes es la de sus partes.
            'fecha'             => $this->con_partes && ! $this->creandoRepesca() ? ['nullable'] : ['required', 'date'],
            // La prueba con partes no tiene puntuación máxima; a cambio, tiene nota mínima por parte.
            // Tampoco la escribe la que se califica con palabras: es siempre sobre 1.
            // En un test es el número de preguntas: un entero.
            'puntuacion_maxima' => match (true) {
                $this->con_partes || ! $this->numerica() => ['nullable'],
                $this->es_test                            => ['required', 'integer', 'min:1', 'max:9999'],
                default                                   => ['required', 'numeric', 'gt:0', 'max:9999.99'],
            },
            'es_test'           => ['boolean'],
            'incorrectas_por_correcta' => $this->es_test ? ['required', 'integer', 'min:0', 'max:99'] : ['nullable'],
            'tipo_calificacion' => ['required', Rule::in(array_keys(Prueba::tiposCalificacion()))],
            'nota_minima'       => $this->con_partes ? ['required', 'numeric', 'min:0', 'max:10'] : ['nullable'],
            // Con peso 0 la prueba se ve con sus notas, pero no cuenta en ninguna media.
            'peso'              => ['required', 'numeric', 'min:0', 'max:100'],
            'con_partes'        => ['boolean'],
        ];
    }

    private function creandoRepesca(): bool
    {
        return $this->repescaDeId !== null && $this->itemId === null;
    }

    /** Si lo elegido en el formulario es calificar con un número (una prueba con partes y un test no eligen). */
    private function numerica(): bool
    {
        return $this->con_partes || $this->es_test || (int) $this->tipo_calificacion === Prueba::CALIFICACION_NUMERICA;
    }

    protected function messages()
    {
        return [
            'required' => 'Debe rellenar :attribute',
            'max'      => ':attribute no puede pasar de :max',
            'min'      => ':attribute no puede ser menor que :min',
            'unique'   => 'Ya existe una prueba con ese nombre en la evaluación',
            'date'     => 'La :attribute no es válida',
            'numeric'  => ':attribute debe ser un número',
            'gt'       => ':attribute debe ser mayor que cero',
            'integer'  => ':attribute debe ser un número entero',
            'evaluacion_id.in'     => 'La evaluación no es válida',
            'tipo_calificacion.in' => 'El tipo de calificación no es válido',
        ];
    }

    protected function validationAttributes()
    {
        return [
            'evaluacion_id'     => __('evaluación'),
            'nombre'            => __('nombre'),
            'fecha'             => __('fecha'),
            'puntuacion_maxima' => $this->es_test ? __('el número de preguntas') : __('la puntuación máxima'),
            'incorrectas_por_correcta' => __('cuántas incorrectas quitan una correcta'),
            'tipo_calificacion' => __('cómo se califica'),
            'nota_minima'       => __('la nota mínima'),
            'peso'              => __('el peso'),
        ];
    }

    /**
     * Se abre con la evaluación que la lista tenga en el filtro, si tiene alguna. Con
     * $pruebaId, lo que se crea es una parte de esa prueba (y en su evaluación).
     */
    #[On('abrir-crear-prueba')]
    public function crear($evaluacionId = null, $pruebaId = null)
    {
        $this->reset(['itemId', 'tieneNotas', 'tienePartes', 'contenedoraId', 'contenedoraNombre', 'repescaDeId', 'repescaDeNombre', 'esRepesca', 'tieneRepesca', 'evaluacion_id', 'nombre', 'fecha', 'puntuacion_maxima', 'tipo_calificacion', 'es_test', 'incorrectas_por_correcta', 'peso', 'con_partes', 'nota_minima', 'notasQueNoCaben']);
        $this->evaluacion_id = $evaluacionId ?: '';

        if ($pruebaId) {
            // En una repesca no se meten partes: son las de su UD.
            $contenedora = $this->contenedoras()->whereNull('repesca_de_id')->find($pruebaId);
            if (! $contenedora) {
                return;
            }
            $this->deContenedora($contenedora);
        }

        $this->resetValidation();
        $this->abrir = true;
    }

    /**
     * Nueva repesca de la UD $pruebaId: un examen igual, en su evaluación, con el mismo tipo,
     * puntuación y partes; se pone el nombre y la fecha.
     */
    #[On('abrir-crear-repesca')]
    public function crearRepesca($pruebaId)
    {
        $ud = $this->repescables()->find($pruebaId);
        if (! $ud) {
            return;
        }

        $this->crear($ud->evaluacion_id);
        $this->cargar($ud);
        $this->repescaDeId = $ud->id;
        $this->repescaDeNombre = $ud->nombre;
        $this->esRepesca = true;
        $this->nombre = mb_substr(__('Repesca').' '.$ud->nombre, 0, 100);
        $this->fecha = '';
        $this->peso = '0';
    }

    /** Las pruebas de la asignatura que se pueden repescar: las sueltas que no son repescas y aún no tienen la suya. */
    private function repescables()
    {
        return Prueba::where('asignatura_id', $this->asignaturaId)
            ->whereNull('prueba_id')
            ->whereNull('repesca_de_id')
            ->whereDoesntHave('repescas');
    }

    /** Las pruebas de la asignatura que pueden llevar partes dentro. */
    private function contenedoras()
    {
        return Prueba::where('asignatura_id', $this->asignaturaId)->where('con_partes', true)->whereNull('prueba_id');
    }

    /** La parte es de la evaluación de su prueba. */
    private function deContenedora(Prueba $contenedora): void
    {
        $this->contenedoraId = $contenedora->id;
        $this->contenedoraNombre = $contenedora->nombre;
        $this->evaluacion_id = $contenedora->evaluacion_id;
    }

    #[On('prueba-editar')]
    public function editar($id)
    {
        $item = Prueba::where('asignatura_id', $this->asignaturaId)->find($id);
        if (! $item) {
            return;
        }
        $this->reset(['contenedoraId', 'contenedoraNombre', 'repescaDeId', 'repescaDeNombre', 'notasQueNoCaben']);
        $this->itemId = $item->id;
        $this->tieneNotas = ! $item->con_partes && $item->notas()->exists();
        $this->tienePartes = $item->partes()->exists();
        $this->tieneRepesca = $item->repescas()->exists();
        $this->esRepesca = $item->esRepesca();
        $this->cargar($item);
        if ($item->contenedora) {
            $this->deContenedora($item->contenedora);
        } elseif ($item->repescada) {
            $this->repescaDeId = $item->repescada->id;
            $this->repescaDeNombre = $item->repescada->nombre;
        }
        $this->resetValidation();
        $this->abrir = true;
    }

    /** Los datos de $item, a las casillas. */
    private function cargar(Prueba $item): void
    {
        $this->evaluacion_id = $item->evaluacion_id;
        $this->nombre = $item->nombre;
        $this->fecha = $item->fecha?->toDateString() ?? '';
        // El «sobre 1» de la que se califica con palabras no se enseña: no lo ha escrito nadie.
        $this->puntuacion_maxima = $item->esNumerica() ? str_replace(',', '.', Prueba::numero($item->puntuacion_maxima)) : '';
        $this->tipo_calificacion = $item->tipo_calificacion;
        $this->es_test = $item->es_test;
        // Al marcar «tipo test» en una que no lo era, se propone el 3 de siempre.
        $this->incorrectas_por_correcta = $item->es_test ? (string) $item->incorrectas_por_correcta : '3';
        $this->peso = str_replace(',', '.', Prueba::numero($item->peso));
        $this->con_partes = $item->con_partes;
        $this->nota_minima = str_replace(',', '.', Prueba::numero($item->nota_minima));
    }

    /** Lo que se toque después de ver las notas que no caben cambia cuáles son: se vuelven a mirar al guardar. */
    public function updated()
    {
        $this->notasQueNoCaben = [];
    }

    /**
     * Las notas de la prueba que no caben con los datos que se van a guardar (ver
     * notasQueNoCaben), por orden de alumno.
     */
    private function notasQueNoCaben(Prueba $prueba, array $data): array
    {
        if ($data['con_partes']) {
            return [];
        }
        $maxima = (float) $data['puntuacion_maxima'];

        return $prueba->notas()->with('apunte.alumno')
            ->where(fn ($q) => $q
                ->where('nota', '>', $maxima)
                ->when($data['es_test'], fn ($q) => $q->orWhereRaw('aciertos + fallos > ?', [$maxima])))
            ->get()
            ->sortBy(fn (PruebaNota $nota) => mb_strtolower("{$nota->apunte->alumno->apellido1} {$nota->apunte->alumno->apellido2} {$nota->apunte->alumno->nombre}"))
            ->mapWithKeys(fn (PruebaNota $nota) => [$nota->id => $nota->apunte->alumno->nombreCompleto.' ('.(
                $data['es_test'] && $nota->aciertos !== null
                    ? __(':bien bien y :mal mal', ['bien' => $nota->aciertos, 'mal' => $nota->fallos])
                    : __('nota :nota', ['nota' => Prueba::nota($nota->nota)])
            ).')'])
            ->all();
    }

    /** Con $borrarNotas, se ha aceptado borrar las notas que no caben que se han enseñado. */
    public function guardar(bool $borrarNotas = false)
    {
        // Se admite la coma decimal.
        $this->puntuacion_maxima = str_replace(',', '.', trim($this->puntuacion_maxima));
        $this->peso = str_replace(',', '.', trim($this->peso));
        $this->nota_minima = str_replace(',', '.', trim($this->nota_minima));
        $this->incorrectas_por_correcta = trim($this->incorrectas_por_correcta);

        // Una parte no lleva partes, y va en la evaluación de su prueba.
        $contenedora = $this->contenedoraId ? $this->contenedoras()->find($this->contenedoraId) : null;
        if ($this->contenedoraId && ! $contenedora) {
            return;
        }
        if ($contenedora) {
            $this->con_partes = false;
            $this->evaluacion_id = $contenedora->evaluacion_id;
        }
        // La repesca va en la evaluación de su UD, sin peso propio, y tiene partes si su UD
        // las tiene. La nueva, solo si la UD aún no tiene repesca.
        $ud = match (true) {
            $this->repescaDeId === null => null,
            $this->itemId !== null      => Prueba::where('asignatura_id', $this->asignaturaId)->find($this->repescaDeId),
            default                     => $this->repescables()->find($this->repescaDeId),
        };
        if ($this->repescaDeId !== null && ! $ud) {
            return;
        }
        if ($ud) {
            $this->evaluacion_id = $ud->evaluacion_id;
            $this->con_partes = $ud->con_partes;
            $this->peso = '0';
        }
        // Una prueba con partes no tiene notas propias: no puede ser un test.
        if ($this->con_partes) {
            $this->es_test = false;
        }

        $data = $this->validate();
        $data['nombre'] = trim($data['nombre']);
        // Cada tipo de prueba guarda solo lo suyo.
        $data['tipo_calificacion'] = $data['con_partes'] || $data['es_test'] ? Prueba::CALIFICACION_NUMERICA : (int) $data['tipo_calificacion'];
        $data['incorrectas_por_correcta'] = $data['es_test'] ? (int) $data['incorrectas_por_correcta'] : 0;
        $data['puntuacion_maxima'] = match (true) {
            $data['con_partes']                                             => null,
            $data['tipo_calificacion'] !== Prueba::CALIFICACION_NUMERICA => 1,
            default                                                         => $data['puntuacion_maxima'],
        };
        $data['nota_minima'] = $data['con_partes'] ? $data['nota_minima'] : 5;
        // La fecha de una repesca nueva con partes es la de sus partes.
        $fechaPartes = $this->creandoRepesca() && $data['con_partes'] ? $data['fecha'] : null;
        $data['fecha'] = $data['con_partes'] ? null : $data['fecha'];

        $evaluacion = $this->evaluaciones()->firstWhere('id', (int) $data['evaluacion_id']);
        $fecha = $data['fecha'] ?? $fechaPartes;
        if ($fecha !== null && ($fecha < $evaluacion->fecha_inicio->toDateString() || $fecha > $evaluacion->fecha_fin->toDateString())) {
            $this->addError('fecha', __('La fecha debe estar dentro de la evaluación (:inicio – :fin).', [
                'inicio' => $evaluacion->fecha_inicio->format('d/m/Y'),
                'fin'    => $evaluacion->fecha_fin->format('d/m/Y'),
            ]));

            return;
        }

        if ($this->itemId) {
            $prueba = Prueba::where('asignatura_id', $this->asignaturaId)->find($this->itemId);
            if (! $prueba) {
                return;
            }

            // Lo que ya cuelga de la prueba manda: con notas propias no pasa a tener partes, y
            // con partes dentro ni deja de tenerlas ni cambia de evaluación (son de la misma).
            if ($data['con_partes'] && ! $prueba->con_partes && $prueba->notas()->exists()) {
                $this->addError('con_partes', __('Esta prueba ya tiene notas: no puede pasar a tener partes.'));

                return;
            }
            if ($prueba->partes()->exists() && (! $data['con_partes'] || (int) $data['evaluacion_id'] !== $prueba->evaluacion_id)) {
                $this->addError($data['con_partes'] ? 'evaluacion_id' : 'con_partes', __('Esta prueba tiene partes dentro: antes hay que sacarlas.'));

                return;
            }

            // Con repesca, la UD se queda en su evaluación y con partes o sin ellas, como su repesca.
            if ($prueba->repescas()->exists() && ($data['con_partes'] !== $prueba->con_partes || (int) $data['evaluacion_id'] !== $prueba->evaluacion_id)) {
                $this->addError($data['con_partes'] !== $prueba->con_partes ? 'con_partes' : 'evaluacion_id', __('Esta prueba tiene repesca: no se puede cambiar.'));

                return;
            }

            // Un 7 no se convierte en Apto ni un Apto en un número: con notas, el tipo se queda.
            if (! $prueba->con_partes && $data['tipo_calificacion'] !== $prueba->tipo_calificacion && $prueba->notas()->exists()) {
                $this->addError('tipo_calificacion', __('Esta prueba ya tiene notas: no se puede cambiar cómo se califica.'));

                return;
            }

            // Las notas que no caben (más que la puntuación máxima o, en un test, más
            // respuestas que preguntas) no bloquean: se enseñan, y si se acepta se borran.
            // Solo las que se han enseñado: si ya son otras, se vuelven a enseñar.
            $noCaben = $this->notasQueNoCaben($prueba, $data);
            $ids = array_keys($noCaben);
            $vistas = array_keys($this->notasQueNoCaben);
            sort($ids);
            sort($vistas);
            if ($noCaben && (! $borrarNotas || $ids !== $vistas)) {
                $this->notasQueNoCaben = $noCaben;

                return;
            }

            DB::transaction(function () use ($prueba, $data, $ids) {
                PruebaNota::whereKey($ids)->delete();

                $cambiaMaxima = ! $data['con_partes'] && (float) $data['puntuacion_maxima'] !== $prueba->puntuacion_maxima;
                $cambiaResta = $data['es_test'] && $data['incorrectas_por_correcta'] !== $prueba->incorrectas_por_correcta;
                // Al dejar de ser «con partes», los retoques de la nota final ya no son de nada.
                if ($prueba->con_partes && ! $data['con_partes']) {
                    $prueba->notas()->delete();
                }
                // Al dejar de ser un test, las notas se quedan, pero ya no salen de bien y mal.
                if ($prueba->es_test && ! $data['es_test']) {
                    $prueba->notas()->update(['aciertos' => null, 'fallos' => null]);
                }
                $prueba->update($data);

                // Con otra puntuación máxima, las notas sobre 10 se recalculan todas; en un
                // test, las que salen de bien y mal se recalculan enteras, también si cambia
                // lo que resta cada mal. Los retoques a mano se pierden (el formulario lo avisa).
                if ($cambiaMaxima || $cambiaResta) {
                    foreach ($prueba->notas()->whereNotNull('nota')->get() as $nota) {
                        if ($prueba->es_test && $nota->aciertos !== null) {
                            $nota->update($prueba->notaTest($nota->aciertos, $nota->fallos));
                        } elseif ($cambiaMaxima) {
                            $nota->update(['nota_sobre_10' => $prueba->sobre10($nota->nota)]);
                        }
                    }
                }
            });
            $this->dispatch('toast-success', ['title' => __('Prueba modificada')]);
        } else {
            DB::transaction(function () use ($data, $contenedora, $ud, $fechaPartes) {
                $prueba = Prueba::create($data + [
                    'asignatura_id' => $this->asignaturaId,
                    'prueba_id'     => $contenedora?->id,
                    'repesca_de_id' => $ud?->id,
                    'estado_id'     => Prueba::ESTADO_ACTIVO,
                ]);
                if ($ud) {
                    $this->colocarRepesca($prueba, $ud, $fechaPartes);
                }
            });
            $this->dispatch('toast-success', ['title' => $ud ? __('Repesca creada') : __('Prueba creada')]);
        }

        $this->dispatch('prueba-guardado');
        $this->cerrar();
    }

    /**
     * La repesca nueva va justo detrás de su UD en la lista. La de una UD con partes lleva
     * copia de sus partes activas, cada una repescando la suya: mismos datos, con «Repesca»
     * delante del nombre y la fecha de la repesca.
     */
    private function colocarRepesca(Prueba $repesca, Prueba $ud, ?string $fecha): void
    {
        Prueba::where('asignatura_id', $this->asignaturaId)
            ->where('orden', '>', $ud->orden)
            ->whereKeyNot($repesca->id)
            ->increment('orden');
        $repesca->update(['orden' => $ud->orden + 1]);

        foreach ($ud->partes()->where('estado_id', Prueba::ESTADO_ACTIVO)->get() as $parte) {
            Prueba::create([
                'asignatura_id'            => $this->asignaturaId,
                'evaluacion_id'            => $repesca->evaluacion_id,
                'prueba_id'                => $repesca->id,
                'repesca_de_id'            => $parte->id,
                'nombre'                   => $this->nombreLibre(__('Repesca').' '.$parte->nombre, $repesca->evaluacion_id),
                'fecha'                    => $fecha,
                'puntuacion_maxima'        => $parte->puntuacion_maxima,
                'tipo_calificacion'        => $parte->tipo_calificacion,
                'es_test'                  => $parte->es_test,
                'incorrectas_por_correcta' => $parte->incorrectas_por_correcta,
                'peso'                     => $parte->peso,
                'con_partes'               => false,
                'nota_minima'              => $parte->nota_minima,
                'estado_id'                => Prueba::ESTADO_ACTIVO,
            ]);
        }
    }

    /** $nombre, o con « 2», « 3»… detrás si en la evaluación ya hay una prueba que se llama así. */
    private function nombreLibre(string $nombre, int $evaluacionId): string
    {
        $libre = mb_substr($nombre, 0, 100);
        for ($n = 2; Prueba::where('asignatura_id', $this->asignaturaId)->where('evaluacion_id', $evaluacionId)->where('nombre', $libre)->exists(); $n++) {
            $libre = mb_substr($nombre, 0, 100 - strlen(" {$n}"))." {$n}";
        }

        return $libre;
    }

    public function cerrar()
    {
        $this->abrir = false;
    }

    public function render()
    {
        return view('livewire.pruebas.formulario', [
            'numerica'     => $this->numerica(),
            'evaluaciones' => $this->abrir ? $this->evaluaciones() : collect(),
        ]);
    }
}

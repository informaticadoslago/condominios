<?php

namespace App\Livewire\DiasNoLectivos;

use App\Models\Curso;
use App\Models\DiaNoLectivo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Exportar e importar en JSON los días no lectivos de un curso, para pasarlos de un curso
 * a otro (o de un horario a otro). El JSON es una lista de periodos:
 *   [{"fecha_inicio": "2026-12-23", "fecha_fin": "2027-01-07", "descripcion": "Navidad"}]
 *
 * Importar es todo o nada: si algún periodo falla, no se toca nada y se dicen los errores.
 * Al importar, un periodo puede quedar fuera de las fechas del curso: no afecta al calendario.
 * Un periodo idéntico a uno que ya hay (mismas fechas y descripción) se deja como está.
 * Combinar: los nuevos se añaden a los que hay. Sustituir: además, se borran los del curso
 * que no vienen en el JSON (con confirmación).
 */
class ImportarExportar extends Component
{
    public const COMBINAR = 'combinar';
    public const SUSTITUIR = 'sustituir';

    #[Locked]
    public int $cursoId;

    public bool $verExportar = false;
    public string $jsonExportado = '';
    public string $nombreFichero = '';

    public bool $verImportar = false;
    public string $json = '';
    public string $modo = self::COMBINAR;
    public array $errores = [];

    /** El curso, solo si es del horario abierto. */
    private function curso(): ?Curso
    {
        return Curso::where('horario_id', session('horario_actual_id'))->find($this->cursoId);
    }

    #[On('abrir-exportar-dias-no-lectivos')]
    public function exportar(): void
    {
        if (! $curso = $this->curso()) {
            return;
        }

        $periodos = $curso->diasNoLectivos()->orderBy('fecha_inicio')->orderBy('id')->get()
            ->map(fn (DiaNoLectivo $p) => [
                'fecha_inicio' => $p->fecha_inicio->toDateString(),
                'fecha_fin'    => $p->fecha_fin->toDateString(),
                'descripcion'  => $p->descripcion,
            ])->all();

        $this->jsonExportado = json_encode($periodos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // «2026/2027» → dias-no-lectivos-2026-2027.json
        $this->nombreFichero = 'dias-no-lectivos-'.(Str::slug(str_replace('/', '-', $curso->nombre)) ?: $curso->id).'.json';
        $this->verExportar = true;
    }

    #[On('abrir-importar-dias-no-lectivos')]
    public function abrirImportar(): void
    {
        $this->reset(['json', 'modo', 'errores']);
        $this->verImportar = true;
    }

    /**
     * Paso 2: comprueba el texto. Con errores se queda en la ventana mostrándolos; si no,
     * importa (con Sustituir que borre algo, antes pide confirmación).
     */
    public function importar(): void
    {
        if (! $curso = $this->curso()) {
            return;
        }

        $plan = $this->analizar($curso);
        if ($plan === null) {
            return;
        }

        if (count($plan['borrar'])) {
            $this->dispatch('swalConfirm', [
                'title'              => __('¿Sustituir los días no lectivos?'),
                'text'               => trans_choice(
                    'Se borrará :n periodo del curso que no está en el texto.|Se borrarán :n periodos del curso que no están en el texto.',
                    count($plan['borrar']),
                    ['n' => count($plan['borrar'])]
                ),
                'icon'               => 'warning',
                'showCancelButton'   => true,
                'confirmButtonColor' => '#d33',
                'cancelButtonColor'  => '#f1c40f',
                'confirmButtonText'  => __('Sí, sustituir'),
                'cancelButtonText'   => __('Cancelar'),
                'confirmCallback'    => 'ejecutarImportarDiasNoLectivos',
                'id'                 => $this->cursoId,
            ]);

            return;
        }

        $this->aplicar($curso, $plan);
    }

    /** Tras confirmar: se vuelve a comprobar todo, por si algo ha cambiado entre medias. */
    #[On('ejecutarImportarDiasNoLectivos')]
    public function ejecutarImportar($id = null): void
    {
        if ((int) $id !== $this->cursoId || ! $curso = $this->curso()) {
            return;
        }

        if ($plan = $this->analizar($curso)) {
            $this->aplicar($curso, $plan);
        }
    }

    /**
     * Lo que haría la importación: ['crear' => periodos nuevos, 'iguales' => cuántos ya estaban,
     * 'borrar' => ids a borrar]. Si algo falla, null y los errores en $this->errores.
     */
    private function analizar(Curso $curso): ?array
    {
        $this->errores = [];
        $this->modo = $this->modo === self::SUSTITUIR ? self::SUSTITUIR : self::COMBINAR;

        $periodos = $this->leerPeriodos();
        if ($this->errores) {
            return null;
        }

        // Lo que ya hay en el curso, con la clave de «idéntico» (mismas fechas y descripción).
        $existentes = $curso->diasNoLectivos()->orderBy('fecha_inicio')->get()
            ->keyBy(fn (DiaNoLectivo $p) => $this->clave($p->fecha_inicio->toDateString(), $p->fecha_fin->toDateString(), $p->descripcion));

        $crear = [];
        $iguales = [];
        foreach ($periodos as $n => $p) {
            $clave = $this->clave($p['fecha_inicio'], $p['fecha_fin'], $p['descripcion']);
            if ($existentes->has($clave) && ! isset($iguales[$clave])) {
                $iguales[$clave] = true;
            } else {
                $crear[$n] = $p;
            }
        }

        // Entre los del texto, ninguno se solapa con otro (un repetido también se solapa).
        $numeros = array_keys($periodos);
        foreach ($numeros as $i => $a) {
            foreach (array_slice($numeros, $i + 1) as $b) {
                if ($periodos[$a]['fecha_inicio'] <= $periodos[$b]['fecha_fin'] && $periodos[$b]['fecha_inicio'] <= $periodos[$a]['fecha_fin']) {
                    $this->errores[] = __('Periodo :n: se solapa con el periodo :m del texto.', ['n' => $b, 'm' => $a]);
                }
            }
        }

        // Combinar: los nuevos tampoco pueden solaparse con los que se quedan en el curso.
        // Sustituir: los que se quedan son idénticos a alguno del texto, ya comprobado arriba.
        $borrar = [];
        if ($this->modo === self::SUSTITUIR) {
            $borrar = $existentes->reject(fn ($p, $clave) => isset($iguales[$clave]))->pluck('id')->all();
        } else {
            foreach ($crear as $n => $p) {
                foreach ($existentes as $e) {
                    if ($p['fecha_inicio'] <= $e->fecha_fin->toDateString() && $e->fecha_inicio->toDateString() <= $p['fecha_fin']) {
                        $this->errores[] = __('Periodo :n: se solapa con «:desc» (:inicio – :fin), que ya está en el curso.', [
                            'n'      => $n,
                            'desc'   => $e->descripcion,
                            'inicio' => $e->fecha_inicio->format('d/m/Y'),
                            'fin'    => $e->fecha_fin->format('d/m/Y'),
                        ]);
                    }
                }
            }
        }

        if ($this->errores) {
            return null;
        }

        return ['crear' => array_values($crear), 'iguales' => count($iguales), 'borrar' => $borrar];
    }

    /**
     * Los periodos del texto, numerados desde 1 como se ven en él, con las fechas en aaaa-mm-dd
     * y la descripción recortada. Lo que no vale va a $this->errores.
     */
    private function leerPeriodos(): array
    {
        if (trim($this->json) === '') {
            $this->errores[] = __('Pegue el JSON o lea un fichero.');

            return [];
        }

        $datos = json_decode($this->json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->errores[] = __('El texto no es un JSON válido.');

            return [];
        }
        if (! is_array($datos) || ! array_is_list($datos)) {
            $this->errores[] = __('El JSON tiene que ser una lista de periodos, entre corchetes [ ].');

            return [];
        }
        if (! $datos) {
            $this->errores[] = __('El JSON no trae ningún periodo.');

            return [];
        }

        $periodos = [];

        foreach ($datos as $i => $p) {
            $n = $i + 1;
            if (! is_array($p) || array_is_list($p)) {
                $this->errores[] = __('Periodo :n: tiene que ser un objeto con fecha_inicio, fecha_fin y descripcion.', ['n' => $n]);

                continue;
            }

            $erroresAntes = count($this->errores);
            $inicio = $this->fecha($p['fecha_inicio'] ?? null);
            $fin = $this->fecha($p['fecha_fin'] ?? null);
            $descripcion = is_string($p['descripcion'] ?? null) ? trim($p['descripcion']) : '';

            if ($inicio === null) {
                $this->errores[] = __('Periodo :n: fecha_inicio no es una fecha válida (aaaa-mm-dd).', ['n' => $n]);
            }
            if ($fin === null) {
                $this->errores[] = __('Periodo :n: fecha_fin no es una fecha válida (aaaa-mm-dd).', ['n' => $n]);
            }
            if ($descripcion === '') {
                $this->errores[] = __('Periodo :n: falta la descripción.', ['n' => $n]);
            } elseif (mb_strlen($descripcion) > 100) {
                $this->errores[] = __('Periodo :n: la descripción pasa de 100 caracteres.', ['n' => $n]);
            }
            if ($inicio !== null && $fin !== null && $fin < $inicio) {
                $this->errores[] = __('Periodo :n: fecha_fin es anterior a fecha_inicio.', ['n' => $n]);
            }

            if (count($this->errores) === $erroresAntes) {
                $periodos[$n] = ['fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'descripcion' => $descripcion];
            }
        }

        return $periodos;
    }

    /** aaaa-mm-dd y que exista (nada de 2027-02-30), o null. */
    private function fecha($valor): ?string
    {
        if (! is_string($valor) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $valor : null;
    }

    private function clave(string $inicio, string $fin, string $descripcion): string
    {
        return $inicio.'|'.$fin.'|'.$descripcion;
    }

    private function aplicar(Curso $curso, array $plan): void
    {
        DB::transaction(function () use ($curso, $plan) {
            if ($plan['borrar']) {
                DiaNoLectivo::where('curso_id', $curso->id)->whereKey($plan['borrar'])->delete();
            }
            foreach ($plan['crear'] as $p) {
                DiaNoLectivo::create($p + ['curso_id' => $curso->id]);
            }
        });

        $this->dispatch('toast-success', ['title' => __('Importados: :nuevos. Ya estaban: :iguales. Borrados: :borrados.', [
            'nuevos'   => count($plan['crear']),
            'iguales'  => $plan['iguales'],
            'borrados' => count($plan['borrar']),
        ])]);
        $this->dispatch('dia-no-lectivo-guardado');
        $this->verImportar = false;
    }

    public function cerrar(): void
    {
        $this->verExportar = false;
        $this->verImportar = false;
    }

    public function render()
    {
        return view('livewire.dias-no-lectivos.importar-exportar');
    }
}

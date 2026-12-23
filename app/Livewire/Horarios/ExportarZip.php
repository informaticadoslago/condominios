<?php

namespace App\Livewire\Horarios;

use App\Models\Horario;
use App\Services\Horarios\LanzadorExportacionHorario;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * Modal de Exportar de cada horario de la lista: pide la contraseña con la que se cifra
 * el ZIP (vacía, la de las copias de seguridad), lanza la exportación en segundo plano
 * (ver LanzadorExportacionHorario) y pregunta cada 2 segundos si ha terminado; al acabar
 * enseña los errores o el botón Descargar. Solo con el permiso horario-exportar y en un
 * horario al que dan acceso los roles del usuario, comprobado en cada acción.
 */
class ExportarZip extends Component
{
    /** Pasado este tiempo sin código de fin, se da la exportación por fallida. */
    public const LIMITE_SEGUNDOS = 600;

    public bool $abrir = false;

    /** Se borra al lanzar, para que no siga yendo y viniendo del navegador. */
    public string $contrasena = '';

    #[Locked]
    public ?int $horarioId = null;

    #[Locked]
    public string $nombreHorario = '';

    #[Locked]
    public ?string $exportacion = null;

    #[Locked]
    public ?int $lanzadaEn = null;

    #[Locked]
    public string $estado = '';

    #[Locked]
    public ?string $fichero = null;

    /** @var list<string> */
    #[Locked]
    public array $errores = [];

    #[On('abrir-exportar-horario')]
    public function mostrar(int $id): void
    {
        $horario = $this->horarioPermitido($id);

        $this->reset('contrasena', 'exportacion', 'lanzadaEn', 'estado', 'fichero', 'errores');
        $this->horarioId = $horario->id;
        $this->nombreHorario = (string) $horario->nombre;
        $this->abrir = true;
    }

    public function exportar(LanzadorExportacionHorario $lanzador): void
    {
        $horario = $this->horarioPermitido($this->horarioId);

        // Una exportación en marcha o ya terminada no se repite.
        if (in_array($this->estado, [LanzadorExportacionHorario::EN_CURSO, LanzadorExportacionHorario::TERMINADA], true)) {
            return;
        }

        $contrasena = $this->contrasena;
        $this->reset('contrasena', 'errores');

        if ($contrasena === '' && (string) config('backup.backup.password') === '') {
            $this->fallar(__('Escribe una contraseña: no hay ninguna configurada para las copias de seguridad.'));

            return;
        }

        try {
            $this->exportacion = $lanzador->lanzar($horario, $contrasena !== '' ? $contrasena : null);
            $this->lanzadaEn = now()->getTimestamp();
            $this->estado = LanzadorExportacionHorario::EN_CURSO;
        } catch (Throwable $e) {
            report($e);
            $this->fallar(__('No se ha podido empezar la exportación del horario.'));
        }
    }

    public function comprobar(LanzadorExportacionHorario $lanzador): void
    {
        if ($this->estado !== LanzadorExportacionHorario::EN_CURSO) {
            return;
        }

        $horario = $this->horarioPermitido($this->horarioId);
        $resultado = $lanzador->estado((string) $this->exportacion, $horario);

        if ($resultado['estado'] === LanzadorExportacionHorario::EN_CURSO) {
            if (now()->getTimestamp() - (int) $this->lanzadaEn > self::LIMITE_SEGUNDOS) {
                $this->fallar(__('La exportación no ha terminado en 10 minutos.'));
            }

            return;
        }

        $this->estado = $resultado['estado'];
        $this->fichero = $resultado['fichero'];
        $this->errores = $resultado['errores'];
    }

    public function descargar()
    {
        $this->horarioPermitido($this->horarioId);

        abort_unless(
            $this->estado === LanzadorExportacionHorario::TERMINADA
                && $this->fichero
                && Storage::disk('coms')->exists($this->fichero),
            404
        );

        return Storage::disk('coms')->download($this->fichero);
    }

    public function cerrar(): void
    {
        $this->abrir = false;
    }

    private function fallar(string $error): void
    {
        $this->estado = LanzadorExportacionHorario::FALLIDA;
        $this->errores = [$error];
    }

    private function horarioPermitido(?int $id): Horario
    {
        $user = auth()->user();
        abort_unless($user && $user->can('horario-exportar'), 403);

        $horario = $user->horariosAccesibles()->firstWhere('id', (int) $id);
        abort_unless($horario, 403);

        return $horario;
    }

    public function render()
    {
        return view('livewire.horarios.exportar-zip');
    }
}

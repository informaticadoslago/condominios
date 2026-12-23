<?php

namespace App\Services\Horarios;

use App\Console\Commands\HorarioExportar;
use App\Models\Horario;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Exporta un horario desde la pantalla sin esperar a que termine: lanza el comando
 * condominios:horario-exportar como un proceso del sistema aparte, que sigue aunque
 * acabe la petición, y deja en una carpeta propia del disco 'coms' lo que escribe
 * (salida.log) y el código con que termina (fin). estado() lee esa carpeta para saber
 * si ha acabado y, al acabar, la borra; el .zip se queda en 'coms', como al exportar
 * por consola.
 */
class LanzadorExportacionHorario
{
    public const EN_CURSO = 'en-curso';

    public const TERMINADA = 'terminada';

    public const FALLIDA = 'fallida';

    private const CARPETA = 'exportaciones-horario';

    /**
     * Devuelve el identificador de la exportación lanzada. La contraseña va al proceso
     * por el entorno, nunca en la orden; sin ella, el comando cifra con la de las copias
     * de seguridad.
     */
    public function lanzar(Horario $horario, ?string $contrasena = null): string
    {
        $php = (new PhpExecutableFinder())->find(false);
        if ($php === false) {
            throw new RuntimeException('No se encuentra el ejecutable de PHP para lanzar la exportación.');
        }

        $id = (string) Str::uuid();
        $disco = Storage::disk('coms');
        $disco->makeDirectory($this->carpeta($id));

        $salida = $disco->path($this->carpeta($id) . '/salida.log');
        $fin = $disco->path($this->carpeta($id) . '/fin');

        // El código de fin se escribe aparte y se renombra: así no se lee a medio escribir.
        $orden = sprintf(
            '%s artisan condominios:horario-exportar %d --no-ansi < /dev/null > %s 2>&1; echo $? > %s && mv %s %s',
            escapeshellarg($php),
            $horario->id,
            escapeshellarg($salida),
            escapeshellarg("{$fin}.tmp"),
            escapeshellarg("{$fin}.tmp"),
            escapeshellarg($fin),
        );

        // Sin contraseña escrita, la variable se quita (false) para no heredar una de fuera.
        $entorno = [HorarioExportar::VARIABLE_CONTRASENA => $contrasena !== null && $contrasena !== '' ? $contrasena : false];

        $resultado = Process::path(base_path())
            ->env($entorno)
            ->run('nohup sh -c ' . escapeshellarg($orden) . ' < /dev/null > /dev/null 2>&1 &');

        if ($resultado->failed()) {
            $disco->deleteDirectory($this->carpeta($id));

            throw new RuntimeException('No se ha podido lanzar la exportación: ' . $resultado->errorOutput());
        }

        return $id;
    }

    /**
     * Cómo va la exportación: en curso mientras no hay código de fin; terminada con el
     * nombre del .zip (dentro de 'coms') o fallida con los errores que se pueden enseñar.
     *
     * @return array{estado: string, fichero: ?string, errores: list<string>}
     */
    public function estado(string $id, Horario $horario): array
    {
        if (! Str::isUuid($id)) {
            throw new RuntimeException('Identificador de exportación no válido.');
        }

        $disco = Storage::disk('coms');
        $carpeta = $this->carpeta($id);

        if (! $disco->exists("{$carpeta}/fin")) {
            return ['estado' => self::EN_CURSO, 'fichero' => null, 'errores' => []];
        }

        $codigo = trim((string) $disco->get("{$carpeta}/fin"));
        $salida = (string) $disco->get("{$carpeta}/salida.log");
        $disco->deleteDirectory($carpeta);

        $fichero = $codigo === '0' ? $this->ficheroGenerado($salida, $horario) : null;

        if ($fichero !== null) {
            return ['estado' => self::TERMINADA, 'fichero' => $fichero, 'errores' => []];
        }

        Log::error('La exportación del horario no ha terminado bien', [
            'horario' => $horario->id,
            'codigo'  => $codigo,
            'salida'  => $salida,
        ]);

        return ['estado' => self::FALLIDA, 'fichero' => null, 'errores' => $this->errores($codigo, $salida)];
    }

    private function carpeta(string $id): string
    {
        return self::CARPETA . '/' . $id;
    }

    /** El .zip que dice el comando que ha generado, si es de este horario y existe. */
    private function ficheroGenerado(string $salida, Horario $horario): ?string
    {
        if (! preg_match('/(horario-' . $horario->id . '-[a-z0-9-]*\d{8}_\d{6}\.zip)\s*$/m', $salida, $m)) {
            return null;
        }

        return Storage::disk('coms')->exists($m[1]) ? $m[1] : null;
    }

    /**
     * Los errores que puede ver el usuario: solo los mensajes propios del comando (que
     * termina con 1). Si lo que ha fallado es PHP, su salida lleva rutas y código, y no
     * se enseña: el detalle queda en el log.
     *
     * @return list<string>
     */
    private function errores(string $codigo, string $salida): array
    {
        $generico = [__('No se ha podido exportar el horario. El detalle queda en el registro de errores de la aplicación.')];

        if ($codigo !== '1' || preg_match('/▕|^\s*at\s+\S+:\d+\s*$|Exception|Error\b/mu', $salida)) {
            return $generico;
        }

        $lineas = collect(preg_split('/\R/', $salida))
            ->map(fn ($linea) => trim($linea))
            ->filter()
            ->reject(fn ($linea) => str_starts_with($linea, 'Exportando horario')
                || preg_match('#[/\\\\]|::|\.php#', $linea))
            ->values()
            ->all();

        return $lineas ?: $generico;
    }
}

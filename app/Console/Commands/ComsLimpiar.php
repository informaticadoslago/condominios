<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Recogida de basura del disco 'coms', programada los días 1 y 16 en routes/console.php: los
 * .zip de las exportaciones (horarios, comunidades y contabilidad) se dejan ahí para
 * descargarlos y nadie los borra. La antigüedad se mide por la fecha del fichero; un ZIP
 * a medio generar no está aún en la raíz (ZipArchive lo escribe al cerrar).
 */
#[Signature('condominios:coms-limpiar {--horas=24 : Antigüedad mínima, en horas, de lo que se borra}')]
#[Description('Borra de storage/app/coms los .zip exportados (horarios, comunidades y contabilidad), las carpetas de estado de las exportaciones de horario y lo que quede en tmp, con más de --horas de antigüedad')]
class ComsLimpiar extends Command
{
    /** Carpetas de trabajo de 'coms' cuyo contenido se borra al envejecer. */
    private const CARPETAS = ['exportaciones-horario', 'tmp'];

    public function handle(): int
    {
        $horas = (string) $this->option('horas');

        if (! ctype_digit($horas) || (int) $horas < 1) {
            $this->error('--horas tiene que ser un número entero de 1 o más.');

            return 1;
        }

        $limite = now()->subHours((int) $horas)->getTimestamp();
        $disco = Storage::disk('coms');

        $zips = 0;
        foreach ($disco->files() as $fichero) {
            if (strtolower(pathinfo($fichero, PATHINFO_EXTENSION)) === 'zip' && $disco->lastModified($fichero) < $limite) {
                $disco->delete($fichero);
                $zips++;
            }
        }

        $restos = 0;
        foreach (self::CARPETAS as $padre) {
            foreach ($disco->files($padre) as $fichero) {
                if ($disco->lastModified($fichero) < $limite) {
                    $disco->delete($fichero);
                    $restos++;
                }
            }

            foreach ($disco->directories($padre) as $carpeta) {
                if ($this->ultimoCambio($disco, $carpeta) < $limite) {
                    $disco->deleteDirectory($carpeta);
                    $restos++;
                }
            }
        }

        $mensaje = "Limpieza de coms: {$zips} ZIP y {$restos} restos de exportaciones de más de {$horas} horas.";
        $this->info($mensaje);

        if ($zips || $restos) {
            Log::info($mensaje);
        }

        return 0;
    }

    /** Lo más reciente de una carpeta: ella misma o cualquier fichero de dentro. */
    private function ultimoCambio(Filesystem $disco, string $carpeta): int
    {
        $fechas = array_map(fn (string $fichero) => $disco->lastModified($fichero), $disco->allFiles($carpeta));
        $fechas[] = (int) filemtime($disco->path($carpeta));

        return max($fechas);
    }
}

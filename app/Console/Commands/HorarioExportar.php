<?php

namespace App\Console\Commands;

use App\Models\Horario;
use App\Services\Horarios\HorarioExportador;
use Illuminate\Console\Command;

class HorarioExportar extends Command
{
    /**
     * Variable de entorno con la que el modal de Exportar pasa la contraseña escrita: por
     * el entorno y no como argumento, que se vería en la lista de procesos del servidor.
     */
    public const VARIABLE_CONTRASENA = 'HORARIO_EXPORTAR_PASSWORD';

    protected $signature = 'condominios:horario-exportar {horario : ID del horario}';

    protected $description = 'Exporta un horario entero (jornadas, asignaturas y sesiones) a un .zip en storage/app/coms, cifrado con AES-256 con la contraseña de '
        . self::VARIABLE_CONTRASENA . ' o, sin ella, con la de las copias de seguridad (BACKUP_ARCHIVE_PASSWORD)';

    public function handle(HorarioExportador $exportador)
    {
        $horario = Horario::find($this->argument('horario'));

        if (! $horario) {
            $this->error("No existe el horario #{$this->argument('horario')}.");

            return 1;
        }

        $contrasena = (string) getenv(self::VARIABLE_CONTRASENA);
        if ($contrasena === '') {
            $contrasena = (string) config('backup.backup.password');
        }

        if ($contrasena === '') {
            $this->error('No hay contraseña para cifrar el ZIP: ni la escrita al exportar ni la de las copias de seguridad.');

            return 1;
        }

        $this->info("Exportando horario '{$horario->nombre}' (#{$horario->id})...");

        $nombreZip = $exportador->exportar($horario, $contrasena);

        $this->info("Exportación completada: storage/app/coms/{$nombreZip}");

        return 0;
    }
}

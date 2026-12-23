<?php

namespace App\Services\Horarios;

use App\Models\Horario;
use App\Models\Jornada;
use App\Models\TipoEvento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;
use ZipArchive;

/**
 * El equivalente, para Horarios, de ImportadorZipComunidad: reconstruye en la base de
 * datos lo que exportó HorarioExportador. Mucho más simple que aquel porque Horario no
 * tiene documentos adjuntos ni enlaces con otros módulos: solo hay que remapear
 * horario_id / modulo_id / jornada_id / asignatura_id / alumno_id / curso_id al insertar, para no chocar con ids que ya existan.
 */
class ImportadorZipHorario
{
    /** De la raíz hacia las hojas: cada tabla puede depender de las anteriores. */
    private const ORDEN_TABLAS = ['horarios', 'modulos', 'asignaturas', 'jornadas', 'jornada_recreos', 'horario_sesiones', 'alumnos', 'asignatura_alumnos', 'cursos', 'evaluaciones', 'pruebas_evaluables', 'prueba_evaluable_notas', 'prueba_evaluable_alumnos', 'prueba_evaluable_hojas_moodle', 'evaluacion_notas', 'unidades_didacticas', 'agenda_dias', 'tipo_eventos', 'eventos', 'dias_no_lectivos'];

    /**
     * Con contraseña se descifra el ZIP (AES-256); los ZIP antiguos, sin cifrar, se
     * importan igual, se dé o no.
     */
    public function importar(string $rutaTemporal, ?string $nombreFichero = null, ?string $contrasena = null): void
    {
        $disco = Storage::disk('local');

        if (! $disco->exists($rutaTemporal)) {
            throw new RuntimeException("No existe el ZIP temporal '{$rutaTemporal}'.");
        }

        try {
            $carpeta = 'importaciones-horarios/'.Str::random(20);
            $disco->makeDirectory($carpeta);

            try {
                $zip = new ZipArchive();
                if ($zip->open($disco->path($rutaTemporal)) !== true) {
                    throw new RuntimeException('No se pudo abrir el ZIP de horario.');
                }

                $cifrado = false;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $cifrado = $cifrado || (($zip->statIndex($i)['encryption_method'] ?? ZipArchive::EM_NONE) !== ZipArchive::EM_NONE);
                }

                if ($cifrado && ($contrasena === null || $contrasena === '')) {
                    $zip->close();

                    throw new RuntimeException('El ZIP tiene contraseña: escríbela para importarlo.');
                }

                if ($cifrado) {
                    $zip->setPassword($contrasena);
                }

                $extraido = $zip->extractTo($disco->path($carpeta));
                $zip->close();

                if (! $extraido) {
                    throw new RuntimeException($cifrado ? 'La contraseña no es correcta.' : 'No se pudo extraer el ZIP de horario.');
                }

                $datosPath = $disco->path($carpeta.'/datos.xml');

                if (! file_exists($datosPath)) {
                    throw new RuntimeException('El ZIP no contiene datos.xml.');
                }

                $xml = simplexml_load_file($datosPath);
                if ($xml === false) {
                    throw new RuntimeException('datos.xml no se pudo leer.');
                }

                if (! isset($xml->horarios->fila[0])) {
                    throw new RuntimeException('El ZIP no trae ningún horario.');
                }

                DB::transaction(function () use ($xml) {
                    $driver = DB::connection()->getDriverName();
                    $mapaIds = [];

                    if ($driver === 'mysql') {
                        DB::statement('SET FOREIGN_KEY_CHECKS=0');
                    }

                    try {
                        $bloques = [];
                        foreach ($xml->children() as $tabla => $filas) {
                            // Los ZIP anteriores al cambio de nombre de estas dos tablas.
                            $tabla = ['pruebas' => 'pruebas_evaluables', 'prueba_notas' => 'prueba_evaluable_notas'][(string) $tabla] ?? (string) $tabla;
                            $bloques[$tabla] = $filas;
                        }

                        $horarioId = null;
                        $duracionSesion = 0;
                        // [id nuevo de la prueba => [columna => id original de la prueba a la que
                        // apunta]], en prueba_id y repesca_de_id: ver más abajo.
                        $enlacesPendientes = [];

                        foreach (self::ORDEN_TABLAS as $tabla) {
                            if (! isset($bloques[$tabla])) {
                                continue;
                            }

                            foreach ($bloques[$tabla]->fila as $fila) {
                                $datosOriginales = $this->filaAtributos($fila);
                                $datos = $this->remapearFila($tabla, $datosOriginales, $mapaIds);

                                $idOriginal = isset($datosOriginales['id']) ? (int) $datosOriginales['id'] : null;
                                unset($datos['id']);

                                // Los tipos de evento no son del horario: no se insertan, se busca el
                                // del mismo nombre en esta base de datos (o se crea).
                                if ($tabla === 'tipo_eventos') {
                                    $mapaIds['tipo_eventos'][$idOriginal] = $this->tipoEvento((string) ($datos['descripcion'] ?? ''));

                                    continue;
                                }

                                // Una parte puede venir antes que la prueba que la lleva dentro, y una
                                // repesca antes que lo que repesca: se inserta sin ellas y se enlaza
                                // cuando ya están todas las pruebas.
                                $enlaces = [];
                                if ($tabla === 'pruebas_evaluables') {
                                    foreach (['prueba_id', 'repesca_de_id'] as $columna) {
                                        if (($datos[$columna] ?? null) !== null && $datos[$columna] !== '') {
                                            $enlaces[$columna] = (int) $datos[$columna];
                                        }
                                        if (array_key_exists($columna, $datos)) {
                                            $datos[$columna] = null;
                                        }
                                    }
                                }

                                $recreosAntiguos = $tabla === 'jornadas'
                                    ? $this->extraerRecreosAntiguos($datos, $duracionSesion)
                                    : [];

                                $idNuevo = (int) DB::table($tabla)->insertGetId($datos);

                                foreach ($recreosAntiguos as $recreo) {
                                    DB::table('jornada_recreos')->insert($recreo + ['jornada_id' => $idNuevo]);
                                }

                                if ($idOriginal !== null) {
                                    $mapaIds[$tabla][$idOriginal] = $idNuevo;
                                }

                                if ($enlaces) {
                                    $enlacesPendientes[$idNuevo] = $enlaces;
                                }

                                if ($tabla === 'horarios') {
                                    $horarioId = $idNuevo;
                                    $duracionSesion = (int) ($datos['duracion_sesion_minutos'] ?? 0);
                                }
                            }

                            if ($tabla === 'pruebas_evaluables') {
                                foreach ($enlacesPendientes as $pruebaId => $enlaces) {
                                    foreach ($enlaces as $columna => $pruebaOriginal) {
                                        if (! isset($mapaIds['pruebas_evaluables'][$pruebaOriginal])) {
                                            throw new RuntimeException("No se pudo remapear pruebas_evaluables.id={$pruebaOriginal} (columna {$columna}).");
                                        }
                                        $enlaces[$columna] = $mapaIds['pruebas_evaluables'][$pruebaOriginal];
                                    }
                                    DB::table('pruebas_evaluables')->where('id', $pruebaId)->update($enlaces);
                                }
                            }
                        }

                        $this->asegurarRolHorario($horarioId);
                    } finally {
                        if ($driver === 'mysql') {
                            DB::statement('SET FOREIGN_KEY_CHECKS=1');
                        }
                    }
                });
            } finally {
                $disco->deleteDirectory($carpeta);
            }
        } finally {
            // Sin colas ni reintentos: se acabó el intento, se acabó el ZIP temporal.
            $disco->delete($rutaTemporal);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, array<int, int>>  $mapaIds
     * @return array<string, mixed>
     */
    private function remapearFila(string $tabla, array $datos, array $mapaIds): array
    {
        switch ($tabla) {
            case 'horarios':
                // Código nuevo siempre: el del ZIP es el del horario original (y los ZIP
                // anteriores al calendario de exámenes no lo traen).
                $datos['token_calendario'] = Horario::nuevoTokenCalendario();
                break;

            case 'modulos':
            case 'jornadas':
            case 'alumnos':
            case 'cursos':
                $this->remapearColumna($datos, 'horario_id', 'horarios', $mapaIds);
                break;

            case 'asignaturas':
                // modulo_id es nulo en las que no tienen módulo (y en los ZIP anteriores a
                // los módulos, que ni traen la columna): remapearColumna ya lo deja pasar.
                $this->remapearColumna($datos, 'horario_id', 'horarios', $mapaIds);
                $this->remapearColumna($datos, 'modulo_id', 'modulos', $mapaIds);
                break;

            case 'jornada_recreos':
                $this->remapearColumna($datos, 'jornada_id', 'jornadas', $mapaIds);
                break;

            case 'horario_sesiones':
                $this->remapearColumna($datos, 'horario_id', 'horarios', $mapaIds);
                $this->remapearColumna($datos, 'asignatura_id', 'asignaturas', $mapaIds);
                break;

            case 'asignatura_alumnos':
                $this->remapearColumna($datos, 'asignatura_id', 'asignaturas', $mapaIds);
                $this->remapearColumna($datos, 'alumno_id', 'alumnos', $mapaIds);
                break;

            case 'evaluaciones':
            case 'dias_no_lectivos':
                $this->remapearColumna($datos, 'curso_id', 'cursos', $mapaIds);
                break;

            case 'pruebas_evaluables':
                $this->remapearColumna($datos, 'asignatura_id', 'asignaturas', $mapaIds);
                $this->remapearColumna($datos, 'evaluacion_id', 'evaluaciones', $mapaIds);
                break;

            case 'prueba_evaluable_notas':
            case 'prueba_evaluable_alumnos':
                $this->remapearColumna($datos, 'prueba_id', 'pruebas_evaluables', $mapaIds);
                $this->remapearColumna($datos, 'asignatura_alumno_id', 'asignatura_alumnos', $mapaIds);
                break;

            case 'prueba_evaluable_hojas_moodle':
                $this->remapearColumna($datos, 'prueba_id', 'pruebas_evaluables', $mapaIds);
                break;

            case 'evaluacion_notas':
                $this->remapearColumna($datos, 'evaluacion_id', 'evaluaciones', $mapaIds);
                $this->remapearColumna($datos, 'asignatura_alumno_id', 'asignatura_alumnos', $mapaIds);
                break;

            case 'unidades_didacticas':
                $this->remapearColumna($datos, 'asignatura_id', 'asignaturas', $mapaIds);
                break;

            case 'eventos':
                // asignatura_id es nulo en los que no son de una asignatura (juntas, claustros...).
                $this->remapearColumna($datos, 'horario_id', 'horarios', $mapaIds);
                $this->remapearColumna($datos, 'asignatura_id', 'asignaturas', $mapaIds);
                $this->remapearColumna($datos, 'tipo_evento_id', 'tipo_eventos', $mapaIds);
                break;

            case 'agenda_dias':
                // unidad_didactica_id es nulo en los días que heredan la UD (y en los ZIP
                // anteriores a las UD, que ni traen la columna): remapearColumna ya lo deja pasar.
                $this->remapearColumna($datos, 'asignatura_id', 'asignaturas', $mapaIds);
                $this->remapearColumna($datos, 'unidad_didactica_id', 'unidades_didacticas', $mapaIds);
                break;
        }

        return $datos;
    }

    /**
     * Los ZIP anteriores a jornada_recreos traen los recreos en columnas de jornadas
     * ("antes de la sesión N", hasta dos): se quitan de la fila y se devuelven como filas
     * de jornada_recreos, con la hora calculada igual que en la migración que creó esa
     * tabla. Con un ZIP nuevo no hay columnas que quitar y devuelve [].
     *
     * @param  array<string, mixed>  $datos
     * @return array<int, array<string, mixed>>
     */
    private function extraerRecreosAntiguos(array &$datos, int $duracionSesion): array
    {
        $recreos = [];
        $inicio = Jornada::minutosDesdeMedianoche($datos['hora_inicio']);
        $desplazamiento = 0;

        foreach ([
            ['recreo_antes_de_sesion', 'recreo_duracion_minutos'],
            ['recreo2_antes_de_sesion', 'recreo2_duracion_minutos'],
        ] as [$columnaSesion, $columnaDuracion]) {
            $antesDeSesion = $datos[$columnaSesion] ?? null;
            $duracion = $datos[$columnaDuracion] ?? null;
            unset($datos[$columnaSesion], $datos[$columnaDuracion]);

            if ($antesDeSesion === null || $antesDeSesion === '' || $duracion === null || $duracion === '') {
                continue;
            }

            $hora = $inicio + ((int) $antesDeSesion - 1) * $duracionSesion + $desplazamiento;

            $recreos[] = [
                'hora_inicio'      => sprintf('%02d:%02d:00', intdiv($hora, 60), $hora % 60),
                'duracion_minutos' => (int) $duracion,
                'created_at'       => $datos['created_at'] ?? null,
                'updated_at'       => $datos['updated_at'] ?? null,
            ];

            $desplazamiento += (int) $duracion;
        }

        return $recreos;
    }

    /** El tipo de evento de esta base de datos con esa descripción (sin mirar mayúsculas), o uno nuevo. */
    private function tipoEvento(string $descripcion): int
    {
        $descripcion = trim($descripcion);

        if ($descripcion === '') {
            throw new RuntimeException('Hay un tipo de evento sin descripción.');
        }

        $id = TipoEvento::whereRaw('LOWER(descripcion) = ?', [mb_strtolower($descripcion)])->orderBy('id')->value('id');

        return $id ?? TipoEvento::create(['descripcion' => $descripcion, 'estado_id' => TipoEvento::ESTADO_ACTIVO])->id;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, array<int, int>>  $mapaIds
     */
    private function remapearColumna(array &$datos, string $columna, string $tablaDestino, array $mapaIds): void
    {
        if (! array_key_exists($columna, $datos) || $datos[$columna] === null || $datos[$columna] === '') {
            return;
        }

        $idOriginal = (int) $datos[$columna];
        $idNuevo = $mapaIds[$tablaDestino][$idOriginal] ?? null;

        if ($idNuevo === null) {
            throw new RuntimeException("No se pudo remapear {$tablaDestino}.id={$idOriginal} (columna {$columna}).");
        }

        $datos[$columna] = $idNuevo;
    }

    private function filaAtributos(\SimpleXMLElement $fila): array
    {
        $datos = [];

        foreach ($fila->children() as $columna => $valor) {
            $nulo = (string) ($valor['nulo'] ?? '') === 'true';
            $datos[$columna] = $nulo ? null : (string) $valor;
        }

        return $datos;
    }

    private function asegurarRolHorario(?int $horarioId): void
    {
        if (! $horarioId) {
            return;
        }

        Role::firstOrCreate([
            'name' => 'horario-'.$horarioId,
            'guard_name' => 'web',
        ]);
    }
}

<?php

namespace App\Services\Horarios;

/**
 * La hoja de calificaciones que Moodle descarga de una tarea (el CSV para calificar fuera
 * de Moodle), con una cabecera y una línea por participante:
 *
 *   Identificador,"Nome completo","Enderezo de correo",...,Cualificación,"Cualificación máxima",...,Comentarios
 *   Participante297035,"Brais Abal Fuentes",babal@...,...,"8,50","10,00",...,"<p>Bien</p>"
 *
 * Las columnas se buscan por su cabecera, que sale en el idioma de quien la descarga
 * (gallego, castellano o inglés). El correo puede venir o no, según cómo esté configurado
 * Moodle; no se usa. El identificador es «Participante» y un número que Moodle da a cada
 * alumno en cada tarea. Los comentarios van con las etiquetas HTML con las que los guarda
 * Moodle, y así se leen y se escriben.
 *
 * leer saca lo que trae; escribir devuelve la misma hoja con la nota y el comentario de
 * algunos participantes cambiados y sin los que se quitan, para volver a subirla a Moodle.
 */
class HojaMoodle
{
    private const IDENTIFICADOR = '/^(identificador|identifier)$/iu';

    private const NOMBRE = '/^(nome completo|nombre completo|full name)$/iu';

    private const NOTA = '/^(cualificaci[oó]n|calificaci[oó]n|grade)$/iu';

    private const MAXIMA = '/^((cualificaci[oó]n|calificaci[oó]n) m[aá]xima|maximum grade)$/iu';

    private const COMENTARIOS = '/^(comentarios|feedback comments)\b/iu';

    /**
     * Las columnas que se usan son identificador, nota y nota máxima; el nombre y los
     * comentarios pueden faltar. Null si no es una hoja de calificaciones de Moodle.
     *
     * @return ?array{comentarios: bool, filas: array<int, array{participante: int, nombre: string, nota: ?float, maxima: ?float, comentario: string}>}
     */
    public function leer(string $contenido): ?array
    {
        $hoja = $this->partir($contenido);
        if (! $hoja) {
            return null;
        }

        $c = $hoja['columnas'];
        $filas = [];
        foreach ($hoja['lineas'] as $linea) {
            $participante = $this->participante($linea[$c['identificador']] ?? '');
            if ($participante === null) {
                continue;
            }

            $filas[] = [
                'participante' => $participante,
                'nombre'       => $c['nombre'] === null ? '' : trim(preg_replace('/\s+/u', ' ', (string) ($linea[$c['nombre']] ?? ''))),
                'nota'         => $this->numero($linea[$c['nota']] ?? ''),
                'maxima'       => $this->numero($linea[$c['maxima']] ?? ''),
                'comentario'   => $c['comentarios'] === null ? '' : (string) ($linea[$c['comentarios']] ?? ''),
            ];
        }

        return ['comentarios' => $c['comentarios'] !== null, 'filas' => $filas];
    }

    /**
     * La misma hoja con cambios en algunos participantes, [número => cambios]: false quita su
     * línea; si no, ['nota' => sobre la nota máxima de la línea, 'comentario' => HTML], y lo
     * que sea null se queda como venía. El resto de la hoja no se toca. La nota se escribe con
     * dos decimales y el separador que trae la hoja («10,00» o «10.00»).
     *
     * @param  array<int, false|array{nota?: ?float, comentario?: ?string}>  $cambios
     */
    public function escribir(string $contenido, array $cambios): string
    {
        $hoja = $this->partir($contenido);
        if (! $hoja) {
            return $contenido;
        }

        $c = $hoja['columnas'];
        $coma = $this->conComa($hoja['lineas'], $c['maxima']);

        $flujo = fopen('php://temp', 'r+');
        if ($hoja['bom']) {
            fwrite($flujo, "\xEF\xBB\xBF");
        }
        fputcsv($flujo, $hoja['cabecera'], $hoja['separador'], '"', '', "\n");

        foreach ($hoja['lineas'] as $linea) {
            $cambio = $cambios[$this->participante($linea[$c['identificador']] ?? '') ?? -1] ?? null;

            if ($cambio === false) {
                continue;
            }
            if (($cambio['nota'] ?? null) !== null) {
                $linea[$c['nota']] = number_format($cambio['nota'], 2, $coma ? ',' : '.', '');
            }
            if (($cambio['comentario'] ?? null) !== null && $c['comentarios'] !== null) {
                $linea[$c['comentarios']] = $cambio['comentario'];
            }

            fputcsv($flujo, $linea, $hoja['separador'], '"', '', "\n");
        }

        rewind($flujo);
        $salida = stream_get_contents($flujo);
        fclose($flujo);

        return $salida;
    }

    /**
     * La hoja en líneas ya partidas en campos (sin las vacías), con la cabecera aparte y las
     * columnas que se usan encontradas. Null si falta alguna de las imprescindibles.
     */
    private function partir(string $contenido): ?array
    {
        $bom = str_starts_with($contenido, "\xEF\xBB\xBF");
        if ($bom) {
            $contenido = substr($contenido, 3);
        }

        // Moodle separa con comas; si la cabecera no lleva ninguna y sí punto y coma, es eso.
        $primera = strtok($contenido, "\n");
        $separador = $primera !== false && ! str_contains($primera, ',') && str_contains($primera, ';') ? ';' : ',';

        $flujo = fopen('php://temp', 'r+');
        fwrite($flujo, $contenido);
        rewind($flujo);

        $lineas = [];
        while (($campos = fgetcsv($flujo, null, $separador, '"', '')) !== false) {
            if ($campos !== [null]) {
                $lineas[] = $campos;
            }
        }
        fclose($flujo);

        $cabecera = array_shift($lineas) ?? [];
        $columnas = ['identificador' => null, 'nombre' => null, 'nota' => null, 'maxima' => null, 'comentarios' => null];
        $patrones = ['identificador' => self::IDENTIFICADOR, 'nombre' => self::NOMBRE, 'nota' => self::NOTA, 'maxima' => self::MAXIMA, 'comentarios' => self::COMENTARIOS];

        foreach ($cabecera as $i => $titulo) {
            $titulo = trim(preg_replace('/\s+/u', ' ', (string) $titulo));
            foreach ($patrones as $columna => $patron) {
                if ($columnas[$columna] === null && preg_match($patron, $titulo)) {
                    $columnas[$columna] = $i;

                    break;
                }
            }
        }

        if ($columnas['identificador'] === null || $columnas['nota'] === null || $columnas['maxima'] === null) {
            return null;
        }

        return compact('bom', 'separador', 'cabecera', 'lineas', 'columnas');
    }

    /** «Participante297035» → 297035; sin número al final, null (no es un participante). */
    private function participante(?string $texto): ?int
    {
        return preg_match('/(\d+)\s*$/', (string) $texto, $m) ? (int) $m[1] : null;
    }

    /** «8,50» o «8.50» → 8.5; lo que no sea un número («-», vacío) → null. */
    private function numero(?string $texto): ?float
    {
        $texto = str_replace(',', '.', trim((string) $texto));

        return is_numeric($texto) ? (float) $texto : null;
    }

    /** Si la hoja escribe los decimales con coma: lo dice la nota máxima («10,00»). */
    private function conComa(array $lineas, int $columna): bool
    {
        foreach ($lineas as $linea) {
            $maxima = trim((string) ($linea[$columna] ?? ''));
            if ($maxima !== '') {
                return str_contains($maxima, ',');
            }
        }

        return true;
    }
}

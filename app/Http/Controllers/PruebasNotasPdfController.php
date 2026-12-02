<?php

namespace App\Http\Controllers;

use App\Models\Asignatura;
use App\Models\Evaluacion;
use App\Services\Horarios\CuadroEvaluacion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Las notas de una asignatura en una evaluación, en papel (ver CuadroEvaluacion): una fila
 * por alumno y una columna por prueba activa, en el orden de impresión de las pruebas, con
 * la nota sobre 10. De una prueba con partes salen primero sus partes y después ella, con
 * la nota final. Al final de cada hoja, la media de la evaluación y su nota, y debajo la
 * media de cada columna. Es el mismo PDF desde la lista de pruebas y desde la pantalla de la evaluación.
 *
 * Compacto (casilla junto al botón): la mitad de margen y todas las columnas en la misma
 * hoja, llenándola a lo ancho; la letra, la normal si cabe y, si no, a la escala que quepa.
 * Los alumnos que no caben siguen en otra hoja.
 */
class PruebasNotasPdfController extends Controller
{
    /** Alumnos por hoja: con la letra grande del alumno, los que caben en un A4 apaisado. */
    private const ALUMNOS_POR_HOJA = 20;

    /** Columnas de notas por hoja: las que caben a lo ancho al lado de la columna de alumnos. */
    private const COLUMNAS_POR_HOJA = 10;

    /** De ellas, las de pruebas: las otras dos son la media de la evaluación y su nota, en todas las hojas. */
    private const PRUEBAS_POR_HOJA = self::COLUMNAS_POR_HOJA - 2;

    /** En milímetros, sin el relleno de las celdas: la columna de alumnos y las de notas con la letra normal. */
    private const ANCHO_ALUMNO = 76;

    private const ANCHO_COLUMNA = 163 / self::COLUMNAS_POR_HOJA;

    /**
     * Compacto: el ancho para la tabla y el relleno de cada columna, en milímetros. Entre los
     * márgenes (la mitad que en el normal) quedan 287, pero dompdf ensancha algo las columnas
     * (bordes, cabeceras en negrita): con 287 se comía unos 5 del margen derecho.
     */
    private const ANCHO_COMPACTO = 281;

    private const RELLENO_COMPACTO = 1.2;

    /** Compacto: alumnos por hoja con la letra normal (la mitad de margen deja sitio para más); con la letra a escala, más. */
    private const ALUMNOS_POR_HOJA_COMPACTO = 21;

    public function __invoke(Request $request, Asignatura $asignatura): Response
    {
        $datos = $request->validate(['evaluacion_id' => ['required', 'integer']]);
        $evaluacion = Evaluacion::with('curso')->findOrFail($datos['evaluacion_id']);

        // Solo asignaturas y evaluaciones del horario abierto, y solo si es de profesor.
        abort_unless(
            $asignatura->horario_id == session('horario_actual_id')
                && $asignatura->horario?->esDeProfesor()
                && $evaluacion->curso?->horario_id == $asignatura->horario_id,
            404
        );

        $cuadro = new CuadroEvaluacion($asignatura, $evaluacion);
        $compacto = $request->boolean('compacto');

        // Una hoja por cada tanda de alumnos y de pruebas (con sus partes delante): primero
        // todos los alumnos con las primeras pruebas y después, si hay más, otra vez los
        // alumnos con las siguientes. Cada hoja acaba con la media de la evaluación y su nota,
        // para que no queden solas en otra hoja, y la última de alumnos lleva la fila de medias.
        // En el compacto, todas las pruebas en una sola tanda.
        [$escala, $anchoAlumno, $anchoColumna, $alumnosPorHoja] = $compacto
            ? $this->medidasCompacto($cuadro->columnas->count() + 2)
            : [1, self::ANCHO_ALUMNO, self::ANCHO_COLUMNA, self::ALUMNOS_POR_HOJA];
        $hojas = [];
        $tandasApuntes = $cuadro->apuntes->chunk($alumnosPorHoja);
        $tandasPruebas = $compacto ? collect([$cuadro->columnas]) : $cuadro->columnas->chunk(self::PRUEBAS_POR_HOJA);
        foreach ($tandasPruebas as $tandaPruebas) {
            foreach ($tandasApuntes as $i => $tandaApuntes) {
                $hojas[] = [
                    'columnas' => $tandaPruebas->concat(['calculada', 'final']),
                    'apuntes'  => $tandaApuntes,
                    'medias'   => $i === $tandasApuntes->keys()->last(),
                ];
            }
        }

        $pdf = Pdf::loadView('pdf.pruebas-notas', [
            'cuadro'   => $cuadro,
            'hojas'    => $hojas,
            'compacto' => $compacto,
            'escala'   => $escala,
            // En milímetros, sin contar el relleno de las celdas (unos 3 por columna): el A4
            // apaisado deja 277 entre márgenes.
            'anchoAlumno'  => $anchoAlumno,
            'anchoColumna' => $anchoColumna,
        ])->setPaper('a4', 'landscape');

        // Inline: se abre en otra pestaña y de ahí se imprime o se guarda.
        return $pdf->stream('notas-'.Str::slug("{$asignatura->nombre} {$evaluacion->curso->nombre} {$evaluacion->nombre}").'.pdf');
    }

    /**
     * Las medidas del compacto con $columnas columnas de notas: [escala de la letra, ancho de
     * la columna de alumnos, ancho de cada columna de notas, alumnos por hoja]. La letra y la
     * columna de alumnos van a la escala que hace caber todo a lo ancho (como mucho, la
     * normal), y las columnas de notas se reparten lo que queda: la tabla llena la hoja.
     *
     * @return array{0: float, 1: float, 2: float, 3: int}
     */
    private function medidasCompacto(int $columnas): array
    {
        $relleno = ($columnas + 1) * self::RELLENO_COMPACTO;
        $escala = min(1, (self::ANCHO_COMPACTO - $relleno) / (self::ANCHO_ALUMNO + $columnas * self::ANCHO_COLUMNA));
        $anchoAlumno = self::ANCHO_ALUMNO * $escala;

        return [
            $escala,
            $anchoAlumno,
            (self::ANCHO_COMPACTO - $anchoAlumno - $relleno) / $columnas,
            (int) floor(self::ALUMNOS_POR_HOJA_COMPACTO / $escala),
        ];
    }
}

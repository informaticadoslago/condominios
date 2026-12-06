<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lo que se guarda de un alumno (por su apunte en la asignatura) en una prueba aparte de
     * la nota: el comentario y su número de participante en la tarea de Moodle con la que se
     * enlaza la prueba (ver Pruebas\Moodle). Va aparte de prueba_evaluable_notas porque puede
     * haber comentario o número sin nota, y una fila de notas es siempre una nota.
     *
     * El comentario es HTML, tal como viene de Moodle o lo deja el editor. Moodle da a cada
     * alumno un número distinto en cada tarea, así que el número es de la prueba y no del
     * alumno: no se repite dentro de la prueba (MySQL no compara los NULL en un índice único).
     *
     * Las dos FK son en cascada: la fila se va sola con la prueba o con el apunte.
     */
    public function up(): void
    {
        Schema::create('prueba_evaluable_alumnos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('prueba_id')->index('prueba_evaluable_alumnos_prueba_id_foreign');
            $table->unsignedBigInteger('asignatura_alumno_id')->index('prueba_evaluable_alumnos_asignatura_alumno_id_foreign');
            $table->unsignedBigInteger('participante_moodle')->nullable();
            $table->mediumText('comentario')->nullable();
            $table->timestamps();

            $table->unique(['prueba_id', 'asignatura_alumno_id']);
            $table->unique(['prueba_id', 'participante_moodle']);

            $table->foreign('prueba_id')->references('id')->on('pruebas_evaluables')->onUpdate('restrict')->onDelete('cascade');
            $table->foreign('asignatura_alumno_id')->references('id')->on('asignatura_alumnos')->onUpdate('restrict')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prueba_evaluable_alumnos');
    }
};

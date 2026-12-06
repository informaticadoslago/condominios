<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La hoja de calificaciones de Moodle importada en una prueba (ver Pruebas\Moodle), tal
     * cual se subió y con el nombre del fichero: al exportar se descarga esa misma hoja con
     * las notas y comentarios de la prueba, para volver a subirla a Moodle. Una por prueba;
     * importar otra la sustituye. Va aparte de pruebas_evaluables para no cargarla cada vez
     * que se lee una prueba. Se va sola con la prueba (FK en cascada).
     */
    public function up(): void
    {
        Schema::create('prueba_evaluable_hojas_moodle', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('prueba_id')->unique();
            $table->string('fichero');
            $table->mediumText('contenido');
            $table->timestamps();

            $table->foreign('prueba_id')->references('id')->on('pruebas_evaluables')->onUpdate('restrict')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prueba_evaluable_hojas_moodle');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pruebas tipo test. En una prueba con es_test, puntuacion_maxima es el número de
     * preguntas (cada bien vale 1) e incorrectas_por_correcta dice cuántas mal quitan una
     * bien (3: cada mal resta 1/3; 0: las mal no restan). En sus notas se guardan los
     * aciertos y los fallos del alumno, de los que sale la nota con la fracción exacta;
     * si la nota se escribe a mano, se importa o es NP, se quedan vacíos.
     */
    public function up(): void
    {
        Schema::table('pruebas_evaluables', function (Blueprint $table) {
            $table->boolean('es_test')->default(false)->after('tipo_calificacion');
            $table->unsignedTinyInteger('incorrectas_por_correcta')->default(0)->after('es_test');
        });

        Schema::table('prueba_evaluable_notas', function (Blueprint $table) {
            $table->unsignedSmallInteger('aciertos')->nullable()->after('nota_sobre_10');
            $table->unsignedSmallInteger('fallos')->nullable()->after('aciertos');
        });
    }

    public function down(): void
    {
        Schema::table('prueba_evaluable_notas', function (Blueprint $table) {
            $table->dropColumn(['aciertos', 'fallos']);
        });

        Schema::table('pruebas_evaluables', function (Blueprint $table) {
            $table->dropColumn(['es_test', 'incorrectas_por_correcta']);
        });
    }
};

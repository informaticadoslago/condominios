<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repescas: repesca_de_id es la prueba (la UD) que repesca. En la repesca de una prueba
     * con partes, cada parte apunta a la parte de la UD que repesca. La repesca no tiene peso
     * propio: lo que saca cada alumno va a la nota de la UD (ver Prueba::conRepesca).
     */
    public function up(): void
    {
        Schema::table('pruebas_evaluables', function (Blueprint $table) {
            $table->unsignedBigInteger('repesca_de_id')->nullable()->after('prueba_id')->index('pruebas_evaluables_repesca_de_id_foreign');

            $table->foreign('repesca_de_id')->references('id')->on('pruebas_evaluables')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::table('pruebas_evaluables', function (Blueprint $table) {
            $table->dropForeign(['repesca_de_id']);
            $table->dropColumn('repesca_de_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La prueba con partes no lleva fecha: la llevan sus partes. La columna admite vacío y
     * la obligación, para las demás, está en el formulario. Las que ya hay la pierden.
     */
    public function up(): void
    {
        Schema::table('pruebas_evaluables', function (Blueprint $table) {
            $table->date('fecha')->nullable()->change();
        });

        DB::table('pruebas_evaluables')->where('con_partes', true)->update(['fecha' => null]);
    }

    /** Las que quedan sin fecha toman la del inicio de su evaluación. */
    public function down(): void
    {
        DB::table('pruebas_evaluables')->whereNull('fecha')->update([
            'fecha' => DB::raw('(SELECT fecha_inicio FROM evaluaciones WHERE evaluaciones.id = pruebas_evaluables.evaluacion_id)'),
        ]);

        Schema::table('pruebas_evaluables', function (Blueprint $table) {
            $table->date('fecha')->nullable(false)->change();
        });
    }
};

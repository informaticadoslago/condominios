<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Días no lectivos de un curso: periodos (un festivo suelto es un periodo de un día)
     * en los que no hay clase y se pierden las sesiones de esos días. Caen dentro de las
     * fechas del curso y no se solapan entre sí; las fechas se comprueban desde la
     * aplicación (ver App\Models\DiaNoLectivo::seSolapa). No son nada sin su curso: se
     * borran con él.
     */
    public function up(): void
    {
        Schema::create('dias_no_lectivos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('curso_id')->index('dias_no_lectivos_curso_id_foreign');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->string('descripcion', 100);
            $table->timestamps();

            $table->foreign('curso_id')->references('id')->on('cursos')->onUpdate('restrict')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dias_no_lectivos');
    }
};

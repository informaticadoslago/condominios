<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La agenda de una asignatura (ver Agenda\Semana): lo previsto y lo realizado en cada día
     * de clase, una fila por asignatura y día. Solo hay fila en los días en los que se ha
     * escrito algo o se ha cambiado la UD. Las sesiones de ese día se guardan al apuntar, para
     * que un cambio en el horario semanal no cambie lo ya apuntado.
     *
     * La UD (unidad_didactica_id) solo se guarda en los días en los que se cambia: los demás
     * heredan la del día anterior, y el primero, la UD1 (ver AgendaDia::unidadHeredada()).
     */
    public function up(): void
    {
        Schema::create('agenda_dias', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('asignatura_id');
            $table->unsignedBigInteger('unidad_didactica_id')->nullable();
            $table->date('fecha');
            $table->unsignedTinyInteger('sesiones');
            $table->text('previsto')->nullable();
            $table->text('realizado')->nullable();
            $table->timestamps();

            $table->unique(['asignatura_id', 'fecha']);

            $table->foreign('asignatura_id')->references('id')->on('asignaturas')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign('unidad_didactica_id')->references('id')->on('unidades_didacticas')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_dias');
    }
};

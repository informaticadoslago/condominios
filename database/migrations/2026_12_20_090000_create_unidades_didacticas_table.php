<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Las unidades didácticas de una asignatura (UD1, UD2…): lo que se quiere dar en cada
     * una, sus sesiones previstas y su peso en la evaluación. Cuántas hay se pone en el
     * formulario de la asignatura, que crea o borra las filas (ver Asignaturas\Formulario).
     * Va antes que agenda_dias, que apunta a ella.
     */
    public function up(): void
    {
        Schema::create('unidades_didacticas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('asignatura_id');
            $table->unsignedTinyInteger('numero');
            $table->text('contenido')->nullable();
            $table->unsignedSmallInteger('sesiones')->nullable();
            $table->decimal('peso', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['asignatura_id', 'numero']);

            $table->foreign('asignatura_id')->references('id')->on('asignaturas')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unidades_didacticas');
    }
};

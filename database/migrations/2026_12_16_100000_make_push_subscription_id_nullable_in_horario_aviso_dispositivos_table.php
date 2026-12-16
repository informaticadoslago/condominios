<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Para distinguir "Todos" de "ninguno marcado": quien elige dispositivos en un horario
     * tiene ahí una fila sin dispositivo, además de una por cada marcado. Las listas que ya
     * hay reciben la suya y siguen igual.
     */
    public function up(): void
    {
        Schema::table('horario_aviso_dispositivos', function (Blueprint $table) {
            $table->unsignedBigInteger('push_subscription_id')->nullable()->change();
        });

        $listas = DB::table('horario_aviso_dispositivos')->select('user_id', 'horario_id')->distinct()->get();

        foreach ($listas as $lista) {
            DB::table('horario_aviso_dispositivos')->insert([
                'user_id' => $lista->user_id,
                'horario_id' => $lista->horario_id,
                'push_subscription_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('horario_aviso_dispositivos')->whereNull('push_subscription_id')->delete();

        Schema::table('horario_aviso_dispositivos', function (Blueprint $table) {
            $table->unsignedBigInteger('push_subscription_id')->nullable(false)->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lineas_remesas', function (Blueprint $table) {
            // Número del cargo (el adeudo que va al banco) dentro de la remesa. Al generarla
            // se pueden juntar los recibos de un mismo propietario y cuenta: entonces sus
            // líneas comparten número y el fichero lleva un solo adeudo por la suma. Cada
            // recibo sigue teniendo su línea, para que cobros, devoluciones y contabilidad
            // sigan yendo recibo a recibo.
            //
            // Nulo en las remesas anteriores y en las importadas de otro programa: cada
            // línea es su propio cargo.
            $table->unsignedInteger('cargo')->nullable()->after('recibo_id');
        });
    }

    public function down(): void
    {
        Schema::table('lineas_remesas', function (Blueprint $table) {
            $table->dropColumn('cargo');
        });
    }
};

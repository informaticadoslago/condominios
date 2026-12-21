<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La fecha de la factura se guardaba como texto dd/mm/aaaa (y, si el PDF traía algo que no
 * se reconocía, ese texto tal cual). Pasa a ser de tipo fecha y obligatoria: una factura
 * siempre tiene fecha válida.
 *
 * Si alguna factura no tiene una fecha válida, la migración se para antes de tocar nada y
 * dice cuáles son, para corregirlas a mano y volver a lanzarla.
 */
return new class extends Migration
{
    public function up(): void
    {
        $convertidas = [];
        $invalidas   = [];

        foreach (DB::table('facturas_proveedores')->orderBy('id')->get(['id', 'numero_factura', 'fecha_factura']) as $factura) {
            $fecha = $this->aFecha($factura->fecha_factura);

            if ($fecha === null) {
                $invalidas[] = sprintf('id %d (nº %s, fecha «%s»)', $factura->id, $factura->numero_factura ?? '-', $factura->fecha_factura ?? '');
            } else {
                $convertidas[$factura->id] = $fecha;
            }
        }

        if ($invalidas) {
            throw new RuntimeException(
                'Hay facturas de proveedores sin fecha válida; corríjalas (dd/mm/aaaa) y vuelva a migrar. No se ha cambiado nada: '
                . implode('; ', $invalidas)
            );
        }

        DB::transaction(function () use ($convertidas) {
            foreach ($convertidas as $id => $fecha) {
                DB::table('facturas_proveedores')->where('id', $id)->update(['fecha_factura' => $fecha]);
            }
        });

        Schema::table('facturas_proveedores', function (Blueprint $table) {
            $table->date('fecha_factura')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('facturas_proveedores', function (Blueprint $table) {
            $table->string('fecha_factura', 20)->nullable()->change();
        });

        DB::transaction(function () {
            foreach (DB::table('facturas_proveedores')->get(['id', 'fecha_factura']) as $factura) {
                [$anio, $mes, $dia] = explode('-', substr($factura->fecha_factura, 0, 10));

                DB::table('facturas_proveedores')
                    ->where('id', $factura->id)
                    ->update(['fecha_factura' => "{$dia}/{$mes}/{$anio}"]);
            }
        });
    }

    /** dd/mm/aaaa (lo único que se guardaba) a aaaa-mm-dd, o null si no es una fecha que exista. */
    private function aFecha(?string $texto): ?string
    {
        if (! $texto || ! preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', trim($texto), $m)) {
            return null;
        }

        [, $dia, $mes, $anio] = $m;

        if ((int) $anio < 1900 || (int) $anio > 2100 || ! checkdate((int) $mes, (int) $dia, (int) $anio)) {
            return null;
        }

        return "{$anio}-{$mes}-{$dia}";
    }
};

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Un recibo dentro de una remesa: el intento de cobro por domiciliación.
 *
 * Un recibo devuelto y vuelto a presentar tiene una línea por intento, cada una con su
 * propia devolución o su propio cobro. El importe es siempre el total del recibo: una
 * devolución SEPA no puede ser parcial.
 *
 * Varias líneas pueden ir en un mismo cargo (los recibos de un propietario juntados al
 * generar la remesa): comparten `cargo`, van al banco como un único adeudo por la suma y
 * el banco las devuelve juntas. Sin `cargo`, la línea es su propio cargo.
 */
class LineaRemesa extends Model
{
    protected $table = 'lineas_remesas';

    protected $fillable = [
        'remesa_id',
        'recibo_id',
        'cargo',
        'importe',
        'iban',
        'referencia_externa',
        'fecha_devolucion',
        'motivo_devolucion',
        'gastos_devolucion',
    ];

    protected $casts = [
        'cargo'             => 'integer',
        'importe'           => 'decimal:2',
        'fecha_devolucion'  => 'date',
        'gastos_devolucion' => 'decimal:2',
    ];

    public function remesa()
    {
        return $this->belongsTo(Remesa::class);
    }

    public function recibo()
    {
        return $this->belongsTo(Recibo::class);
    }

    public function cobros()
    {
        return $this->hasMany(Cobro::class);
    }

    public function scopeDevuelta($query)
    {
        return $query->whereNotNull('fecha_devolucion');
    }

    public function estaDevuelta(): bool
    {
        return $this->fecha_devolucion !== null;
    }

    /** Lo que identifica su cargo dentro de la remesa, para agrupar líneas ya cargadas. */
    public function claveCargo(): string
    {
        return $this->cargo !== null ? 'c'.$this->cargo : 'l'.$this->id;
    }

    /**
     * Las líneas que van en el mismo cargo que esta, ella incluida, por orden de id: la
     * primera es la que da nombre al adeudo en el fichero (ver FicheroRemesaSepa).
     *
     * @return Collection<int, LineaRemesa>
     */
    public function delMismoCargo(): Collection
    {
        if ($this->cargo === null) {
            return collect([$this]);
        }

        return static::where('remesa_id', $this->remesa_id)
            ->where('cargo', $this->cargo)
            ->orderBy('id')
            ->get();
    }

    /**
     * Agrupa líneas ya cargadas por su cargo, cada grupo por orden de id y los grupos en
     * el orden en que aparece su primera línea.
     *
     * @param  Collection<int, LineaRemesa>  $lineas
     * @return Collection<int, Collection<int, LineaRemesa>>
     */
    public static function porCargo(Collection $lineas): Collection
    {
        return $lineas->sortBy('id')
            ->groupBy(fn (self $linea) => $linea->claveCargo())
            ->map(fn (Collection $grupo) => $grupo->values())
            ->values();
    }
}

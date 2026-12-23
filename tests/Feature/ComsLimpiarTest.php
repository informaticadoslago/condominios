<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * condominios:coms-limpiar: borra de 'coms' los ZIP exportados y los restos de las
 * exportaciones con más de --horas (24 por defecto), y está programado los días 1 y 16 a las 00:01.
 */
class ComsLimpiarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('coms');
    }

    /** Crea un fichero en 'coms' con la fecha de hace tantas horas. */
    private function fichero(string $ruta, int $horas): void
    {
        Storage::disk('coms')->put($ruta, 'x');
        $this->envejecer($ruta, $horas);
    }

    private function envejecer(string $ruta, int $horas): void
    {
        touch(Storage::disk('coms')->path($ruta), now()->subHours($horas)->getTimestamp());
    }

    public function test_borra_los_zip_de_mas_de_24_horas_y_deja_lo_demas(): void
    {
        $this->fichero('horario-1-a-20261201_100000.zip', 25);
        $this->fichero('comunidad-1-b-20261201_100000.zip', 25);
        $this->fichero('contabilidad-1-c-20261201_100000.ZIP', 25);
        $this->fichero('horario-2-d-20261223_100000.zip', 23);
        $this->fichero('notas.txt', 100);

        $this->artisan('condominios:coms-limpiar')
            ->expectsOutput('Limpieza de coms: 3 ZIP y 0 restos de exportaciones de más de 24 horas.')
            ->assertExitCode(0);

        $disco = Storage::disk('coms');
        $this->assertFalse($disco->exists('horario-1-a-20261201_100000.zip'));
        $this->assertFalse($disco->exists('comunidad-1-b-20261201_100000.zip'));
        $this->assertFalse($disco->exists('contabilidad-1-c-20261201_100000.ZIP'));
        $this->assertTrue($disco->exists('horario-2-d-20261223_100000.zip'));
        $this->assertTrue($disco->exists('notas.txt'));
    }

    public function test_borra_los_restos_viejos_de_las_exportaciones(): void
    {
        // Carpetas de estado de exportaciones de horario y temporales de los ZIP.
        $this->fichero('exportaciones-horario/vieja/salida.log', 25);
        $this->fichero('exportaciones-horario/vieja/fin', 25);
        $this->envejecer('exportaciones-horario/vieja', 25);
        $this->fichero('exportaciones-horario/nueva/salida.log', 1);
        $this->fichero('tmp/vieja/datos.xml', 25);
        $this->envejecer('tmp/vieja', 25);
        $this->fichero('tmp/nueva/datos.xml', 1);
        $this->fichero('tmp/suelto.xml', 25);

        // Carpeta vieja con algo reciente dentro: sigue viva, no se borra.
        $this->fichero('exportaciones-horario/viva/salida.log', 0);
        $this->envejecer('exportaciones-horario/viva', 25);

        // Una carpeta que no es de exportaciones no se toca.
        $this->fichero('otra/vieja.zip', 100);

        $this->artisan('condominios:coms-limpiar')
            ->expectsOutput('Limpieza de coms: 0 ZIP y 3 restos de exportaciones de más de 24 horas.')
            ->assertExitCode(0);

        $disco = Storage::disk('coms');
        $this->assertFalse($disco->exists('exportaciones-horario/vieja'));
        $this->assertFalse($disco->exists('tmp/vieja'));
        $this->assertFalse($disco->exists('tmp/suelto.xml'));
        $this->assertTrue($disco->exists('exportaciones-horario/nueva/salida.log'));
        $this->assertTrue($disco->exists('exportaciones-horario/viva/salida.log'));
        $this->assertTrue($disco->exists('tmp/nueva/datos.xml'));
        $this->assertTrue($disco->exists('otra/vieja.zip'));
    }

    public function test_horas_cambia_el_plazo(): void
    {
        $this->fichero('horario-1-a-20261201_100000.zip', 30);

        $this->artisan('condominios:coms-limpiar', ['--horas' => 48])->assertExitCode(0);
        $this->assertTrue(Storage::disk('coms')->exists('horario-1-a-20261201_100000.zip'));

        $this->artisan('condominios:coms-limpiar', ['--horas' => 12])->assertExitCode(0);
        $this->assertFalse(Storage::disk('coms')->exists('horario-1-a-20261201_100000.zip'));
    }

    public function test_horas_no_valido_no_borra_nada(): void
    {
        $this->fichero('horario-1-a-20261201_100000.zip', 30);

        foreach (['0', '-5', 'abc', '1.5'] as $horas) {
            $this->artisan('condominios:coms-limpiar', ['--horas' => $horas])
                ->expectsOutput('--horas tiene que ser un número entero de 1 o más.')
                ->assertExitCode(1);
        }

        $this->assertTrue(Storage::disk('coms')->exists('horario-1-a-20261201_100000.zip'));
    }

    public function test_esta_programado_los_dias_1_y_16_a_las_0001(): void
    {
        $eventos = collect(app(Schedule::class)->events())
            ->filter(fn ($evento) => str_contains((string) $evento->command, 'condominios:coms-limpiar'));

        $this->assertCount(1, $eventos);
        $this->assertSame('1 0 1,16 * *', $eventos->first()->expression);
        $this->assertStringContainsString('condominios:coms-limpiar --horas=24', $eventos->first()->command);
    }
}

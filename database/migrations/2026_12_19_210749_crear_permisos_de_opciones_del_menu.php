<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos de las opciones del menú lateral que no tenían ninguno. Se crean sin
 * asignarlos a ningún rol (hasta que se den, solo entra el super-admin), salvo los de
 * Maestros, que van todos al rol maestros-administrador.
 */
return new class extends Migration
{
    private const PERMISOS = [
        // Gestión horaria
        'gestion-horaria',
        'horario-list',
        'tipo-evento-list',
        // Maestros
        'entidad-bancaria-list',
        'forma-pago-list',
        'pais-list',
        'periodicidad-pago-list',
        'tipo-ocupacion-list',
        'tipo-inmueble-list',
        'tipo-cuenta-contable-list',
        'estado-presupuesto-list',
        'tipo-directivo-list',
        'tipo-horario-list',
        // Administración de sistema
        'empresa-edit',
        'job-list',
        'comunidad-importar',
    ];

    private const ROL_MAESTROS = 'maestros-administrador';

    private const PERMISOS_MAESTROS = [
        'menu-maestros',
        'entidad-bancaria-list',
        'forma-pago-list',
        'pais-list',
        'periodicidad-pago-list',
        'tipo-ocupacion-list',
        'tipo-inmueble-list',
        'tipo-cuenta-contable-list',
        'estado-presupuesto-list',
        'tipo-directivo-list',
        'tipo-horario-list',
    ];

    public function up(): void
    {
        foreach ([...self::PERMISOS, ...self::PERMISOS_MAESTROS] as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }

        Role::firstOrCreate(['name' => self::ROL_MAESTROS, 'guard_name' => 'web'])
            ->givePermissionTo(self::PERMISOS_MAESTROS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', self::ROL_MAESTROS)->where('guard_name', 'web')->delete();
        Permission::whereIn('name', self::PERMISOS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

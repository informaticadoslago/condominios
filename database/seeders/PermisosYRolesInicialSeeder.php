<?php
namespace Database\Seeders;

use App\Models\Comunidad;
use App\Models\EmpresaContable;
use App\Models\Horario;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermisosYRolesInicialSeeder extends Seeder
{

    private function crearpermisos($permisos): void
    {
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso,
                'guard_name'                      => 'web']);
        }
    }

    private function crearRol($rol): void
    {
        Role::firstOrCreate(['name' => $rol]);
    }

    private function asignarPermisos($rol, $permisos, $sync = false)
    {
        $this->crearpermisos($permisos);
        $this->crearRol($rol);
        $role = Role::where('name', $rol)->first();
        if ($role) {
            if ($sync) {
                $role->syncPermissions($permisos);
            } else {
                $role->givePermissionTo($permisos);
            }
        }
        return $role;
    }

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // El seeder es la única fuente de verdad: se borra todo (permisos, roles y sus
        // asignaciones a usuarios) y se reconstruye desde cero. El super-admin no lo
        // gestiona este seeder, así que se salva de la quema.
        Permission::query()->delete();
        Role::where('name', '<>', config('doslago.superadmin.nombre_rol'))->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos_administrativo = [
            'download-create',
            'download-delete',
            'download-edit',
            'download-list',
            'download-show',
            
            'inicio-cumpleaños-show',
            'inicio-favoritos-show',
            'inicio-situacion-show',
            'menu-informes',
        ];
        $this->asignarPermisos('administrativo', $permisos_administrativo, true);

        $permisos_administrativo_comunidad = [
            'comunidad-create',
            'comunidad-delete',
            'comunidad-edit',
            'comunidad-list',
            // Entradas del menú principal: gestión de comunidades y gestión contable.
            'gestion-comunidad',
        ];

         $this->asignarPermisos('administrativo_comunidad', $permisos_administrativo_comunidad, true);

        $permisos_administrativo_contabilidad = [
            'asiento-contable-list',
            'cuenta-contable-create',
            'cuenta-contable-delete',
            'cuenta-contable-edit',
            'cuenta-contable-list',
            'empresa-contable-create',
            'empresa-contable-delete',
            'empresa-contable-edit',
            'empresa-contable-list',
            // Entradas del menú principal: gestión de comunidades y gestión contable.
            'gestion-contable',
        ];
         $this->asignarPermisos('administrativo_contabilidad', $permisos_administrativo_contabilidad, true);

        $permisos_admin_contabilidad = [
            'asiento-contable-delete',
            'asiento-contable-edit',
        ];
         $this->asignarPermisos('admin_contabilidad', $permisos_admin_contabilidad, true);

         $permisos = [
            'configuracion-delete',
            'configuracion-edit',
            'configuracion-list',
            // Pantalla de tokens de API: caducidad por defecto y revocar los de cualquiera.
            'configuracion-token',
            'correo-enviado-list',
            'correo-prueba-enviar',
            'global-configuracion',
            'log-viewer-admin',
            'operador-list',
            'permiso-create',
            'permiso-delete',
            'permiso-edit',
            'permiso-list',
            'persona-cambiarde',
            'persona-create',
            'persona-delete',
            'persona-edit',
            'persona-list',
            'personal-data-list',
            'personas-anonimizar',
            'role-create',
            'role-delete',
            'role-edit',
            'role-list',
            'user-2fa',
            'user-create',
            'user-delete',
            'user-edit',
            'user-email-verify',
            'user-list',
            'user-password-reset',
            'user-sendwelcomeemails',
        ];

        // admin lleva TODO: lo de administrativo más lo suyo propio.
        $this->asignarPermisos('admin', $permisos, true);

        $permisos_noadmin = [
            'anonimiza-list',
            'api-access',
            'backup-module',
            'backup-delete',
            'backup-download',
            'backup-list',
            'menu-administracion-sistema',
            'menu-maestros',
            'puede-impersonate',
            // Opciones del menú lateral (sin rol: hasta que se den, solo el super-admin).
            'gestion-horaria',
            'horario-list',
            'tipo-evento-list',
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
            'empresa-edit',
            'job-list',
            'comunidad-importar',
        ];

        $this->crearpermisos($permisos_noadmin);

        // Maestros: un rol con todos sus permisos.
        $this->asignarPermisos('maestros-administrador', [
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
        ], true);

        // Roles puerta de entrada: quien tenga cada uno accede a TODAS las comunidades,
        // empresas contables u horarios de ese apartado respectivamente, sin permisos
        // propios (esos los dan los demás roles).
        $this->crearRol('global-comunidad');
        $this->crearRol('global-contabilidad');
        $this->crearRol('global-horario');

        // El super-admin se salva del borrado de roles de arriba, pero sus
        // asignaciones de rol NO: hay que devolverle aquí los roles puerta. En una base
        // nueva su rol aún no existe (lo crea condominios:install) y User::role()
        // lanzaría RoleDoesNotExist: entonces no hay nadie a quien devolvérselos.
        if (Role::where('name', config('doslago.superadmin.nombre_rol'))->exists()) {
            User::role(config('doslago.superadmin.nombre_rol'))->get()->each(
                fn (User $user) => $user->assignRole(['global-comunidad', 'global-contabilidad', 'global-horario'])
            );
        }

        $permisos_usuario = [
            'usuario-perfil',
        ];
        $this->asignarPermisos('user', $permisos_usuario, true);

        $this->recrearRolesPuerta();
    }

    /**
     * El delete() de arriba se lleva por delante los roles puerta (comunidad-{id},
     * empresa-contable-{id}, horario-{id}): no los gestiona este seeder, así que sin esto
     * cada reseed dejaría a todos los usuarios sin acceso a lo que ya tenían creado.
     *
     * En una base nueva este seeder corre desde la migración seed_permisos_roles_y_superadmin,
     * antes de que existan esas tablas: entonces no hay nada que recrear.
     */
    private function recrearRolesPuerta(): void
    {
        if (Schema::hasTable('comunidades')) {
            Comunidad::all()->each(fn (Comunidad $comunidad) => Role::firstOrCreate(
                ['name' => $comunidad->nombreRol(), 'guard_name' => 'web']
            ));
        }

        if (Schema::hasTable('empresas_contables')) {
            EmpresaContable::all()->each(fn (EmpresaContable $empresaContable) => Role::firstOrCreate(
                ['name' => $empresaContable->nombreRol(), 'guard_name' => 'web']
            ));
        }

        if (Schema::hasTable('horarios')) {
            Horario::all()->each(fn (Horario $horario) => Role::firstOrCreate(
                ['name' => $horario->nombreRol(), 'guard_name' => 'web']
            ));
        }
    }
}

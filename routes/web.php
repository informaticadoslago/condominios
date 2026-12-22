<?php

use App\Http\Controllers\BackupDescargaController;
use App\Http\Controllers\ComunidadContextoController;
use App\Http\Controllers\ConvocatoriaJuntaCartaController;
use App\Http\Controllers\ConvocatoriaJuntaCartaInmuebleController;
use App\Http\Controllers\ConfirmarCorreoPropietarioController;
use App\Http\Controllers\ConfirmarCorreoUsuarioController;
use App\Http\Controllers\DocumentoDescargaController;
use App\Http\Controllers\DocumentoVistaController;
use App\Http\Controllers\EventosIcsController;
use App\Http\Controllers\EventosPdfController;
use App\Http\Controllers\FichasPropietariosPdfController;
use App\Http\Controllers\HorarioContextoController;
use App\Http\Controllers\HorarioRejillaPdfController;
use App\Http\Controllers\MandatoSepaPlantillaController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\MovimientosContablesPdfController;
use App\Http\Controllers\PresupuestoConceptosPdfController;
use App\Http\Controllers\PresupuestoRepartoPdfController;
use App\Http\Controllers\RemesaFicheroController;
use App\Http\Controllers\PruebasNotasPdfController;
use App\Http\Controllers\RemesaInformePdfController;
use App\Livewire\Remesas\Lista as RemesasLista;
use App\Http\Controllers\EmpresaContableContextoController;
use App\Livewire\AdministracionSistema\Backups\Lista as BackupsLista;
use App\Livewire\AdministracionSistema\Comunidades\Importar as ComunidadesImportar;
use App\Livewire\AdministracionSistema\CorreosEnviados\Lista as CorreosEnviadosLista;
use App\Livewire\AdministracionSistema\Empresa\Editar as EmpresaEditar;
use App\Livewire\AdministracionSistema\Jobs\Lista as JobsLista;
use App\Livewire\AdministracionSistema\Permisos\Lista as PermisosLista;
use App\Livewire\AdministracionSistema\Personas\Lista as PersonasLista;
use App\Livewire\AdministracionSistema\PruebasCorreo\Formulario as PruebasCorreoFormulario;
use App\Livewire\AdministracionSistema\Roles\Lista as RolesLista;
use App\Livewire\AdministracionSistema\TokensApi\Lista as AdminTokensApiLista;
use App\Livewire\AdministracionSistema\Usuarios\Lista as UsuariosLista;
use App\Livewire\AsientosContables\Formulario as AsientosContablesFormulario;
use App\Livewire\AsientosContables\Lista as AsientosContablesLista;
use App\Livewire\Catalogos\Lista as CatalogosLista;
use App\Livewire\ComisionesBancarias\Formulario as ComisionesBancariasFormulario;
use App\Livewire\ComisionesBancarias\Lista as ComisionesBancariasLista;
use App\Livewire\MovimientosBancarios\Lista as MovimientosBancariosLista;
use App\Livewire\Comunidades\Lista as ComunidadesLista;
use App\Livewire\ConvocatoriasJuntas\Lista as ConvocatoriasJuntasLista;
use App\Livewire\Directivos\Lista as DirectivosLista;
use App\Livewire\GruposDeReparto\Lista as GruposDeRepartoLista;
use App\Livewire\CuentasContables\Lista as CuentasContablesLista;
use App\Livewire\EjerciciosContables\Lista as EjerciciosContablesLista;
use App\Livewire\EmpresasContables\Lista as EmpresasContablesLista;
use App\Livewire\Facturas\Crear as FacturasCrear;
use App\Livewire\Facturas\Lista as FacturasLista;
use App\Livewire\PlanDeCuentas\Lista as PlanDeCuentasLista;
use App\Livewire\Inmuebles\Formulario as InmueblesFormulario;
use App\Livewire\Inmuebles\Lista as InmueblesLista;
use App\Livewire\Maestros\EntidadesBancarias\Lista as EntidadesBancariasLista;
use App\Livewire\MayorContable\Lista as MayorContableLista;
use App\Livewire\MovimientosContables\Lista as MovimientosContablesLista;
use App\Livewire\SumasYSaldos\Lista as SumasYSaldosLista;
use App\Livewire\Propietarios\Formulario as PropietariosFormulario;
use App\Livewire\Propietarios\Lista as PropietariosLista;
use App\Livewire\Proveedores\Lista as ProveedoresLista;
use App\Livewire\Maestros\FormasDePago\Lista as FormasDePagoLista;
use App\Livewire\Maestros\Paises\Lista as PaisesLista;
use App\Livewire\Horarios\Lista as HorariosLista;
use App\Livewire\Horarios\DiasSesiones as HorariosDiasSesiones;
use App\Livewire\Horarios\Rejilla as HorariosRejilla;
use App\Livewire\Asignaturas\Lista as AsignaturasLista;
use App\Livewire\Agenda\Semana as AgendaSemana;
use App\Livewire\UnidadesDidacticas\Pestanas as UnidadesDidacticasPestanas;
use App\Livewire\Alumnos\Lista as AlumnosLista;
use App\Livewire\Cursos\Lista as CursosLista;
use App\Livewire\DiasNoLectivos\Lista as DiasNoLectivosLista;
use App\Livewire\Evaluaciones\Lista as EvaluacionesLista;
use App\Livewire\Pruebas\Lista as PruebasLista;
use App\Livewire\Pruebas\Notas as PruebasNotas;
use App\Livewire\Pruebas\NotasEvaluacion as PruebasNotasEvaluacion;
use App\Livewire\Pruebas\NotasPartes as PruebasNotasPartes;
use App\Livewire\Modulos\Lista as ModulosLista;
use App\Livewire\Eventos\Lista as EventosLista;
use App\Livewire\Maestros\Periodicidades\Lista as PeriodicidadesLista;
use App\Livewire\Presupuestos\Conceptos as PresupuestosConceptos;
use App\Livewire\Presupuestos\Lista as PresupuestosLista;
use App\Livewire\Presupuestos\Reparto as PresupuestosReparto;
use App\Livewire\Recibos\Lista as RecibosLista;
use App\Livewire\TokensApi\Lista as TokensApiLista;
use Illuminate\Support\Facades\Route;
use Lab404\Impersonate\Controllers\ImpersonateController;

Route::get('/phpinfo', function () {
    abort_unless(config('app.debug'), 403);
    phpinfo();
});

Route::get('/', function () {
    return view('welcome');
});

Route::get('/confirmar-correo/{usuario}', ConfirmarCorreoUsuarioController::class)
    ->middleware('signed')
    ->name('usuarios.confirmar-correo');

// El propietario no es usuario de la aplicación: llega desde el correo, sin sesión.
Route::get('/confirmar-correo-propietario/{contacto}', ConfirmarCorreoPropietarioController::class)
    ->middleware('signed')
    ->name('propietarios.confirmar-correo');

// Suscripción al calendario de eventos (exámenes, juntas…) de un horario: la piden
// Google, el iPhone… sin sesión. El código secreto de la URL hace de llave. La dirección
// examenes.ics es la de cuando solo había exámenes: quien se suscribió entonces la tiene
// guardada en su calendario, así que tiene que seguir respondiendo.
Route::get('/calendario/{token}/eventos.ics', EventosIcsController::class)->name('eventos.ics');
Route::get('/calendario/{token}/examenes.ics', EventosIcsController::class)->name('examenes.ics');

// El navegador pide el manifest sin sesión (lo necesita el iPhone para las notificaciones).
Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    // Los tokens de API de cada uno: cuelga del menú de la cuenta, no de una comunidad
    // ni de una empresa contable activa.
    Route::get('/tokens-api', TokensApiLista::class)->name('tokens-api.index');

    // Cambio de contexto: entrar/salir de una comunidad
    Route::get('/comunidad/{comunidad}/entrar', [ComunidadContextoController::class, 'entrar'])->name('comunidad.entrar');
    Route::get('/comunidad/salir', [ComunidadContextoController::class, 'salir'])->name('comunidad.salir');

    // Cambio de contexto: entrar/salir de un horario (entorno independiente de
    // comunidad y empresa contable)
    Route::get('/horario/{horario}/entrar', [HorarioContextoController::class, 'entrar'])->name('horario.entrar');
    Route::get('/horario/salir', [HorarioContextoController::class, 'salir'])->name('horario.salir');

    Route::middleware('horario.activa')->group(function () {
        Route::get('/dashboard-horario', function () {
            return view('dashboard-horario', [
                'horario' => \App\Models\Horario::find(session('horario_actual_id')),
            ]);
        })->name('dashboard-horario');

        Route::get('/modulos', ModulosLista::class)->name('modulos.index');
        Route::get('/asignaturas', AsignaturasLista::class)->name('asignaturas.index');
        // Alumnos de una asignatura, solo en horarios de profesor. El nombre empieza por
        // 'asignaturas.' para que el menú siga marcando Asignaturas.
        Route::get('/asignaturas/{asignatura}/alumnos', AlumnosLista::class)->name('asignaturas.alumnos');
        // Pruebas evaluables de una asignatura y las notas de cada prueba; igual, solo de profesor.
        Route::get('/asignaturas/{asignatura}/pruebas', PruebasLista::class)->name('asignaturas.pruebas');
        Route::get('/asignaturas/{asignatura}/pruebas/pdf', PruebasNotasPdfController::class)->name('asignaturas.pruebas.pdf');
        Route::get('/asignaturas/{asignatura}/pruebas/evaluacion/{evaluacion}', PruebasNotasEvaluacion::class)->name('asignaturas.pruebas.evaluacion');
        Route::get('/asignaturas/{asignatura}/pruebas/{prueba}/notas', PruebasNotas::class)->name('asignaturas.pruebas.notas');
        Route::get('/asignaturas/{asignatura}/pruebas/{prueba}/partes', PruebasNotasPartes::class)->name('asignaturas.pruebas.partes');
        // Unidades didácticas de una asignatura, una pestaña por UD; igual, solo de profesor.
        Route::get('/asignaturas/{asignatura}/unidades', UnidadesDidacticasPestanas::class)->name('asignaturas.unidades');
        // Agenda de una asignatura (previsto y realizado de cada día de clase); igual, solo de profesor.
        Route::get('/asignaturas/{asignatura}/agenda', AgendaSemana::class)->name('asignaturas.agenda');
        // Cursos, sus evaluaciones y sus días no lectivos, solo en horarios de profesor. El
        // nombre de las dos últimas empieza por 'cursos.' para que el menú siga marcando Cursos.
        Route::get('/cursos', CursosLista::class)->name('cursos.index');
        Route::get('/cursos/{curso}/evaluaciones', EvaluacionesLista::class)->name('cursos.evaluaciones');
        Route::get('/cursos/{curso}/dias-no-lectivos', DiasNoLectivosLista::class)->name('cursos.dias-no-lectivos');
        Route::get('/dias-sesiones', HorariosDiasSesiones::class)->name('dias-sesiones.edit');
        Route::get('/rejilla', HorariosRejilla::class)->name('rejilla.edit');
        Route::get('/rejilla/pdf', HorarioRejillaPdfController::class)->name('rejilla.pdf');
        Route::get('/eventos', EventosLista::class)->name('eventos.index');
        Route::get('/eventos/pdf', EventosPdfController::class)->name('eventos.pdf');
    });

    // Rutas de Administración del Sistema
    Route::prefix('administracion-sistema')->name('sysadmin.')->group(function () {
        Route::get('/personas', PersonasLista::class)
            ->can('menu-administracion-sistema')
            ->can('persona-list')
            ->name('personas.index');
        // Route::get('/personas/{persona}/modificar', PersonasEditar::class)
        //     ->name('personas.edit'); // ->can('sistema-personas-editar')

        // Añade aquí las demás rutas cuando las tengas:
        Route::get('/empresa', EmpresaEditar::class)
            ->can('menu-administracion-sistema')
            ->can('empresa-edit')
            ->name('empresa.edit');
        Route::get('/usuarios', UsuariosLista::class)
            ->can('user-list')
            ->name('usuarios.index');
        Route::get('/roles', RolesLista::class)
            ->can('role-list')
            ->name('roles.index');
        Route::get('/permisos', PermisosLista::class)
            ->can('permiso-list')
            ->name('permisos.index');
        Route::get('/tokens-api', AdminTokensApiLista::class)
            ->can('configuracion-token')
            ->name('tokens-api.index');
        Route::get('/correos-enviados', CorreosEnviadosLista::class)
            ->can('correo-enviado-list')
            ->name('correos-enviados.index');
        Route::get('/pruebas-correo', PruebasCorreoFormulario::class)
            ->can('correo-prueba-enviar')
            ->name('pruebas-correo.index');
        Route::get('/jobs', JobsLista::class)
            ->can('menu-administracion-sistema')
            ->can('job-list')
            ->name('jobs.index');
        Route::get('/backups', BackupsLista::class)
            ->can('menu-administracion-sistema')
            ->can('backup-list')
            ->name('backups.index');
        Route::get('/backups/{fichero}/descargar', BackupDescargaController::class)
            ->where('fichero', '.*')
            ->can('backup-download')
            ->name('backups.download');
        Route::get('/comunidades/importar', ComunidadesImportar::class)
            ->can('menu-administracion-sistema')
            ->can('comunidad-importar')
            ->name('comunidades.importar');
    });

    // Los mismos permisos que el menú lateral: el grupo «Gestión administrativa» y su
    // entrada «Comunidades».
    Route::get('/comunidades', ComunidadesLista::class)
        ->can('gestion-comunidad')
        ->can('comunidad-list')
        ->name('comunidades.index');

    // Rutas de una comunidad: exigen comunidad activa en sesión y acceso a ella.
    Route::middleware('comunidad.activa')->group(function () {
        Route::get('/dashboard-comunidad', function () {
            return view('dashboard-comunidad', [
                'comunidad' => \App\Models\Comunidad::find(session('comunidad_actual_id')),
            ]);
        })->name('dashboard-comunidad');
        Route::get('/propietarios', PropietariosLista::class)->name('propietarios.index');
        Route::get('/propietarios/nuevo', PropietariosFormulario::class)->name('propietarios.crear');
        Route::get('/propietarios/{propietario}/editar', PropietariosFormulario::class)->name('propietarios.editar');
        Route::get('/proveedores', ProveedoresLista::class)->name('proveedores.index');
        Route::get('/facturas', FacturasLista::class)->name('facturas.index');
        // Alta de facturas en serie, sin papel (la importación de PDFs sigue en la lista).
        Route::get('/facturas/nueva', FacturasCrear::class)->name('facturas.crear');
        Route::get('/documentos/{documento}/descargar', DocumentoDescargaController::class)->name('documentos.download');
        Route::get('/documentos/{documento}/ver', DocumentoVistaController::class)->name('documentos.ver');
        // Plantilla del mandato SEPA, para imprimir o mandar al propietario: la del
        // asistente del inmueble (a nombre de una persona) y la de las listas de
        // propietarios e inmuebles (una hoja por marcado, o una en blanco).
        Route::get('/mandatos-sepa/plantilla', [MandatoSepaPlantillaController::class, 'lote'])->name('mandatos-sepa.plantilla-lote');
        Route::get('/mandatos-sepa/plantilla/{personaComunidad}', [MandatoSepaPlantillaController::class, 'persona'])->name('mandatos-sepa.plantilla');
        Route::get('/remesas', RemesasLista::class)->name('remesas.index');
        Route::get('/remesas/{remesa}/fichero', RemesaFicheroController::class)->name('remesas.fichero');
        Route::get('/remesas/{remesa}/informe', RemesaInformePdfController::class)->name('remesas.informe');
        Route::get('/comisiones-bancarias', ComisionesBancariasLista::class)->name('comisiones-bancarias.index');
        Route::get('/comisiones-bancarias/nueva', ComisionesBancariasFormulario::class)->name('comisiones-bancarias.crear');
        Route::get('/movimientos-bancarios', MovimientosBancariosLista::class)->name('movimientos-bancarios.index');
        Route::get('/inmuebles', InmueblesLista::class)->name('inmuebles.index');
        Route::get('/inmuebles/nuevo', InmueblesFormulario::class)->name('inmuebles.crear');
        // Media hoja por inmueble con sus propietarios: los marcados en la lista o, sin ninguno, todos.
        Route::get('/inmuebles/fichas-propietarios', FichasPropietariosPdfController::class)->name('inmuebles.fichas-propietarios');
        Route::get('/inmuebles/{inmueble}/editar', InmueblesFormulario::class)->name('inmuebles.editar');
        Route::get('/grupos-de-reparto', GruposDeRepartoLista::class)->name('grupos-de-reparto.index');
        Route::get('/presupuestos', PresupuestosLista::class)->name('presupuestos.index');
        Route::get('/presupuestos/{presupuesto}/conceptos', PresupuestosConceptos::class)->name('presupuestos.conceptos');
        Route::get('/presupuestos/{presupuesto}/conceptos/pdf', PresupuestoConceptosPdfController::class)->name('presupuestos.conceptos.pdf');
        Route::get('/presupuestos/{presupuesto}/reparto', PresupuestosReparto::class)->name('presupuestos.reparto');
        Route::get('/presupuestos/{presupuesto}/reparto/pdf', PresupuestoRepartoPdfController::class)->name('presupuestos.reparto.pdf');
        Route::get('/recibos', RecibosLista::class)->name('recibos.index');
        Route::get('/convocatorias-juntas', ConvocatoriasJuntasLista::class)->name('convocatorias-juntas.index');
        Route::get('/directivos', DirectivosLista::class)->name('directivos.index');
        Route::get('/convocatorias-juntas/{convocatoriaJunta}/carta', ConvocatoriaJuntaCartaController::class)->name('convocatorias-juntas.carta');
        Route::get('/convocatorias-juntas/{convocatoriaJunta}/carta/{inmueble}', ConvocatoriaJuntaCartaInmuebleController::class)->name('convocatorias-juntas.carta-inmueble');
    });

    // Gestión contable: módulo independiente de comunidades (empresas por CIF).
    Route::get('/empresas-contables', EmpresasContablesLista::class)
        ->can('gestion-contable')->can('empresa-contable-list')
        ->name('empresas-contables.index');
    Route::get('/empresa-contable/{empresaContable}/entrar', [EmpresaContableContextoController::class, 'entrar'])->name('empresa-contable.entrar');
    Route::get('/empresa-contable/salir', [EmpresaContableContextoController::class, 'salir'])->name('empresa-contable.salir');

    // Cuentas contables: las cuentas maestras (empresa_contable_id nulo), sin
    // asignar a ninguna empresa todavía. No exige empresa contable activa.
    Route::get('/cuentas-contables', CuentasContablesLista::class)
        ->can('gestion-contable')->can('cuenta-contable-list')
        ->name('cuentas-contables.index');

    Route::middleware('empresa-contable.activa')->group(function () {
        Route::get('/dashboard-contable', function () {
            return view('dashboard-contable', [
                'empresaContable' => \App\Models\EmpresaContable::find(session('empresa_contable_actual_id')),
            ]);
        })->name('dashboard-contable');
        Route::get('/plan-de-cuentas', PlanDeCuentasLista::class)->name('plan-de-cuentas.index');
        Route::get('/ejercicios-contables', EjerciciosContablesLista::class)->name('ejercicios-contables.index');
        Route::get('/asientos-contables', AsientosContablesLista::class)->name('asientos-contables.index');
        Route::get('/asientos-contables/{ejercicioContable}/nuevo', AsientosContablesFormulario::class)->name('asientos-contables.crear');
        Route::get('/mayor-contable', MayorContableLista::class)->name('mayor-contable.index');
        Route::get('/sumas-y-saldos', SumasYSaldosLista::class)->name('sumas-y-saldos.index');
        Route::get('/movimientos-contables', MovimientosContablesLista::class)->name('movimientos-contables.index');
        // El mismo informe en A4 apaisado, con el rango que se le haya puesto en pantalla.
        Route::get('/movimientos-contables/pdf', MovimientosContablesPdfController::class)->name('movimientos-contables.pdf');
    });

    // Maestros
    // Maestros: el permiso del grupo del menú y el de cada opción.
    Route::get('/entidades-bancarias', EntidadesBancariasLista::class)
        ->can('menu-maestros')->can('entidad-bancaria-list')->name('entidades-bancarias.index');
    Route::get('/formas-de-pago', FormasDePagoLista::class)
        ->can('menu-maestros')->can('forma-pago-list')->name('formas-de-pago.index');
    Route::get('/paises', PaisesLista::class)
        ->can('menu-maestros')->can('pais-list')->name('paises.index');
    Route::get('/periodicidades', PeriodicidadesLista::class)
        ->can('menu-maestros')->can('periodicidad-pago-list')->name('periodicidades.index');

    // Gestión horaria
    Route::get('/horarios', HorariosLista::class)
        ->can('gestion-horaria')->can('horario-list')
        ->name('horarios.index');

    // Catálogos simples (mismo par Lista/Formulario, ver config/catalogos.php)
    Route::get('/catalogos/tipo-ocupaciones', CatalogosLista::class)->defaults('clave', 'tipo-ocupaciones')
        ->can('menu-maestros')->can('tipo-ocupacion-list')->name('catalogos.tipo-ocupaciones');
    Route::get('/catalogos/tipo-inmuebles', CatalogosLista::class)->defaults('clave', 'tipo-inmuebles')
        ->can('menu-maestros')->can('tipo-inmueble-list')->name('catalogos.tipo-inmuebles');
    Route::get('/catalogos/tipo-cuenta-contables', CatalogosLista::class)->defaults('clave', 'tipo-cuenta-contables')
        ->can('menu-maestros')->can('tipo-cuenta-contable-list')->name('catalogos.tipo-cuenta-contables');
    Route::get('/catalogos/tipo-estado-presupuestos', CatalogosLista::class)->defaults('clave', 'tipo-estado-presupuestos')
        ->can('menu-maestros')->can('estado-presupuesto-list')->name('catalogos.tipo-estado-presupuestos');
    Route::get('/catalogos/tipo-directivo-comunidades', CatalogosLista::class)->defaults('clave', 'tipo-directivo-comunidades')
        ->can('menu-maestros')->can('tipo-directivo-list')->name('catalogos.tipo-directivo-comunidades');
    Route::get('/catalogos/tipo-horarios', CatalogosLista::class)->defaults('clave', 'tipo-horarios')
        ->can('menu-maestros')->can('tipo-horario-list')->name('catalogos.tipo-horarios');
    Route::get('/catalogos/tipo-eventos', CatalogosLista::class)->defaults('clave', 'tipo-eventos')
        ->can('gestion-horaria')->can('tipo-evento-list')->name('catalogos.tipo-eventos');

});

// Impersonación. Fuera del grupo anterior a propósito: con `verified` puesto, suplantar
// a un usuario sin email verificado te dejaría atrapado sin poder ni salir.
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
])->group(function () {
    // La contraseña se exige solo al entrar. Al salir no: quien está en sesión es el
    // suplantado, que no conoce la contraseña de quien lo suplantó.
    Route::get('/impersonate/take/{id}/{guardName?}', [ImpersonateController::class, 'take'])
        ->middleware('password.confirm')
        ->name('impersonate');
    Route::get('/impersonate/leave', [ImpersonateController::class, 'leave'])
        ->name('impersonate.leave');
});

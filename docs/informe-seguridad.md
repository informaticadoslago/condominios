# Informe de seguridad — Condominios dosLago (esquema OWASP Top 10 2021)

> Revisión de seguridad del código. Los hallazgos marcados como «comprobado» se verificaron
> ejecutándolos contra la base de datos de pruebas (`RefreshDatabase`), sin tocar datos reales
> ni el repositorio. El resto se apoya en la lectura del código.

## Resumen ejecutivo

El diseño multi‑inquilino (comunidad / empresa contable / horario activas en sesión) y la API de
contabilidad están bien pensados, pero **la autorización se aplica de forma muy desigual**: la
mayoría de las rutas y casi todas las acciones de los componentes Livewire **no comprueban ni
permiso ni pertenencia al inquilino activo**. Eso, combinado con **secretos reales publicados en un
repositorio de GitHub público**, da varias vías de compromiso total.

| # | Hallazgo | OWASP | Gravedad | ¿Comprobado? |
|---|----------|-------|----------|--------------|
| 1 | Repositorio público con la contraseña real de la BD y de los backups | A02/A05 | **Crítica** | Sí (repo PUBLIC, valores coinciden con `.env`) |
| 2 | Importar comunidad = inserción arbitraria en cualquier tabla → autoconvertirse en super‑admin | A01/A08 | **Crítica** | Sí (me hice super‑admin sin roles) |
| 3 | Descarga de cualquier backup por cualquier usuario autenticado | A01 | **Crítica** | Sí (200 + contenido) |
| 4 | Cambiar el IBAN de cobro de cualquier comunidad sin ningún rol | A01 | **Crítica** | Sí (IBAN cambiado en BD) |
| 5 | Acciones Livewire sin control de inquilino (cobrar, pagar, corregir, borrar horario/asiento entre comunidades/empresas) | A01 | **Alta** | Sí (varias confirmadas) |
| 6 | Borrado de ficheros de cualquier disco sin autorización | A01 | **Alta** | Sí |
| 7 | Un admin inferior puede resetear la contraseña del super‑admin | A01 | **Alta** | Sí |
| 8 | `/phpinfo` sin autenticación + `APP_DEBUG=true` en uso real | A05 | **Alta** | Sí (200) |
| 9 | Dar de baja a un usuario no cierra su sesión ni revoca sus tokens | A07 | Media | Sí (200 web y API) |
| 10 | Dependencias con avisos (laravel/framework, smalot/pdfparser) | A06 | Media | Sí (`composer audit`) |
| 11 | Registro público y recuperación de contraseña habilitados en una app interna | A04 | Media | Sí (GET /register 200) |
| 12 | Super‑admin sembrado con contraseña débil fija `Aa123456` | A07 | Media | Sí (user id 1 la conserva) |
| 13 | Cookie de sesión sin `Secure`; Sanctum sin caducidad por defecto | A05 | Baja/Media | Sí (config) |

---

## A01 — Pérdida de control de acceso (el bloque más grave)

El patrón de fondo: en `routes/web.php`, dentro del grupo autenticado, **solo 6 rutas** llevan
`->can(...)` (usuarios, roles, permisos, tokens‑api, correos‑enviados, pruebas‑correo). Todas las
demás (`/comunidades`, `/horarios`, `/entidades-bancarias`,
`/administracion-sistema/{personas,empresa,jobs,backups,comunidades/importar}`, catálogos, maestros,
contabilidad…) **no exigen ningún permiso**. Y lo más importante: los componentes Livewire son
**direccionables por nombre** a través del endpoint `/livewire/update`, así que da igual en qué
pantalla estés; sus métodos públicos se pueden invocar directamente. Casi ninguno comprueba permiso
ni que el id pertenezca a la comunidad/empresa activa.

Comprobado ejecutando los componentes con un usuario **sin ningún rol ni permiso**:

- **Importar comunidad → super‑admin** (`AdministracionSistema\Comunidades\Importar` +
  `ImportadorZipComunidad`). El importador recorre el XML del ZIP y hace
  `DB::table($tabla)->insert($datos)` con **`SET FOREIGN_KEY_CHECKS=0`** y **sin lista blanca de
  tablas**. Subí un ZIP con un bloque `<model_has_roles>` que me asignaba el rol `super-admin` y
  **quedé como super‑admin** (`isSuperadmin()` pasó de `false` a `true`). La ruta
  `sysadmin.comunidades.importar` no tiene `->can()`.
- **Descargar cualquier backup** (`BackupDescargaController`):
  `GET /administracion-sistema/backups/{fichero}/descargar` devolvió **200 con el contenido** para un
  usuario sin roles. Los backups son la BD + `storage/` completos; van cifrados con
  `BACKUP_ARCHIVE_PASSWORD`, que está en el repo público (hallazgo A02). Cadena completa: cualquier
  usuario logueado → copia íntegra → descifrado con contraseña pública.
- **Cambiar el IBAN de una comunidad** (`Comunidades\Formulario`, montado para **todos** en
  `layouts/app.blade.php` con `@livewire('comunidades.formulario')`, sin `@can`). Despaché
  `comunidad-editar` con el id de otra comunidad, leí sus datos y **guardé un IBAN nuevo** (el de
  abono de las remesas). Sin rol, sin comprobación de pertenencia. Impacto: desviar el dinero de las
  remesas.
- **Borrar ficheros de cualquier disco** (`Backups\Lista::borrar($disco,$fichero)`): borré tanto un
  `.zip` de `backups` como un `factura-ajena.pdf` del disco `documentos`. El `$disco` llega del
  cliente y no hay lista blanca ni autorización.
- **Entre inquilinos distintos** (usuario con rol solo de la comunidad A, datos en la comunidad B),
  confirmado:
  - `CuentaBancariaStep::seleccionarTitular` y `PropietariosStep::seleccionarPersona` cargan
    `PersonaComunidad::find($id)` **sin filtrar por comunidad** → leí nombre y documento de un
    propietario ajeno.
  - `DatosFinancierosStep`: el **IBAN de la víctima apareció en el HTML**.
  - `PagarFactura` y `Facturas::corregirCampo/actualizarFacturaCorregida`: **pagué y corregí una
    factura de otra comunidad**.
  - `Recibos\Lista::cobrar`: **marqué como cobrado un recibo de otra comunidad**.
  - `Horarios\Lista` (`ejecutarBorrarHorario`): **borré un horario ajeno** entero (con
    `HorarioEliminador`, que arrastra alumnos, notas, etc.).
  - `AsientosContables\Lista::borrar`: comprueba el permiso `asiento-contable-delete` pero **no** que
    el asiento sea de la empresa activa ni que el ejercicio esté abierto → **borré un asiento de otra
    empresa y de un ejercicio CERRADO**.
- **Escalada entre administradores**: con solo `user-password-reset`/`user-edit`,
  `Usuarios\Lista::guardarResetPassword` **cambió la contraseña del super‑admin** (el flujo no
  excluye el rol super‑admin del reseteo). El atacante entra luego como super‑admin.
- **`/phpinfo`**: está **fuera** del grupo `auth:sanctum` (solo `abort_unless(config('app.debug'),403)`).
  Con `APP_DEBUG=true` (como en tu `.env`) es accesible **sin iniciar sesión**; devolvió 200.

Nota sobre el método: en el arnés de pruebas varias páginas completas dieron 500 por un detalle del
`UserFactory` de pruebas (`notificaciones_push` a null rompe el componente `NotificacionesPush` del
layout), no por estar protegidas. Un usuario real las vería; y las **acciones** Livewire, que son lo
explotable, se confirmaron una a una.

**Qué haría:** middleware `->can()` en cada ruta; en cada componente, comprobar al principio de cada
acción el permiso **y** que el recurso pertenece a `session('comunidad_actual_id')` /
`empresa_contable_actual_id` (como ya hacen bien `ComunidadActivaValida`,
`ConvocatoriaJuntaCartaController` o la API de contabilidad); usar Policies/`authorize()`; en
`Backups\Lista` fijar el disco y exigir `backup-module`; en el importador, lista blanca estricta de
tablas y nunca insertar `model_has_roles`/`roles`/`users`.

---

## A02 — Fallos criptográficos / exposición de secretos

- El repositorio `github.com/informaticadoslago/condominios` es **PÚBLICO** (comprobado con `gh` y
  con `git ls-remote` anónimo). El primer commit `f4c2bee` subió un `.env.example` con **valores
  reales**, y se ha comprobado (sin mostrarlos) que **coinciden con el `.env` actual**:
  `DB_PASSWORD` (22 car.), `BACKUP_ARCHIVE_PASSWORD` (18 car.) y `TELEGRAM_BOT_TOKEN`. Es decir, **la
  contraseña de la base de datos de producción y la de cifrado de los backups están publicadas en
  internet**. `MAIL_*` sí difiere (en `.env` es Mailtrap sandbox).
- `APP_KEY` y `VAPID_PRIVATE_KEY` están solo en el `.env` (no en el repo): bien.
- Cookie de sesión: `SESSION_SECURE_COOKIE` sin definir → `secure=null`, la cookie **no se marca
  `Secure`** pese a servir por HTTPS (`http_only` y `same_site=lax` sí están bien).

**Qué haría (urgente):** rotar ya `DB_PASSWORD`, `BACKUP_ARCHIVE_PASSWORD` y el token de Telegram;
dejar `.env.example` **solo con valores de ejemplo**; reescribir el historial (`git filter-repo`) o,
más seguro, poner el repo en privado y rotar todo; `SESSION_SECURE_COOKIE=true`.

---

## A03 — Inyección

- **SQL:** revisado el uso de `whereRaw/selectRaw/orderByRaw`. Todo usa parámetros vinculados (`?`) o
  constantes internas. Se probó inyectar vía `?direction=` en `Facturas` y **no es explotable**:
  `orderBy()` de Laravel valida la dirección. Los `whereRaw("STR_TO_DATE(fecha_factura,...) >= ?",
  [$valor])` van parametrizados. Sin hallazgo.
- **XSS:** las vistas escapan con `{{ }}`. Los `{!! !!}` que hay son contenido propio (SVG del 2FA,
  clases de atributos, `nl2br(e(...))` en la carta, textos `__()` con `<strong>` fijos). Sin XSS claro.
- **XXE:** `simplexml_load_*` sobre XML subido (importadores, devoluciones SEPA) **sin**
  `LIBXML_NONET`. En PHP 8 el cargado de entidades externas está desactivado por defecto, así que el
  riesgo es bajo; aun así conviene pasar `LIBXML_NONET`.

---

## A04 — Diseño inseguro

- **Registro público y recuperación de contraseña activados** (`config/fortify.php`:
  `Features::registration()`, `resetPasswords()`). `GET /register` devolvió 200. El `POST` hoy falla
  con 500 por el bug de la columna `name` (la tabla usa `login`), pero es un agujero latente:
  `CreateNewUser` crea un usuario sin `estado_id` ni `persona`. En una app de gestión interna el
  registro no debería existir.
- **Super‑admin sembrado con contraseña fija y débil** `Aa123456` (en claro en
  `CreateSuperUserSeeder`, además impreso por consola). Comprobado: el usuario id 1 **todavía tiene
  esa contraseña** (está inactivo; el id 2 ya tiene otra).
- **Backups cifrados con una contraseña compartida y publicada**: el cifrado no protege si el ZIP se
  filtra.

---

## A05 — Configuración de seguridad

- `APP_ENV=local` + `APP_DEBUG=true` en el `.env` que se usa de verdad: trazas detalladas al cliente
  y la ruta `/phpinfo` abierta (ver A01). En producción deben ser `production`/`false`.
- `config/sanctum.php`: `expiration => null` (los tokens no caducan salvo que se elija caducidad por
  token). La pantalla de tokens sí permite fijarla: razonable, pero el defecto es sin caducidad.
- Logs en `storage/logs` con `LOG_LEVEL=debug` y ficheros de hasta ~30 MB: pueden acumular datos
  personales; el visor de logs tiene el permiso comentado (`ARCANEDEV_LOGVIEWER_MIDDLEWARE="web"`).

---

## A06 — Componentes vulnerables (`composer audit`, a fecha de la revisión)

- **smalot/pdfparser 2.14.0** — aviso **alto**: DoS por recursión infinita en `Form::getText()`. Se
  usa como lector de PDF alternativo (`pdfparser`).
- **laravel/framework 13.45.0** — 6 avisos **medios** (inyección de operador en
  `whereRelation/wherePivot/whereNot` de 2 args, `X-Forwarded-Prefix` no validado en TrustProxies,
  agotamiento de memoria en mensajes de validación, open redirect). Corregidos en **13.46.0**. (No se
  usa la forma de 2 argumentos de `whereRelation`, pero conviene actualizar.)
- **guzzlehttp/guzzle 8.6.2** — aviso **bajo**.
- `npm audit`: 0. A **verificar**: `package-lock.json` fija `axios 1.21.1`, discordante con el
  `^1.7.4` de `package.json`; conviene regenerar el lock y confirmar la versión resuelta.

**Qué haría:** `composer update laravel/framework smalot/pdfparser guzzlehttp/guzzle`.

---

## A07 — Fallos de identificación y autenticación

- **Dar de baja ≠ revocar**: con `estado_id` inactivo, la **sesión web** (`/dashboard` → 200) y el
  **token de API** (`/api/user` → 200) siguen funcionando; solo el login nuevo comprueba el estado
  (`FortifyServiceProvider`). Comprobado.
- `GET /api/user` (ruta de serie) **devuelve la fila completa** del usuario: `estado_id`,
  `token_verificacion`, `banned_at`, etc. Exposición excesiva.
- Positivo: límite de 5 intentos/min en login y en 2FA, 2FA con confirmación, y la suplantación está
  bien protegida (`password.confirm`, se olvida la confirmación previa, se reescribe el
  `password_hash` de la sesión).

**Qué haría:** middleware que cierre sesión/rechace a usuarios no activos; al dar de baja,
`tokens()->delete()` y borrar sus sesiones; ocultar campos en `/api/user` o quitar esa ruta.

---

## A08 — Fallos de integridad de software y datos

- Los importadores de **comunidad** y **horario** reconstruyen filas desde un XML subido con
  `FOREIGN_KEY_CHECKS=0` y **sin verificar la integridad ni acotar las tablas** (ver A01, #2). Es una
  puerta de integridad total y la vía de escalada a super‑admin.
- Backups descifrables con contraseña pública (A02).

---

## A09 — Registro y monitorización

- A favor: las suplantaciones se registran en un canal propio con IP (`AppServiceProvider`) y hay
  `spatie/activitylog` en `Persona`.
- A mejorar: logs en `debug` muy verbosos y sin indicios de alertado; conviene bajar el nivel en
  producción y vigilar que no se registren datos sensibles.

---

## A10 — SSRF

- `EscribirVersion` consulta el host del repositorio remoto leído de `.git/config`; es un comando de
  despliegue (CLI), no una entrada web. Riesgo bajo.
- `GeneradorPlantillaIA` llama a `api.anthropic.com` (host fijo). Sin SSRF desde la web.

---

## Lo que está bien (para no romperlo al corregir)

- La **API de contabilidad** autoriza correctamente en los `FormRequest`
  (`puedeEscribirEnEmpresaContable`: exige rol **y** habilidad del token, y acota a la empresa del
  cuerpo). Es el modelo a seguir en el resto.
- Los middleware `comunidad.activa` / `empresa-contable.activa` / `horario.activa` validan acceso
  real, no solo la sesión.
- La numeración de mandatos SEPA, el alcance por empresa de los tokens y la suplantación están
  cuidados.

---

## Prioridad sugerida

1. **Hoy:** rotar las credenciales publicadas y cerrar/privatizar el repo; `APP_DEBUG=false` y quitar
   o blindar `/phpinfo`; añadir `->can()` a la ruta de backups y a `comunidades/importar`.
2. **Esta semana:** autorización + ámbito de inquilino en todos los componentes Livewire (empezando
   por `comunidades.formulario`, backups, importador, pagos/cobros/correcciones de factura y
   borrados); excluir al super‑admin del reseteo; revocar sesiones/tokens al dar de baja.
3. **Después:** actualizar dependencias, `SESSION_SECURE_COOKIE=true`, desactivar registro público,
   cambiar la contraseña sembrada y restringir `/api/user`.

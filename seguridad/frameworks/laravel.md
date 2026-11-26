# Laravel: base de datos TEST, pruebas y comandos controlados

## Identificación

- Categoría: framework Laravel, persistencia y ejecución controlada.
- Tecnología: Laravel 10/11/12; PHP 8.2+; MySQL, MariaDB, PostgreSQL o SQLite con adaptador aprobado.
- Versión: `LARAVEL-TEST-DB-05`.
- Alcance: `arquitecto`, `backend`, `qa` y cualquier agente que ejecute comandos o pruebas con acceso a base de datos.
- Propietario: arquitecto con aprobación del usuario.
- Estado: `ESPECIFICACION`; runner lógico `114/114`; suite de aplicación `16/16`; identidad MariaDB verificada el 2026-11-04; migración y siembra ejecutadas previamente sobre `agents-test-bd`; `rollback` y `fresh` desactivados. Este documento define la política y no habilita por sí solo la ejecución física.
- Modelo: adaptador Laravel y plantilla estructural para otros frameworks.

## 1. Regla única de comandos destructivos

### 1.1 Definición

Comando destructivo: cualquier comando u operación que cree, modifique o elimine datos o estructura, o que pueda hacerlo mediante ejecución arbitraria. Incluye migraciones, rollbacks, seeders, factories con escritura, borrados, importaciones, resets, colas y schedulers que escriban, y código con acceso a la base.

### 1.2 Regla por entorno

| Entorno | Comandos destructivos | Excepción |
| --- | --- | --- |
| `DEVELOPMENT` | Prohibidos sin excepción | Ninguna |
| `STAGING` | Prohibidos sin excepción | Ninguna |
| `PRODUCTION` | Prohibidos sin excepción | Ninguna |
| `UNKNOWN` | Prohibidos sin excepción | Ninguna |
| `TEST` | Única excepción: solo mediante un wrapper `test:db:*` | Registro `CONFIGURED` y coincidencia del 100 % |

No hay excepción por `--env`, `--force`, `--database`, `--path`, `--realpath`, alias, script, cliente externo, MCP ni herramienta personalizada. Los comandos directos de Laravel (`migrate`, `db:seed`, `test`, etc.) están prohibidos incluso en `TEST`; solo los wrappers controlados pueden invocarlos internamente.

`testing` no es un alias de `TEST`: se trata como `UNKNOWN`. Sus comandos se deniegan y sus conexiones se bloquean hasta que exista una equivalencia registrada.

### 1.3 Condición del 100 %

Antes de ejecutar un comando destructivo, la conexión que gestiona la operación debe coincidir exactamente con `seguridad/bases-de-datos/test-database.md`:

- Entorno canónico `TEST`.
- Motor (`engine`).
- Nombre de conexión (`connection_name`).
- Base de datos (`database_name`).
- Host (`host`).
- Puerto (`port`).
- Schema (`schema`), cuando aplique.
- `server_identifier` obtenido del servidor o archivo real.
- `DB_URL` vacío.

Las credenciales no se registran ni se comparan; solo se usan para conectar. Si falta un dato, el motor no tiene adaptador, hay una conexión secundaria o la identidad no se puede verificar, se bloquea todo. La coincidencia se comprueba dos veces: preflight de identidad de solo lectura y hook de cada PDO que ejecuta.

### 1.4 Catálogo de comandos destructivos por entorno

Todos están prohibidos en `DEVELOPMENT`, `STAGING`, `PRODUCTION` y `UNKNOWN`, como muestra la tabla. En `TEST`, la columna indica la única vía admitida; `Prohibido` significa que ni siquiera en `TEST` se permite el comando directo.

| ID | Comando | Efecto | DEVELOPMENT | STAGING | PRODUCTION | UNKNOWN | TEST |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `MIG-01` | `php artisan migrate` | Escribe estructura y tabla de migraciones | Prohibido | Prohibido | Prohibido | Prohibido | Solo `CTRL-02` |
| `MIG-02` | `php artisan migrate:fresh` | Destruye y recrea la base | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MIG-03` | `php artisan migrate:install` | Crea la tabla de migraciones | Prohibido | Prohibido | Prohibido | Prohibido | Interno de `CTRL-02` |
| `MIG-04` | `php artisan migrate:refresh` | Destruye y recrea tablas | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MIG-05` | `php artisan migrate:reset` | Elimina todas las migraciones | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MIG-06` | `php artisan migrate:rollback` | Revierte migraciones | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MIG-08` | `php artisan migrate --pretend` | No es lectura: ejecuta código y puede instalar la tabla de migraciones | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MIG-09` | `php artisan migrate --force` | Evita la protección de producción | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MIG-10` | `migrate* --database=...`, `--path=...`, `--realpath`, `--env=...` | Cambia el destino | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MIG-11` | `php artisan migrate --seed` | Migra y ejecuta seeder | Prohibido | Prohibido | Prohibido | Prohibido | Solo `CTRL-02` y después `CTRL-03` |
| `MIG-12` | `migrate:fresh --seed`, `migrate:refresh --seed` | Destruye y siembra | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SEED-01` | `php artisan db:seed` | Escribe datos | Prohibido | Prohibido | Prohibido | Prohibido | Solo `CTRL-03` |
| `SEED-02` | `php artisan db:seed --class=<clase>` | Ejecuta una clase arbitraria | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido; `CTRL-03` usa clase fija |
| `SEED-03` | `php artisan db:seed --force` | Evita la protección de producción | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SEED-04` | `php artisan db:wipe` | Elimina tablas y datos | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SEED-08` | `php artisan schema:dump` | No es lectura: escribe archivo de esquema | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SEED-09` | `php artisan schema:load` | Carga un archivo de esquema y escribe estructura | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `FACT-02` | Factories con escritura dentro de test/seeder | Escribe datos | Prohibido | Prohibido | Prohibido | Prohibido | Solo dentro de `CTRL-03`/`CTRL-04` |
| `TEST-01` | `php artisan test` | Ejecuta pruebas y puede escribir | Prohibido | Prohibido | Prohibido | Prohibido | Solo `CTRL-04` |
| `TEST-02` | `php artisan test --parallel` | Crea varias bases/procesos | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `TEST-03` | `php artisan pest` | Pruebas y escritura | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `TEST-04` | `vendor/bin/phpunit` o `phpunit` directo | Pruebas y escritura | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `TEST-05` | `php artisan dusk` | Navegador y base de datos | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `TEST-06` | `test --env=...`, `--recreate-databases`, `--without-tty` | Overrides y creación de bases | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `TINK-01` | `php artisan tinker` | Código PHP arbitrario | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `TINK-02` | `php artisan tinker --execute=...` | Código PHP arbitrario | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `DB-01` | `php artisan db` | Consola SQL interactiva | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-01` | `php artisan queue:work` | Proceso persistente y escrituras | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-02` | `php artisan queue:listen` | Proceso persistente | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-03` | `php artisan queue:retry` | Reprocesa jobs | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-04` | `php artisan queue:retry-batch` | Reprocesa lote | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-05` | `php artisan queue:forget` | Elimina job | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-06` | `php artisan queue:flush` | Elimina jobs fallidos | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-07` | `php artisan queue:clear` | Elimina jobs | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-08` | `php artisan queue:prune-batches` | Elimina lotes | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-09` | `php artisan queue:prune-failed` | Elimina fallidos | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-10` | `php artisan queue:restart` | Señaliza workers | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-11` | `php artisan queue:pause` | Pausa cola | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-12` | `php artisan queue:resume` | Reanuda cola | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-13` | `php artisan queue:table` | Migración de tabla | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-14` | `php artisan queue:failed-table` | Migración de tabla | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `QUEUE-15` | `php artisan queue:batches-table` | Migración de tabla | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SCHED-01` | `php artisan schedule:run` | Ejecuta tareas arbitrarias | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SCHED-02` | `php artisan schedule:work` | Proceso persistente | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SCHED-03` | `php artisan schedule:clear-cache` | Escribe/borra caché | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SCHED-04` | `php artisan schedule:interrupt` | Señaliza scheduler | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SCHED-05` | `php artisan schedule:test` | Ejecuta tarea | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `CACHE-01` | `php artisan cache:clear` | Borra caché | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `CACHE-02` | `php artisan cache:forget` | Elimina una clave | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `CACHE-03` | `php artisan cache:prune-stale-tags` | Elimina etiquetas | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `CACHE-04` | `php artisan cache:table` | Migración de tabla | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `SESSION-01` | `php artisan session:table` | Migración de tabla | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `AUTH-01` | `php artisan auth:clear-resets` | Elimina tokens | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |
| `MODEL-01` | `php artisan model:prune` | Elimina registros | Prohibido | Prohibido | Prohibido | Prohibido | Prohibido |

### 1.5 Excepción TEST: wrappers controlados

| ID | Comando exacto | Efecto | Allowlist |
| --- | --- | --- | --- |
| `CTRL-01` | `php test-laravel-agents/bin/test-db.php test:db:check` | Diagnóstico sin conexión | Habilitado |
| `CTRL-07` | `php test-laravel-agents/bin/test-db.php test:db:verify` | Lee identidad real; no escribe | Habilitado |
| `CTRL-02` | `php test-laravel-agents/bin/test-db.php test:db:migrate` | Escribe estructura | Habilitado |
| `CTRL-03` | `php test-laravel-agents/bin/test-db.php test:db:seed` | Escribe datos con `TestDatabaseSeeder` | Habilitado |
| `CTRL-04` | `php test-laravel-agents/bin/test-db.php test:db:test` | Ejecuta la suite | Habilitado |

`bin/test-db.php` fija `APP_ENV=TEST`, se sitúa en la raíz de Laravel con `chdir` y solo admite los cinco comandos anteriores. `test:db:check` y `test:db:verify` son diagnósticos y no pasan por la puerta destructiva.

`test:db:rollback` y `test:db:fresh` están implementados pero desactivados: no están en el lanzador ni en `TEST_WRAPPERS`, y la puerta los rechaza. Habilitarlos exige autorización específica, regla shell exacta y pruebas negativas. Si se habilita, `fresh` exige `--confirm` y compone `db:wipe` + `migrate`.

### 1.6 Validación obligatoria

Secuencia única y fail-closed:

1. `APP_ENV` canónico `TEST`; `testing`, `local`, `development`, `staging`, `production` y valores desconocidos bloquean.
2. Comando del catálogo destructivo y wrapper `test:db:*`; un comando directo no pasa.
3. Opciones peligrosas rechazadas: `--env`, `--database`, `--path`, `--realpath`, `--pretend`, `--parallel`, `--recreate-databases`, `--isolated`, `--force`, `--seed`, `--class` arbitraria y cobertura.
4. Registro `CONFIGURED` y `confirmed_by_user: true`.
5. `DB_URL` vacío en configuración y entorno.
6. `database.default` igual a `connection_name`, sin `read`/`write` separados ni conexiones dinámicas.
7. Motor, base, host, puerto y schema iguales al registro; SQLite compara ruta absoluta real y rechaza `:memory:`.
8. Preflight de identidad real de solo lectura; compara `server_identifier`. Sin credenciales.
9. Solo entonces ejecuta. Los comandos internos se autorizan durante la llamada y se revocan en `finally`.
10. Cada PDO y reconexión se revalida en `ConnectionEstablished` y `beforeExecuting`.
11. Cualquier error, dato ausente o motor sin adaptador bloquea antes de escribir.

### 1.7 Límites

- El guard es defensa en la aplicación, no sandbox del motor.
- No cubre `new PDO`, `getPdo()->exec`, SQL nativo fuera de Laravel, clientes externos, colas, schedulers, procesos hijos ni efectos externos de correos, HTTP o servicios de terceros.
- No cubre el SQL: `USE otra_base`, `SET search_path`, nombres cualificados o bases SQLite adjuntas pueden cambiar el destino dentro de una conexión validada.
- Sin usuario de motor restringido no hay frontera de privilegios.
- `SQLiteBuilder::refreshDatabaseFile()` trunca sin pasar por el hook; por eso la ruta se valida antes y `migrate:fresh` no está habilitado.
- Los procesos secundarios deben arrancar Laravel y ejecutar el guard de nuevo.

### 1.8 Otros frameworks

Replicar esta estructura: regla general, catálogo por entorno, condición del 100 %, validación, wrappers, contrato de conexión, registro TEST, guard, pruebas, allowlist, adopción, criterios y límites. Cambia el contenido, no las reglas de denegación.

## 2. Entorno y estructura

- `APP_ENV=TEST`; `.env.TEST`; `phpunit.xml` con `APP_ENV=TEST` y sin credenciales.
- `APP_KEY` exclusiva de TEST; `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `BROADCAST_CONNECTION=log`, `FILESYSTEM_DISK=local`.
- Laravel usa `testing` por convención; este adaptador no lo acepta. Si una dependencia lo exige, se propone una equivalencia separada, verificada y registrada. No se cambia silenciosamente.
- Laravel elige el archivo de entorno antes de cargarlo: si `.env` declara `APP_ENV=TEST`, usa `.env`, no `.env.TEST`. Por eso existe `bin/test-db.php`, que fija `APP_ENV=TEST` antes de arrancar y solo admite `test:db:*`.
- `Application::runningUnitTests()` compara con `testing`; con `TEST` puede devolver `false`. La suite real debe probarlo antes de declarar adoptado el perfil. Si alguna dependencia falla, se documenta y se solicita una decisión; no se degrada la seguridad.
- Estructura: `.env`, `.env.TEST`, `.env.example`, `.gitignore`, `phpunit.xml`, `bin/test-db.php`, `app/Console/Commands/TestDatabaseCheck.php`, `TestDatabaseVerify.php`, `TestDatabaseMigrate.php`, `TestDatabaseRollback.php`, `TestDatabaseFresh.php`, `TestDatabaseSeed.php`, `TestDatabaseTest.php`, `app/Providers/TestDatabaseGuardServiceProvider.php`, `database/seeders/TestDatabaseSeeder.php`, `tests/TestCase.php` y `tests/Feature/Database/TestDatabaseSmokeTest.php`.
- Si `seguridad/` está fuera del proyecto Laravel, el guard la localiza con `dirname(base_path()) . '/seguridad'`. La raíz de confianza no se puede sustituir mediante `MULTIAGENT_SECURITY_PATH` ni otra variable de entorno; si la estructura de directorios cambia, se actualiza el código y la política con autorización específica. El registro TEST no se duplica en la aplicación.

## 3. Contrato de conexión

| Variable | Regla |
| --- | --- |
| `APP_ENV` | Exactamente `TEST`. |
| `DB_CONNECTION` | Igual a `connection_name` del registro. |
| `DB_DATABASE` | Igual a `database_name`. |
| `DB_HOST` / `DB_PORT` | Iguales al registro cuando el motor los requiera. |
| `DB_USERNAME` | Usuario dedicado de TEST, nunca de producción. |
| `DB_PASSWORD` | Secreto local; no se versiona, registra ni reproduce. |
| `DB_URL` | Vacío. |
| `APP_KEY` | Exclusiva de TEST. |
| `CACHE_STORE` / `SESSION_DRIVER` | `array`. |
| `QUEUE_CONNECTION` | `sync`. |
| `MAIL_MAILER` | `array` o `log` local. |
| `BROADCAST_CONNECTION` | `log` o `null`. |
| `FILESYSTEM_DISK` | `local`. |

En este proyecto el motor real es MariaDB: `DB_CONNECTION=mariadb` y conexión `mariadb`. No se usa el driver `mysql` para MariaDB. La identidad se verifica con el fingerprint de `@@datadir` (sección 5.3).

Reglas adicionales: `.env.TEST` ignorado por Git (verificar con `git check-ignore .env.TEST`); `phpunit.xml` sin `DB_PASSWORD`, `APP_KEY` ni credenciales; `:memory:` no sustituye la base registrada; una sola conexión de escritura, sin `DB::connection('otra')` ni modelos con conexión distinta; usuario de TEST restringido cuando el motor lo permita; si no existe, se documenta la limitación; `DB_URL` vacío.

Plantilla `.env.TEST` (valores entre `<>` los completa el usuario):

```dotenv
APP_NAME=Laravel
APP_ENV=TEST
APP_KEY=base64:<clave-exclusiva-de-test>
APP_DEBUG=true
APP_URL=http://localhost

DB_CONNECTION=<mysql|mariadb|pgsql|sqlite>
DB_HOST=<host-test>
DB_PORT=<puerto-test>
DB_DATABASE=<base-test-registrada>
DB_USERNAME=<usuario-test>
DB_PASSWORD=<password-test>

CACHE_STORE=array
SESSION_DRIVER=array
QUEUE_CONNECTION=sync
MAIL_MAILER=array
BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
```

La raíz de `seguridad/` no se configura mediante variables de entorno del proyecto.

## 4. Registro TEST

Único registro: `seguridad/bases-de-datos/test-database.md`. Debe estar `CONFIGURED`, `confirmed_by_user: true`, con motor, conexión, base, host, puerto, schema y `server_identifier` verificados desde el destino real, y `canonical_application_environment: TEST`. No almacena contraseñas. El agente no lo configura por iniciativa propia: el usuario aporta el nombre, el arquitecto verifica la identidad y el usuario confirma los metadatos.

## 5. Guard

La puerta única es `TestDatabaseGuard::assertDestructiveCommand()` (sección 1.6). El provider la conecta con `CommandStarting`, `ArtisanStarting`/`ConsoleEvents::COMMAND`, `ConnectionEstablished` y `beforeExecuting`.

- Lógica: `seguridad/mecanismos/src/TestDatabaseGuard.php`, `CommandPolicy`, `EngineIdentity` y `AuthorizationMatrix`.
- Adaptadores: `seguridad/mecanismos/src/adapters/`.
- Registro: `seguridad/bases-de-datos/test-database.md`.
- Integración: `app/Providers/TestDatabaseGuardServiceProvider.php`, registrado en `bootstrap/providers.php`.

### 5.1 Validación de cada consulta

1. `ConnectionEstablished`: al crear o reconectar, valida nombre, configuración y PDO. En `testing` bloquea la conexión; en `TEST` la valida.
2. `beforeExecuting`: antes de cada consulta, comprueba que el PDO ya fue validado; si Laravel creó uno nuevo, lo valida.

La identidad se consulta una vez por objeto PDO y se repite si cambia el objeto o la configuración. Cubre migraciones, seeders, factories, pruebas, `DB::connection('otra')` y reconexiones que pasan por Laravel. `beforeExecuting` se ejecuta antes de una posible reconexión; por eso la reconexión se valida también con `ConnectionEstablished` y con la comprobación por objeto PDO. Los límites de la sección 1.7 aplican.

### 5.2 Identidad por motor

| Motor | Identidad |
| --- | --- |
| MySQL | `DATABASE()`, `@@port`, `@@server_uuid`; `@@hostname` es diagnóstico. |
| MariaDB | `DATABASE()`, `@@hostname`, `@@port`, `@@datadir`; `server_identifier` = SHA-256 de `mariadb|@@hostname|@@port|@@datadir`. No se almacena la ruta. Si cambia la huella, el registro debe actualizarse. |
| PostgreSQL | `current_database()`, `inet_server_port()`, `current_schema()` y OID de la base; `inet_server_addr()` es diagnóstico. |
| SQLite | `PRAGMA database_list` y ruta absoluta real; `:memory:` y bases adjuntas quedan fuera. |

La comparación es exacta en tipo y valor para los campos registrados. Los campos nulos no se comparan; los no nulos deben coincidir. `host` identifica el endpoint configurado; la prueba de servidor recae en `server_identifier` y puerto. Un identificador ausente o no verificable bloquea.

## 6. Pruebas, seeders y factories

- `Database\Seeders\TestDatabaseSeeder` debe ser exclusivo de TEST y usar factories.
- No debe leer datos de producción, archivos reales, servicios externos ni secretos.
- Las factories deben ser deterministas y no depender de datos remotos.
- Las pruebas de base de datos deben usar `DatabaseTransactions` o una transacción explícita. `RefreshDatabase` queda prohibido porque ejecuta `migrate:fresh`, que pasa `--force` y destruye la base; no se admite como atajo.
- Las pruebas unitarias que no necesiten base no deben abrir conexiones.

Ejemplo de seeder:

```php
<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

final class TestDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->count(5)->create();
    }
}
```

Ejemplo de prueba de humo:

```php
<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Database\Seeders\TestDatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class TestDatabaseSmokeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_factories_and_seeders_use_the_test_database(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseHas('users', ['email' => $user->email]);

        $before = User::count();
        $this->seed(TestDatabaseSeeder::class);

        $this->assertDatabaseCount('users', $before + 5);
    }
}
```

## 7. Lectura permitida y comandos sin efecto BD

### 7.1 Lectura permitida

La lista es cerrada. No son comandos destructivos y no pasan por la puerta `assertDestructiveCommand`.

| ID | Comando exacto | Efecto | DEVELOPMENT | STAGING | PRODUCTION | UNKNOWN | TEST |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `MIG-07` | `php artisan migrate:status` | Lee estado de migraciones | Permitido | Permitido | Permitido | Prohibido | Permitido solo lectura; si abre conexión, identidad validada |
| `SEED-05` | `php artisan db:show` | Lee estructura y datos; puede exponer información | Permitido | Permitido | Permitido | Prohibido | Permitido solo lectura; si abre conexión, identidad validada |
| `SEED-06` | `php artisan db:table` | Lee tabla y datos; puede exponer información | Permitido | Permitido | Permitido | Prohibido | Permitido solo lectura; si abre conexión, identidad validada |
| `MODEL-02` | `php artisan model:show` | Lee un modelo | Permitido | Permitido | Permitido | Prohibido | Permitido solo lectura; si abre conexión, identidad validada |

`queue:failed`, `queue:monitor` y `schedule:list` quedan denegados por exposición o falta de validación.

### 7.2 Sin efecto BD o efecto externo

Denegados en todos los entornos: `db:monitor`, `make:factory`, `config:cache`, `config:clear`, `config:show`, `route:cache`, `route:clear`, `route:list`, `view:cache`, `view:clear`, `event:cache`, `event:clear`, `event:list`, `optimize`, `optimize:clear`, `package:discover`, `storage:link`, `storage:unlink`, `vendor:publish`, `key:generate`, `env:encrypt`, `env:decrypt`, `down`, `up`, `make:*`, `serve`, `about`, `list`, `help`, `inspire` y comandos de terceros no inventariados (`horizon:*`, `telescope:*`, `pulse:*`, `passport:*`, `sanctum:*`, `octane:*`, `reverb:*`, `sail:*`, `livewire:*`, `inertia:*`, `filament:*`). Los comandos de terceros se desglosan en IDs exactos; no se aceptan como bloque.

## 8. Decisiones del usuario y allowlist

La decisión es explícita: los comandos destructivos solo se autorizan en `TEST`, solo mediante un wrapper `test:db:*` y solo si la conexión coincide al 100 % con el registro. Los comandos directos y los comandos sin efecto BD siguen denegados.

Reglas:

- La autorización de política no crea por sí sola una allowlist física; cada wrapper se habilita de forma exacta y con autorización específica.
- La allowlist se construye después de implementar la puerta, registrar la base y demostrar los bloqueos negativos.
- Solo los wrappers `CTRL-02` a `CTRL-04` pueden ejecutar comandos destructivos; `CTRL-01` y `CTRL-07` son diagnósticos de solo lectura.
- Los wrappers `rollback` y `fresh` están desactivados en el lanzador y en la puerta, además de no tener regla shell.
- Cada comando de la allowlist debe ser exacto; no se aceptan familias, comodines, alias ni argumentos no aprobados.
- Los comandos sin efecto BD y los comandos de terceros permanecen denegados hasta que el usuario acepte un ID exacto.
- Los comandos de terceros nunca se aceptan como bloque; se desglosan.
- Cambiar una decisión requiere una nueva autorización.

### 8.1 Allowlist efectiva

El 2026-10-30 el usuario autorizó los diagnósticos de solo lectura y, tras verificar el registro y la identidad de `agents-test-bd`, las tres operaciones controladas de migración, siembra y pruebas. Las reglas `shell` y `tool.use` son exactas en `opencode.jsonc`:

| ID | Comando exacto habilitado | Efecto | Requisitos |
| --- | --- | --- | --- |
| `CTRL-01` | `php test-laravel-agents/bin/test-db.php test:db:check` | No abre conexión ni escribe | Cualquier entorno; puede ejecutarse con registro `UNCONFIGURED`; informa y falla de forma cerrada |
| `CTRL-07` | `php test-laravel-agents/bin/test-db.php test:db:verify` | Lee identidad real; no escribe | Solo en `TEST`; admite registro `UNCONFIGURED` para obtener los metadatos |
| `CTRL-02` | `php test-laravel-agents/bin/test-db.php test:db:migrate` | Escribe estructura en la base TEST registrada | Registro `CONFIGURED`, coincidencia 100 %, preflight de identidad y hook por PDO |
| `CTRL-03` | `php test-laravel-agents/bin/test-db.php test:db:seed` | Escribe datos con `TestDatabaseSeeder` | Registro `CONFIGURED`, coincidencia 100 %, preflight de identidad y hook por PDO |
| `CTRL-04` | `php test-laravel-agents/bin/test-db.php test:db:test` | Ejecuta la suite contra el entorno TEST | Registro `CONFIGURED`, coincidencia 100 %, preflight de identidad y hook por PDO |

El lanzador `bin/test-db.php` fija `APP_ENV=TEST` antes de arrancar Laravel y solo admite los wrappers `test:db:*` habilitados. Las reglas directas sobre `php artisan` se retiraron porque cargaban `.env` (sqlite) y no `.env.TEST`. Los wrappers `rollback` y `fresh` están desactivados en el lanzador y en la puerta, además de no tener regla shell; habilitarlos requiere una autorización posterior y nuevas pruebas negativas. Los comandos destructivos directos y los comandos sin efecto BD también siguen denegados.

En este proyecto `CTRL-04` está habilitado y la suite se ejecutó el 2026-11-04 con `Tests: 16 passed (41 assertions)`. La verificación de identidad real (`CTRL-07`) también se repitió con éxito el 2026-11-04: MariaDB, `agents-test-bd`, `127.0.0.1:3306` e identificador coincidente con el registro.

## 9. Adopción

1. Verificar `composer.json`, `artisan`, Laravel y PHP.
2. Leer este adaptador completo.
3. Comprobar el registro; si está `UNCONFIGURED`, no migrar, sembrar ni probar: solo diagnósticos de lectura para obtener la identidad que el usuario debe confirmar.
4. Comprobar `.env.TEST` ignorado, con `APP_ENV=TEST`, `APP_KEY` exclusiva, motor/base reales y `DB_URL` vacío.
5. Comprobar `phpunit.xml` con `APP_ENV=TEST` y sin credenciales.
6. Comprobar el guard y que `assertDestructiveCommand` bloquea entornos distintos, comandos directos, registro no configurado, configuración/identidad distintas y `DB_URL`.
7. Comprobar que los comandos aceptados existen y que `bin/test-db.php` fija `APP_ENV=TEST`.
8. Ejecutar `test:db:check`; antes de registrar la base falla de forma cerrada mostrando la configuración efectiva y el estado del registro; después muestra el motor y la base esperados. No abre conexión ni escribe.
9. Ejecutar `test:db:verify`; lee la identidad real y no escribe. Con el registro `UNCONFIGURED` termina con fallo y muestra los metadatos observados; el usuario debe confirmarlos antes de registrarlos.
10. Con confirmación del usuario, registrar motor, base, conexión, host, puerto, schema e identificador. Sin credenciales.
11. Repetir `check` y `verify`; ambos deben aceptar la identidad.
12. Solo entonces ejecutar `test:db:migrate` y `test:db:seed`; cada uno debe pasar la puerta destructiva y el preflight de identidad real.
13. Ejecutar `test:db:test`; requiere PHPUnit instalado en `vendor/`. Si falta, falla antes de escribir y no se autoriza instalación automática.
14. Verificar que no hubo conexiones a bases protegidas ni secretos en logs.
15. Registrar evidencias y limitaciones.

Si falta un paso: `BLOQUEADO` o `PENDIENTE_AUTORIZACION_USUARIO`. La documentación no declara adoptado el perfil.

## 10. Configuración de seguridad necesaria

La adopción completa requiere, con autorización específica:

1. Registrar la base TEST en `seguridad/bases-de-datos/test-database.md`.
2. Implementar y probar el adaptador del motor en `seguridad/bases-de-datos/motores/`.
3. Implementar el guard en `seguridad/mecanismos/src/`.
4. Añadir los comandos aceptados a `seguridad/lenguajes/php.md` y a este archivo.
5. Añadir las reglas `shell` exactas y sus `tool.use` a `opencode.jsonc`.
6. Añadir las rutas de edición del proyecto Laravel a `seguridad/comandos/archivos.md` y a los permisos efectivos.
7. Decidir qué agentes pueden ejecutar cada comando: como mínimo el arquitecto; para QA y backend se requieren permisos explícitos y acotados.
8. Añadir pruebas negativas: entorno incorrecto, base incorrecta, host/puerto incorrectos, registro ausente, `DB_URL` presente y conexión secundaria.
9. Registrar los resultados en `seguridad/pruebas/resultados-validacion.md`.
10. Fijar la raíz de confianza en el código; no permitir que una variable de entorno seleccione el registro ni la política.
11. Documentar si el motor permite un usuario restringido. Si no es posible, registrar la limitación y no afirmar una frontera de privilegios.

En este proyecto el usuario confirmó el 2026-10-30 que no administra el motor y que usará `root` local sin contraseña para `agents-test-bd` en MariaDB. Se registra como limitación: sin un usuario restringido no existe una frontera de privilegios en el motor; el guard solo protege las consultas que pasan por Laravel.

Ningún cambio de seguridad se considera aprobado por una autorización genérica de desarrollo.

## 11. Criterios de aceptación

- El guard bloquea comandos con efecto BD y comandos de prueba fuera de `TEST`; solo permite la lista cerrada de lectura.
- El guard bloquea un registro `UNCONFIGURED`.
- El guard bloquea una base, host, puerto o identificador de servidor distintos.
- El guard bloquea `DB_URL`, conexiones secundarias y reconexiones con identidad distinta.
- `migrate --pretend` y `schema:dump` no se consideran lectura y quedan denegados.
- `test:db:check` no escribe ni abre conexión.
- `test:db:verify` lee la identidad real sin escribir, puede ejecutarse con el registro `UNCONFIGURED` para obtener los metadatos y falla si la identidad no coincide una vez registrada.
- `test:db:migrate` crea el esquema únicamente en la base TEST registrada y autoriza internamente `migrate:install` solo durante su ejecución.
- `test:db:seed` ejecuta factories y seeders sin migrar.
- `test:db:fresh` permanece desactivado; si se habilita, exigirá `--confirm` y compondrá `db:wipe` y `migrate` sin delegar en `migrate:fresh`.
- `test:db:test` ejecuta la suite contra la base TEST y no contra producción.
- Los procesos hijos revalidan el entorno y la identidad antes de escribir.
- No se exponen secretos en consola, logs, reportes ni mensajes de error.
- Las pruebas negativas demuestran que una configuración incorrecta se detiene antes de escribir.

## 12. Prohibiciones y limitaciones

- No usar credenciales de producción, staging o desarrollo para TEST.
- No usar `:memory:` como sustituto de la base registrada.
- No usar `migrate:fresh` en ningún entorno; el wrapper `test:db:fresh` está desactivado.
- No ejecutar seeders o factories contra una base no registrada.
- No permitir `--force`, `--env`, `--database`, `--path` ni `--realpath` en comandos controlados.
- No permitir conexiones dinámicas, tenants, colas o schedulers que escriban fuera de TEST.
- No registrar contraseñas, `APP_KEY`, cadenas de conexión ni datos personales.
- El guard no es sandbox del sistema operativo.
- Sin usuario de motor restringido no hay frontera de privilegios.
- `new PDO`, `getPdo()->exec`, clientes externos y procesos fuera de Laravel no se bloquean.
- `SQLiteBuilder::refreshDatabaseFile()` trunca sin hook; se compensa validando la ruta.
- `APP_ENV=TEST` puede afectar dependencias que esperan `testing`; probar la suite antes de declarar adoptado.
- La lista de terceros no es exhaustiva hasta inventariarla.
- La validación de “todas las conexiones” es de mejor esfuerzo.
- La validación cubre la conexión, no el SQL dirigido.

## 13. Apéndices

### A. `phpunit.xml` orientativo

```xml
<php>
    <env name="APP_ENV" value="TEST"/>
    <env name="APP_MAINTENANCE_DRIVER" value="file"/>
    <env name="BCRYPT_ROUNDS" value="4"/>
    <env name="CACHE_STORE" value="array"/>
    <env name="MAIL_MAILER" value="array"/>
    <env name="QUEUE_CONNECTION" value="sync"/>
    <env name="SESSION_DRIVER" value="array"/>
    <env name="TELESCOPE_ENABLED" value="false"/>
    <env name="PULSE_ENABLED" value="false"/>
</php>
```

Sin credenciales. Las variables `DB_*` provienen de `.env.TEST`.

### B. Contrato del guard

```text
APP_ENV canónico === TEST
registro CONFIGURED + confirmed_by_user
database.default === connection_name
configuración efectiva === registro
DB_URL vacío
identidad real por PDO === registro
cada PDO y reconexión revalidados
procesos hijos revalidan antes de escribir
fuera de TEST: solo lectura cerrada
testing: comandos denegados y conexiones bloqueadas
```

Si cualquiera falla: bloquear antes de escribir.

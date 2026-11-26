# Mecanismo de ejecución controlada

## Identificación

- Categoría: validación y ejecución de operaciones sensibles.
- Tecnología: PHP 8.2 sin dependencias; adaptadores por motor.
- Versión: FASE2-SEG-BLOCK-01.
- Alcance: registro TEST y decisión de autorización.
- Propietario: arquitecto con aprobación del usuario.
- Estado: núcleo lógico ejecutable; identidad MariaDB verificada y preflight repetido el 2026-11-04; tres wrappers destructivos habilitados; suite `16/16`.

## Qué protege

Evita que una operación se ejecute por una etiqueta de entorno, una configuración aparente o una conexión no verificada. Ningún subagente puede registrar comandos ni cambiar la política.

## Componentes

- `TestDatabaseRegistry`: lectura determinista del bloque JSON oficial.
- `AuthorizationMatrix`: decisión fail-closed sobre entorno, registro, identidades, conexiones y contexto.
- `GuardViolation`: excepción del mecanismo.
- `CommandPolicy`: comandos por entorno, opciones peligrosas y autorización interna de wrappers.
- `EngineIdentity` y adaptadores: identidad real por motor.
- `TestDatabaseGuard`: puerta `assertDestructiveCommand`, validación por PDO y revalidación de reconexiones.
- `tests/run.php`: pruebas fijas sin escritura ni conexiones.

## Estado

- Habilitados: `test:db:migrate`, `test:db:seed`, `test:db:test`.
- Implementados y desactivados: `test:db:rollback`, `test:db:fresh`.
- Adaptadores: MySQL/MariaDB, PostgreSQL y SQLite; MariaDB probado contra `agents-test-bd`; PostgreSQL y SQLite pendientes.
- Guard Laravel: provider, trait y siete wrappers implementados.
- Comandos directos: denegados incluso en `TEST`; solo se autorizan internamente durante el wrapper.
- Pruebas de aplicación: `16/16`; el fallo anterior era el directorio de trabajo del lanzador, corregido con `chdir`.
- SQL directo o shell de base de datos: bloqueado.

No existe passthrough. La matriz no ejecuta; el guard decide y los wrappers ejecutan solo lo autorizado.

## Contrato

La secuencia completa está en `seguridad/frameworks/laravel.md` (sección 1.6) y la regla transversal en `seguridad/bases-de-datos/politica-global.md`. En resumen:

1. Entorno canónico `TEST`; cualquier otro bloquea.
2. Wrapper `test:db:*` del catálogo destructivo.
3. Opciones peligrosas rechazadas.
4. Registro `CONFIGURED` y confirmado.
5. `DB_URL` vacío; `database.default` igual a `connection_name`; sin `read`/`write`.
6. Configuración idéntica al registro.
7. Identidad real de solo lectura idéntica al registro.
8. Autorización interna solo durante la llamada y revocada en `finally`.
9. Cada PDO y reconexión revalidados.

Los procesos secundarios repiten la validación antes de escribir. Si no puede demostrarse, permanecen bloqueados.

## Verificación

El runner demuestra decisiones lógicas, registros inválidos, política de comandos y bloqueos por configuración o identidad: `114/114`. `test:db:check` no conecta; `test:db:verify` confirma la identidad MariaDB; `test:db:test` pasa `16/16`. La prueba positiva de migración y siembra se ejecutó previamente sobre `agents-test-bd`.

## Ampliación futura

Habilitar `rollback` o `fresh` exige reglas shell exactas, autorización específica y pruebas negativas. Falta una prueba de integración con conexión MariaDB real en el camino `TEST`. La validación de identidad se repite antes de cualquier escritura nueva.

## Limitaciones

`same_execution_context` es un contrato, no una prueba de aislamiento. El guard no cubre `new PDO`, `getPdo()->exec`, clientes externos, colas, schedulers ni procesos hijos. Tampoco cubre el SQL: `USE`, `SET search_path`, nombres cualificados o bases SQLite adjuntas pueden cambiar el destino dentro de una conexión validada. Sin privilegios restringidos en el motor no existe frontera de privilegios. El campo `host` del registro representa el endpoint configurado; la prueba del servidor recae en `server_identifier` y el puerto. No se afirma equivalencia con privilegios de solo lectura ni con un sandbox del servidor.

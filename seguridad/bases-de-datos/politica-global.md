# Política global de bases de datos

## Identificación

- Categoría: persistencia y motores de datos.
- Tecnología: todos los motores; adaptadores iniciales documentados por motor.
- Versión: FASE2-SEG-BLOCK-01.
- Alcance: todos los agentes, comandos, pruebas y herramientas.
- Propietario: arquitecto con aprobación del usuario.
- Estado de validación: matriz lógica implementada; identidad MariaDB verificada contra `agents-test-bd` y preflight real repetido con éxito el 2026-11-04.

## Reglas generales

Esta política prevalece sobre PHP, Laravel y demás módulos. Los entornos canónicos son `TEST`, `DEVELOPMENT`, `STAGING`, `PRODUCTION` y `UNKNOWN`.

| Entorno | Consultas | Escrituras | Estructura | Eliminaciones |
| --- | --- | --- | --- | --- |
| TEST verificado | Catalogadas | Solo mecanismo controlado | Solo mecanismo controlado | Solo mecanismo controlado |
| DEVELOPMENT | Catalogadas y seguras | Prohibidas | Prohibidos | Prohibidas |
| STAGING | Catalogadas y seguras | Prohibidas | Prohibidos | Prohibidas |
| PRODUCTION | Catalogadas y seguras | Prohibidas | Prohibidos | Prohibidas |
| UNKNOWN | Solo verificaciones seguras | Prohibidas | Prohibidos | Prohibidas |

No hay consultas SQL directas habilitadas. Las escrituras solo se admiten mediante los wrappers registrados sobre la base TEST, con registro `CONFIGURED` e identidad revalidada.

Regla de admisión: un comando destructivo solo puede ejecutarse si la conexión que gestiona la operación coincide al 100 % con el registro TEST oficial. Esa comprobación es requisito previo, no una consecuencia de la ejecución.

## Comandos destructivos

Un comando destructivo es cualquier comando u operación que cree, modifique o elimine datos o estructura de una base de datos, o que pueda hacerlo mediante ejecución arbitraria. Incluye migraciones, rollbacks, seeders, factories con escritura, borrados, importaciones, resets, colas y schedulers que escriban, y cualquier ejecución de código con acceso a la base.

Regla general:

- `DEVELOPMENT`, `STAGING`, `PRODUCTION` y `UNKNOWN`: comandos destructivos **prohibidos sin excepción**.
- `TEST`: **única excepción**, y solo mediante un mecanismo controlado y registrado.
- Antes de ejecutar, la conexión que gestiona la operación debe coincidir **al 100 %** con el registro TEST oficial: entorno canónico `TEST`, motor, nombre de conexión, base, host, puerto, schema, `server_identifier` y `DB_URL` vacío.
- Las credenciales no se registran y no forman parte del match; se usan solo para establecer la conexión.
- La identidad se obtiene del servidor o archivo real, no solo de la configuración, y se revalida en cada conexión y cada PDO que ejecuta.
- Si falta un dato, el motor no tiene adaptador, aparece una conexión secundaria o la identidad no puede verificarse, se bloquea la operación completa.
- Los comandos directos del framework quedan prohibidos incluso en `TEST`; solo los wrappers controlados pueden invocar internamente los comandos destructivos.

## Matriz obligatoria

| Aplicación | Base real | Resultado |
| --- | --- | --- |
| TEST | TEST registrada | Solo elegible para mecanismo controlado |
| TEST | DEVELOPMENT/STAGING/PRODUCTION | Bloqueado |
| DEVELOPMENT/STAGING/PRODUCTION | TEST registrada | Bloqueado |
| DEVELOPMENT | DEVELOPMENT | Bloqueado para escrituras |
| PRODUCTION | PRODUCTION | Bloqueado para escrituras |
| UNKNOWN | Cualquiera | Bloqueado |

Para una operación de escritura deben cumplirse simultáneamente:

1. Entorno efectivo de aplicación TEST.
2. Base real idéntica al único registro autorizado.
3. Registro `CONFIGURED` y confirmación del usuario.
4. Identidad obtenida desde el servidor o archivo real, no solo desde configuración.
5. Todas las conexiones afectadas identificadas y coincidentes.
6. Validación y ejecución vinculadas al mismo contexto.
7. Comando y argumentos registrados en el ejecutor controlado.

`APP_ENV=testing`, un sufijo `_test`, `.env`, `--env=testing` o el nombre de una conexión no bastan por sí solos.

## Comandos permitidos

Solo la matriz lógica y las verificaciones documentadas como seguras. No se permite SQL arbitrario ni clientes de base de datos. Cualquier futura consulta debe demostrar que no escribe, no bloquea, no ejecuta funciones modificadoras ni produce archivos.

## Comandos prohibidos

En entornos protegidos y mientras no exista una excepción TEST válida:

- INSERT, UPDATE, DELETE, TRUNCATE, DROP, CREATE y ALTER.
- Índices, restricciones, migraciones, rollbacks, seeders y factories con escritura.
- Procedimientos, mantenimiento, restauraciones, importaciones y exportaciones con efectos.
- Scripts, clientes interactivos y cualquier equivalente.

**Alternativa manual:** el usuario ejecuta la operación tras recibir comando, entorno, destino y riesgos.

## Excepciones

La única excepción potencial es una operación registrada ejecutada sobre la única base TEST confirmada y en el mismo contexto validado. La habilitación concreta se define en el adaptador del framework correspondiente; ninguna operación fuera de esa allowlist está habilitada.

## Verificación

- Ejecutar la matriz lógica sin conexiones.
- Comprobar que registro ausente, identidad desconocida, servidor distinto y conexiones secundarias bloquean.
- Verificar que los comandos directos no tienen permisos.
- La prueba positiva real se ejecutó previamente sobre `agents-test-bd` (migración y siembra controladas); el preflight de identidad se repitió con éxito el 2026-11-04.

## Ampliación futura

Cada motor necesita un adaptador probado que identifique conexión y entorno, trate conexiones múltiples y demuestre el mismo contexto. Cada comando se habilita individualmente tras autorización.

## Limitaciones

Las credenciales actuales pueden conservar permisos de escritura en el motor. Esta solución no equivale a aislamiento por privilegios del servidor. Sin usuario restringido no existe una frontera de privilegios; solo defensa en la aplicación. La verificación de identidad depende de que el servidor o archivo esté disponible: si no lo está, el mecanismo bloquea y no se afirma protección contra condiciones de carrera. La identidad valida la conexión, no el SQL: `USE otra_base`, `SET search_path`, nombres cualificados o bases SQLite adjuntas pueden cambiar el destino dentro de una conexión validada; el código de aplicación no debe ejecutar SQL arbitrario.

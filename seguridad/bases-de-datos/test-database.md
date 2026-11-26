# Registro oficial de la base de datos TEST

Este es el único registro autorizado del proyecto. No contiene credenciales. Los agentes no pueden cambiarlo. El arquitecto solo puede actualizarlo después de recibir el nombre del usuario, verificar la conexión real y obtener la confirmación de los metadatos.

## Estado

- Estado actual: `CONFIGURED`.
- Escrituras autorizadas: solo mediante los wrappers `test:db:*` habilitados (`migrate`, `seed`, `test`); `rollback` y `fresh` siguen denegados.
- Confirmación del usuario: 2026-10-30.
- Identidad de servidor verificada: sí, fingerprint MariaDB de hostname, puerto y datadir.

## Datos estructurados

<!-- TEST_DATABASE_REGISTRY:BEGIN -->
```json
{
  "schema_version": 1,
  "status": "CONFIGURED",
  "authorized_test_database": {
    "engine": "mariadb",
    "database_name": "agents-test-bd",
    "connection_name": "mariadb",
    "host": "127.0.0.1",
    "port": 3306,
    "schema": null,
    "server_identifier": "b306fe3e469971c213271ab92667693a7660262d2583fd6117afd440ba96bcdb",
    "canonical_application_environment": "TEST"
  },
  "confirmed_by_user": true
}
```
<!-- TEST_DATABASE_REGISTRY:END -->

## Procedimiento de configuración

1. El usuario proporciona el nombre exacto de la base TEST.
2. El arquitecto identifica motor y conexión sin inventar valores.
3. Inspecciona parámetros no sensibles sin exponer secretos.
4. Establece una conexión de consulta mediante un adaptador probado.
5. Consulta la identidad real del destino y todas las conexiones afectadas.
6. Presenta los metadatos al usuario.
7. El usuario confirma explícitamente que son la base TEST autorizada.
8. Se registran los metadatos verificados y `confirmed_by_user: true`.
9. Se cambia `status` a `CONFIGURED`.

Mientras cualquier paso falte, el estado vuelve o permanece bloqueado. Un cambio futuro de base repite todo el procedimiento y mantiene las operaciones detenidas hasta terminar.

## Validación

El lector `mecanismos/src/TestDatabaseRegistry.php` exige un único bloque JSON válido y coherente. La matriz rechaza registros incompletos, no confirmados o incompatibles.

Metadatos verificados el 2026-10-30 con `test:db:verify` y revalidados el 2026-11-04: MariaDB, base `agents-test-bd`, conexión `mariadb`, host `127.0.0.1`, puerto `3306`, `server_identifier` calculado como SHA-256 de `mariadb|@@hostname|@@port|@@datadir`. No se almacenan credenciales ni la ruta real de `datadir`.

## Limitaciones

El registro no prueba por sí mismo la identidad del servidor. No almacena contraseñas ni concede permisos. La validación debe repetirse en el contexto de cada operación.

MariaDB no ofrece un UUID de servidor nativo: el identificador es una huella de la instancia. Si cambia el hostname, el puerto o el directorio de datos, la huella cambia y el registro debe actualizarse; el guard falla de forma cerrada. El usuario confirmó que no administra MariaDB y que usa `root` local sin contraseña; sin un usuario restringido no existe una frontera de privilegios en el motor.

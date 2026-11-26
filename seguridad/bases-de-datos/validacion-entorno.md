# Validación de entorno y conexión

## Identificación

- Categoría: verificación previa y mismo contexto.
- Tecnología: aplicaciones y conexiones de bases de datos.
- Versión: FASE2-SEG-BLOCK-01.
- Alcance: toda operación con posibles efectos de escritura.
- Propietario: arquitecto con aprobación del usuario.
- Estado: adaptador Laravel implementado y ejercitado contra `agents-test-bd`; preflight real e identidad verificados el 2026-11-04; suite `16/16`. Otros frameworks y motores pendientes.

## Reglas

Cada operación exige una validación nueva vinculada al proceso y a la conexión que ejecutarán el comando. No se reutiliza una validación anterior ni una comprobación separada que pueda quedar obsoleta.

## Secuencia obligatoria

1. Cargar la configuración efectiva del proceso.
2. Determinar el entorno real de la aplicación.
3. Resolver todas las conexiones que la operación puede utilizar.
4. Establecer cada conexión con un adaptador de solo lectura.
5. Consultar la identidad desde el servidor o archivo real.
6. Comparar todos los campos obligatorios con el registro.
7. Rechazar conexiones dinámicas, secundarias o destinos desconocidos.
8. Ejecutar solo una operación registrada en ese mismo contexto.
9. Registrar el resultado sin secretos.

## Entorno de aplicación

- Solo `TEST` habilita la evaluación positiva.
- `testing` requiere una equivalencia verificada y registrada; sin ella, los comandos se deniegan y las conexiones se bloquean.
- `local`, `development` y similares nunca se interpretan como TEST.
- En Laravel se revisan `APP_ENV`, configuración cacheada, arranque, proceso de pruebas y overrides. Cualquier contradicción bloquea.

## Identidad y conexiones

- Se comprueban motor, conexión, base, host, puerto, schema cuando aplique e identificador del servidor cuando sea necesario.
- La identidad procede del destino real, no solo de archivos de configuración.
- Migraciones, seeders, factories, modelos, eventos, servicios, tenants y procesos secundarios pueden abrir conexiones adicionales; todas deben conocerse y verificarse.
- Una conexión desconocida o que apunte a un entorno protegido bloquea toda la operación.

## Mismo contexto

Para comandos de aplicación se valida y ejecuta dentro del mismo proceso arrancado. Cada proceso secundario repite la validación antes de escribir. Si no puede demostrarse, el mecanismo permanece deshabilitado.

## Verificación

`AuthorizationMatrix` exige `identity_verified` en cada conexión y una señal de mismo contexto. El adaptador Laravel ejecuta el preflight de identidad de solo lectura antes de cada wrapper destructivo y revalida cada PDO en `ConnectionEstablished` y `beforeExecuting`. La identidad MariaDB se verificó contra `agents-test-bd`; la prueba sintética no sustituye esa verificación.

## Ampliación futura

Replicar el adaptador para otros frameworks y motores, añadir pruebas de cambio de configuración y de carrera, y automatizar la revalidación en procesos secundarios. Cada adaptador se prueba antes de registrarse.

## Limitaciones

El adaptador cubre solo las conexiones que pasan por Laravel. `new PDO`, clientes externos y procesos ajenos no se interceptan. La señal de mismo contexto es un contrato; el preflight depende de que el servidor o archivo esté disponible y, si no lo está, bloquea. Sin usuario de motor restringido no hay frontera de privilegios. PostgreSQL y SQLite no se han probado contra destinos reales. La identidad valida la conexión, no el SQL: `USE`, `SET search_path`, nombres cualificados o bases SQLite adjuntas pueden cambiar el destino dentro de una conexión validada.

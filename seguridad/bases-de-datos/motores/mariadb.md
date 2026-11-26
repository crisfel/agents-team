# Adaptador MariaDB

### Identificación

- Categoría: motor de base de datos.
- Tecnología: cliente distribución MariaDB `10.4.32` y PDO MySQL.
- Versión: especificación inicial.
- Alcance: identificación de conexiones MariaDB.
- Propietario: arquitecto con aprobación del usuario.
- Estado de validación: `IDENTIDAD_VERIFICADA_EN_LECTURA`; la migración y la siembra controladas se ejecutaron previamente sobre `agents-test-bd`; el preflight real debe repetirse cuando el servidor esté disponible.

### Reglas generales

MariaDB no se declara compatible automáticamente con un adaptador MySQL. El servidor real de este proyecto se identificó como MariaDB el 2026-10-30; la conexión usa el driver `mariadb` de Laravel y el adaptador de identidad específico. Las consultas de identidad se limitan a lectura y no escriben.

### Comandos permitidos

No hay comandos habilitados. Un adaptador futuro deberá obtener, mediante consultas de solo lectura:

- Base actual con `SELECT DATABASE()`.
- Hostname y puerto del servidor con `SELECT @@hostname` y `SELECT @@port`.
- Ruta del directorio de datos con `SELECT @@datadir`.
- `server_identifier` como SHA-256 de `mariadb|@@hostname|@@port|@@datadir`. La ruta real no se almacena ni se imprime.

### Comandos prohibidos

Cliente interactivo, escrituras, DDL, bloqueos, procedimientos, archivos, importaciones y SQL arbitrario. Alternativa: ejecución manual por el usuario.

### Excepciones

Ninguna sin adaptador MariaDB probado y base TEST confirmada.

### Verificación

Probar identidad real, compatibilidad de consultas y discrepancias de motor, nombre, host, puerto y servidor. La identidad se verificó el 2026-10-30 con `test:db:verify` sobre `agents-test-bd` y el registro quedó `CONFIGURED`. La prueba de escritura sigue pendiente.

### Ampliación futura

Crear un adaptador específico o validar formalmente uno compartido con MySQL, sin instalar dependencias ni modificar privilegios.

### Limitaciones

El cliente existe en el sistema y el servidor MariaDB respondió en `127.0.0.1:3306`. La identidad no es un UUID nativo: es una huella de hostname, puerto y datadir; si la instancia se mueve o se reinstala, el registro debe actualizarse y el guard bloquea hasta entonces. El usuario confirmó que no administra el motor y que usa `root` local sin contraseña; sin un usuario restringido no existe una frontera de privilegios en el motor.

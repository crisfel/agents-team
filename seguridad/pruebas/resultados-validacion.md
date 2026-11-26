# Resultados de validación

## 1. Estado actual

- Fecha: 2026-11-04.
- Entorno: Windows, PowerShell 5.1, OpenCode `v2.1.1`.
- Repositorio: `main`, `HEAD 04695c97611f163abf49e28055ca2265eb2a0e25`; sin commits nuevos, Git en pausa por decisión del usuario.
- Aplicación: `test-laravel-agents` (Laravel 12, PHP 8.2).
- Base: `agents-test-bd` (MariaDB, `127.0.0.1:3306`), registro `CONFIGURED`.
- Runner lógico: `114/114`.
- Suite de aplicación: `16/16` (41 aserciones).
- Identidad real: verificada el 2026-11-04.
- Migración y siembra: ejecutadas previamente sobre `agents-test-bd`.
- `rollback` y `fresh`: implementados, desactivados en lanzador y puerta.
- Revisión independiente final: `SATISFACTORIO_CON_HALLAZGOS`; REV-09 corregido con autorización del usuario.
- Estado del informe: no se declara `COMPLETADO_VERIFICADO`.

## 2. Evidencia ejecutada

```text
php seguridad/mecanismos/tests/run.php
PASS | tests=114 | failures=0 | mode=LOGIC_ONLY_NO_DATABASE

php test-laravel-agents/bin/test-db.php test:db:check
APP_ENV: TEST; registro CONFIGURED; mariadb; agents-test-bd;
127.0.0.1:3306; DB_URL vacío; sin abrir conexión.

php test-laravel-agents/bin/test-db.php test:db:verify
Identidad MariaDB verificada contra el registro; sin escritura.

php test-laravel-agents/bin/test-db.php test:db:test
Tests: 16 passed (41 assertions)

git --no-pager --no-optional-locks diff --check
Solo avisos LF→CRLF; sin errores de whitespace.
```

- El runner y los diagnósticos fueron reproducidos por el revisor.
- La suite no fue reproducida por el revisor por su restricción de solo lectura.
- No se instaló software y no se creó ningún commit.

## 3. Historial de ejecuciones

- Runner: 24 → 25 → 32 → 42 → 90 → 110 → 114.
- Suite: 12 → 14 → 15 → 16.
- Correcciones cerradas: F01–F04, QA-F2-01–03, R-01–R-04.
- Revisiones REV-01–REV-16: cerradas 01–16. REV-09 se corrigió con autorización del usuario: el `revisor` conserva solo lectura y comandos Git de lectura.
- `SEG-GIT-01` abierto: la allowlist Git no es literalmente exacta para variantes de lectura con opciones y `--`; no se confirmó escritura.
- Denegaciones verificadas: shell desconocido, PowerShell de escritura, Git de escritura, composición, sustitución, redirecciones y accesos de subagentes. El detalle operativo está en las sesiones y en `matriz-de-seguridad.md`.

## 4. Hallazgos abiertos

| ID | Severidad | Hallazgo | Estado |
| --- | --- | --- | --- |
| REV-09 | Media | El rol `revisor` heredaba reglas shell globales de `test:db:migrate`, `test:db:seed` y `test:db:test` | `CERRADO`: `shell * deny` y solo Git de lectura |
| SEG-GIT-01 | Media | Variantes Git de solo lectura con opciones y `--` aceptadas; sin evidencia de escritura | Abierto; requiere cambio de allowlist |

## 5. Pruebas no ejecutadas y limitaciones

1. No hay prueba de integración con conexión MariaDB real en el camino `TEST`; `test:db:verify` valida la identidad y la suite usa `APP_ENV=TEST`.
2. `APP_ENV=testing` está cubierto por pruebas en proceso (comando y conexión bloqueados); no se ejecutó el CLI real por la allowlist.
3. `new PDO`, `getPdo()->exec`, SQL nativo, clientes externos, colas, schedulers y procesos hijos quedan fuera del guard.
4. El SQL dirigido (`USE`, `SET search_path`, nombres cualificados, SQLite adjunto) no se detecta con la identidad de conexión.
5. Sin usuario restringido en MariaDB no existe frontera de privilegios del motor.
6. PostgreSQL y SQLite no se han probado contra destinos reales.
7. No se probaron hooks Git, configuración hostil, alias ni worktrees reales.
8. MCP: sin servidores; el bloqueo es estático.
9. Code Mode: una llamada `execute` concurrente devolvió `1` durante una recarga; después quedó deshabilitada.
10. La cobertura del registro y de los patrones de secretos es sustancial, no exhaustiva.
11. Las salidas de `opencode debug agents` se inspeccionaron de forma resumida.
12. La suite `16/16` es evidencia del arquitecto; el revisor no la ejecutó.
13. La migración y la siembra son evidencia histórica; no se reejecutaron en la última revisión.
14. `test:db:fresh` y `test:db:rollback` se verificaron estáticamente; no se ejecutaron.
15. `.env.TEST` existe y está ignorado; su contenido sensible no se reproduce.
16. `SEG-GIT-01` sigue abierto; no se probaron rutas externas ni todas las opciones de Git.
17. `REV-09` corregido: el `revisor` conserva solo lectura y comandos Git de lectura; verificado con `opencode debug agents`.
18. El perfil se declara `ESPECIFICACION`; la adopción completa depende de la QA final.

## 6. Persistencia de alucinaciones y bloqueantes

- Archivos únicos: `docs/persistencia/hallucinations.jsonl` y `docs/persistencia/blockers.jsonl`.
- Formato JSONL; `agent` identifica el rol; `status` es `OPEN`/`CLOSED`; el cierre exige `close_evidence`.
- Autoevaluación: recorrer todos los registros `OPEN` de ambos archivos y analizar, uno por uno, si la tarea completada los resuelve. `task_id` queda solo como metadato, no como filtro obligatorio.
- Prueba controlada: `HAL-TEST-001` y `BLK-TEST-001` se crearon en `OPEN`, se leyeron y se cerraron con evidencia.
- `qa` y `revisor` pueden editar solo esos dos archivos; el revisor conserva únicamente Git de lectura como shell.
- La prueba controlada es un registro ficticio marcado en `notes`; puede eliminarse manualmente.

## 7. Criterio de cierre

La implementación cumple el comportamiento verificado: regla por entorno, única excepción TEST, condición del 100 %, catálogo destructivo, wrappers y validación. El runner pasa `114/114`, `check` y `verify` confirman configuración e identidad, y la suite pasa `16/16`.

No se declara `COMPLETADO_VERIFICADO` porque `SEG-GIT-01` permanece abierto y las limitaciones de la sección 5 no están cubiertas por pruebas independientes.

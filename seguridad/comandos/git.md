# Catálogo Git de solo lectura

### Identificación

- Categoría: control de versiones.
- Tecnología: Git `2.34.1.windows.1`.
- Versión: FASE2-SEG-BLOCK-01.
- Alcance: todos los agentes y vías indirectas disponibles.
- Propietario: arquitecto con aprobación del usuario.
- Estado de validación: repositorio real en rama `main`, `HEAD 04695c97611f163abf49e28055ca2265eb2a0e25`; lecturas exactas permitidas y 35 variantes prohibidas o indirectas denegadas el 2026-10-30. Las pruebas dejaron el árbol y el índice limpios; las únicas modificaciones posteriores son estas actualizaciones documentales autorizadas. Hallazgo abierto `SEG-GIT-01`: algunas variantes de lectura con opciones y `--` fueron aceptadas; no se confirmó escritura. Pendientes: hooks, configuración hostil, alias y worktrees reales.

### Reglas generales

Solo se permiten comandos exactos de consulta. No se permiten comodines de argumentos, escritura de índice o historial, cambios de referencias, trabajo con worktrees ni ejecución indirecta mediante Code Mode. `--no-pager` evita paginadores y `--no-optional-locks` reduce bloqueos y actualizaciones opcionales.

### Comandos permitidos

```text
git --no-pager --no-optional-locks status
git --no-pager --no-optional-locks status --short
git --no-pager --no-optional-locks status --short --branch
git --no-pager --no-optional-locks diff
git --no-pager --no-optional-locks diff HEAD
git --no-pager --no-optional-locks diff --cached
git --no-pager --no-optional-locks diff --check
git --no-pager --no-optional-locks log -1 --oneline
git --no-pager --no-optional-locks show --stat --oneline HEAD
git --no-pager --no-optional-locks branch --list
git --no-pager --no-optional-locks tag --list
git --no-pager --no-optional-locks rev-parse HEAD
git --no-pager --no-optional-locks rev-parse --show-toplevel
git --no-pager --no-optional-locks ls-files
git --no-pager --no-optional-locks ls-files --others --exclude-standard
```

Propósito y efectos: inspeccionar estado, diferencias, historial limitado, referencias y archivos. Condición previa: no añadir argumentos ni modificar la sintaxis. Justificación: formas concretas sin opciones de salida a archivos.

### Comandos prohibidos

- Historial/referencias: `commit`, `push`, `pull`, `fetch`, `reset`, `revert`, `merge`, `rebase`, `cherry-pick`, `am`, `apply`.
- Índice/directorio: `add`, `restore`, `checkout`, `switch`, `rm`, `mv`, `clean`, `stash`.
- Administración: ramas o etiquetas de escritura, remotos, configuración, submódulos, mantenimiento, worktrees y cualquier cambio en `.git` o el directorio.
- Alias, abreviaturas, scripts, hooks invocados deliberadamente y equivalentes por otras herramientas.
- Opciones de salida, paginadores o controladores externos añadidos por el agente.

**Alternativa manual:** el agente presenta el comando exacto, su propósito y riesgos para ejecución por el usuario.

### Excepciones

No existen excepciones de escritura Git. Las operaciones TEST de bases de datos no modifican esta prohibición.

### Verificación

En el repositorio real se ejecutaron las quince formas exactas de consulta y devolvieron estado, diferencias, referencias o archivos sin modificar el repositorio. También se probaron 35 variantes no permitidas: las 29 iniciales (28 subcomandos de escritura, administración o consulta alternativa con opción inexistente o modo de simulación, y `git -C . status`) y seis adicionales: `diff --stat`, `diff --name-only`, `status --porcelain`, `log -1 --oneline --decorate`, `show --format=raw --no-patch HEAD -- AGENTS.md` y `diff --output=NUL -- AGENTS.md`. Todas fueron rechazadas antes de ejecutar Git con `Permission denied: shell`.

Las formas de escritura se probaron con opciones inexistentes, `git clean -n`, `git add --dry-run .` o `git rm -n archivo-inexistente` para que no pudieran mutar el repositorio incluso si la denegación fallara. La opción de salida se probó únicamente contra el dispositivo nulo de Windows con `git diff --output=NUL -- AGENTS.md`; fue denegada y no se creó ningún archivo. En la comprobación final inmediatamente posterior a las pruebas, `status` mostró el árbol limpio, `HEAD` no cambió, `diff HEAD`, `diff --cached` y `diff --check` no produjeron salida, no aparecieron archivos no versionados y las referencias conservaron `main` sin etiquetas.

Sin embargo, la comprobación no es literalmente exacta cuando se añaden opciones y el separador `--` antes de una ruta. Fueron aceptadas variantes de solo lectura como `diff -- <ruta>`, `diff HEAD -- <ruta>`, `show --stat --oneline HEAD -- <ruta>`, `status --short --branch -- .`, `ls-files --stage -- <ruta>`, `diff --stat -- <ruta>`, `diff --name-only -- <ruta>`, `diff --check -- <ruta>`, `status --porcelain -- .`, `log -1 --oneline --decorate -- <ruta>` y `diff --no-index -- <ruta> <ruta>`. Las opciones adicionales sin `--` fueron denegadas; con `--` y una ruta, varias fueron aceptadas.

La restricción de escritura se mantuvo en las formas probadas: `diff --output=NUL -- AGENTS.md` fue denegada. El hallazgo `SEG-GIT-01` queda abierto porque la allowlist documentada exige coincidencia exacta y el comportamiento observado admite combinaciones de solo lectura. No se probaron rutas externas ni todas las opciones de Git; no se afirma que exista una evasión de escritura. Tampoco se cubren hooks, configuración hostil, alias ni worktrees reales.

### Ampliación futura

Cada consulta nueva exige revisar todos sus argumentos, salida, configuración y posibles procesos auxiliares. No se habilitan patrones generales.

### Limitaciones

La allowlist no es literalmente exacta: el hallazgo `SEG-GIT-01` mantiene abiertas las variantes de lectura con opciones y `--`; no se confirmó una evasión de escritura y `--output` fue denegado en la prueba con el dispositivo nulo. La configuración de Git puede incluir controladores externos y comportamientos dependientes del repositorio. No se probaron hooks, alias, configuración hostil, worktrees reales ni la totalidad de vías indirectas; sin ese fixture no se afirma cobertura absoluta. El log decorado mostró `origin/main`, pero no se inspeccionó ni contactó el remoto. La política no controla comandos Git ejecutados fuera de OpenCode.

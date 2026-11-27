# Especificación del proyecto

> Escaneo actualizado: 2026-11-26. Solo tecnologías usadas o configuradas por el proyecto; no herramientas de la máquina. El arquitecto añade, modifica o elimina bloques según corresponda.
>
> Estados: `Solicitado`, `En implementación`, `Usado`, `No detectado`.

## Lenguajes

- PHP
  - Versión: 8.2.12
  - Evidencia: `php --version`; `seguridad/mecanismos/src/*.php`
  - Estado: Usado

## Frameworks

- Ninguno de aplicación
  - Evidencia: sin `composer.json`, `package.json` ni `vendor/`
  - Estado: No detectado

## Bases de datos

- MariaDB
  - Versión: —
  - Evidencia: `seguridad/bases-de-datos/test-database.md`; base `agents-test-bd`, `127.0.0.1:3306`, conexión `mariadb`
  - Estado: Registrada en TEST; sin conexión activa

No se detectaron otras bases de datos activas.

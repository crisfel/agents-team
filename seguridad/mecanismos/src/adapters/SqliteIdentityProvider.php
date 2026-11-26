<?php

declare(strict_types=1);

namespace MultiagentSecurity\Adapters;

use MultiagentSecurity\ConnectionIdentityProvider;
use MultiagentSecurity\GuardViolation;
use PDO;

/**
 * Identidad de SQLite: la ruta absoluta real del archivo principal. No hay
 * host, puerto ni schema. Una base adjunta o una ruta distinta no forma parte
 * de la identidad principal y queda fuera del registro autorizado.
 */
final class SqliteIdentityProvider implements ConnectionIdentityProvider
{
    public function identity(string $connectionName, array $config, ?PDO $pdo = null): array
    {
        $pdo ??= $this->connect($config);

        $rows = $pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC);
        $file = null;

        foreach ($rows as $row) {
            if (is_array($row) && ($row['name'] ?? null) === 'main') {
                $file = isset($row['file']) ? (string) $row['file'] : '';
                break;
            }
        }

        if ($file === null || $file === '' || $file === ':memory:') {
            throw new GuardViolation('SQLite no identifica un archivo principal verificable.');
        }

        $real = realpath($file);
        if ($real === false) {
            throw new GuardViolation('La ruta real del archivo SQLite no puede verificarse.');
        }

        return [
            'engine' => 'sqlite',
            'database_name' => $real,
            'connection_name' => $connectionName,
            'host' => null,
            'port' => null,
            'schema' => null,
            'server_identifier' => null,
        ];
    }

    private function connect(array $config): PDO
    {
        $database = (string) ($config['database'] ?? '');

        if ($database === '' || $database === ':memory:') {
            throw new GuardViolation('SQLite en memoria no es una base TEST registrable.');
        }

        $real = realpath($database);
        if ($real === false) {
            throw new GuardViolation('El archivo SQLite configurado no existe.');
        }

        try {
            return new PDO('sqlite:' . $real, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (\Throwable) {
            throw new GuardViolation('No se pudo abrir el archivo SQLite de identidad.');
        }
    }
}

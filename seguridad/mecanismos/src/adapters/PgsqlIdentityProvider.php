<?php

declare(strict_types=1);

namespace MultiagentSecurity\Adapters;

use MultiagentSecurity\ConnectionIdentityProvider;
use MultiagentSecurity\GuardViolation;
use PDO;

/**
 * Identidad de PostgreSQL. El identificador estable es el OID del catálogo de
 * la base actual: se conserva mientras la base existe y es legible por el
 * usuario de la aplicación sin privilegios especiales. Si la dirección del
 * servidor no puede obtenerse (por ejemplo, socket local), la identidad queda
 * incompleta y la matriz rechaza la conexión.
 */
final class PgsqlIdentityProvider implements ConnectionIdentityProvider
{
    public function identity(string $connectionName, array $config, ?PDO $pdo = null): array
    {
        $pdo ??= $this->connect($config);

        $statement = $pdo->query(
            'SELECT current_database() AS database_name, '
            . "COALESCE(inet_server_addr()::text, '') AS host, "
            . 'inet_server_port() AS port, '
            . 'current_schema() AS schema, '
            . '(SELECT oid FROM pg_database WHERE datname = current_database()) AS database_oid'
        );

        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new GuardViolation('No se pudo obtener la identidad PostgreSQL.');
        }

        $host = (string) ($row['host'] ?? '');
        $port = $row['port'] === null ? 0 : (int) $row['port'];
        $oid = $row['database_oid'] === null ? '' : (string) $row['database_oid'];

        return [
            'engine' => 'postgresql',
            'database_name' => (string) ($row['database_name'] ?? ''),
            'connection_name' => $connectionName,
            // El host registrado es el endpoint configurado por la aplicación.
            // inet_server_addr() se conserva como diagnóstico del servidor.
            'host' => (string) ($config['host'] ?? ''),
            'port' => $port,
            'schema' => (string) ($row['schema'] ?? ''),
            'server_identifier' => $oid === '' ? null : $oid,
            'server_address' => $host,
        ];
    }

    private function connect(array $config): PDO
    {
        $host = (string) ($config['host'] ?? '');
        $port = (int) ($config['port'] ?? 5432);
        $database = (string) ($config['database'] ?? '');

        if ($host === '' || $database === '') {
            throw new GuardViolation('La configuración PostgreSQL no permite obtener la identidad.');
        }

        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database);

        try {
            return new PDO(
                $dsn,
                (string) ($config['username'] ?? ''),
                (string) ($config['password'] ?? ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]
            );
        } catch (\Throwable) {
            throw new GuardViolation('No se pudo establecer la conexión de identidad PostgreSQL.');
        }
    }
}

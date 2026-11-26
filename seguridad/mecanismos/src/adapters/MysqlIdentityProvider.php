<?php

declare(strict_types=1);

namespace MultiagentSecurity\Adapters;

use MultiagentSecurity\ConnectionIdentityProvider;
use MultiagentSecurity\GuardViolation;
use PDO;
use PDOException;

/**
 * Identidad de MySQL y MariaDB. MySQL usa @@server_uuid. MariaDB no expone
 * ese valor: se usa una huella SHA-256 de hostname, puerto y datadir, estable
 * mientras exista la instancia. Si no se puede obtener, se devuelve null y la
 * matriz rechaza la conexión hasta que exista un identificador verificable.
 */
final class MysqlIdentityProvider implements ConnectionIdentityProvider
{
    public function identity(string $connectionName, array $config, ?PDO $pdo = null): array
    {
        $pdo ??= $this->connect($config);

        $version = $this->scalar($pdo, 'SELECT VERSION()');
        $isMariaDb = stripos($version, 'mariadb') !== false;

        $serverIdentifier = $isMariaDb
            ? $this->mariadbIdentifier($pdo)
            : $this->mysqlIdentifier($pdo);

        return [
            'engine' => $isMariaDb ? 'mariadb' : 'mysql',
            'database_name' => $this->scalar($pdo, 'SELECT DATABASE()'),
            'connection_name' => $connectionName,
            // El host registrado es el endpoint que configura la aplicación.
            // @@hostname es el nombre del servidor y no el destino del cliente.
            'host' => (string) ($config['host'] ?? ''),
            'port' => (int) $this->scalar($pdo, 'SELECT @@port'),
            'schema' => null,
            'server_identifier' => $serverIdentifier,
            'server_hostname' => $this->scalar($pdo, 'SELECT @@hostname'),
        ];
    }

    private function connect(array $config): PDO
    {
        $host = (string) ($config['host'] ?? '');
        $port = (int) ($config['port'] ?? 3306);
        $database = (string) ($config['database'] ?? '');
        $charset = (string) ($config['charset'] ?? 'utf8mb4');

        if ($host === '' || $database === '') {
            throw new GuardViolation('La configuración MySQL no permite obtener la identidad.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);

        try {
            return new PDO(
                $dsn,
                (string) ($config['username'] ?? ''),
                (string) ($config['password'] ?? ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $exception) {
            throw new GuardViolation(
                'No se pudo establecer la conexión de identidad MySQL: '
                . $this->describeConnectionFailure($exception)
            );
        }
    }

    private function mysqlIdentifier(PDO $pdo): ?string
    {
        $candidate = $this->scalar($pdo, 'SELECT @@server_uuid');

        return $candidate !== '' ? $candidate : null;
    }

    /**
     * MariaDB no tiene un UUID de servidor nativo. La huella combina datos
     * estables de la instancia y oculta la ruta real de datadir. Si la
     * instancia se mueve o se reinstala, la huella cambia y el registro debe
     * actualizarse; el guard falla de forma cerrada.
     */
    private function mariadbIdentifier(PDO $pdo): ?string
    {
        $datadir = $this->scalar($pdo, 'SELECT @@datadir');
        if ($datadir === '') {
            return null;
        }

        $hostname = $this->scalar($pdo, 'SELECT @@hostname');
        $port = $this->scalar($pdo, 'SELECT @@port');

        return hash('sha256', implode('|', ['mariadb', $hostname, $port, $datadir]));
    }

    /**
     * Traduce el código del driver a un motivo genérico. No incluye DSN,
     * usuario, contraseña ni el mensaje crudo de PDO.
     */
    private function describeConnectionFailure(PDOException $exception): string
    {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return match ($driverCode) {
            1044 => 'el usuario no tiene acceso a la base indicada.',
            1045 => 'credenciales rechazadas por el servidor.',
            1049 => 'la base de datos indicada no existe.',
            2002, 2003 => 'el servidor no está disponible en el host y puerto configurados.',
            2005 => 'el host configurado no pudo resolverse.',
            2006 => 'el servidor cerró la conexión.',
            default => 'error de conexión no clasificado (código '
                . ($driverCode > 0 ? (string) $driverCode : 'desconocido')
                . ').',
        };
    }

    private function scalar(PDO $pdo, string $sql): string
    {
        $value = $pdo->query($sql)->fetchColumn();

        return is_scalar($value) ? (string) $value : '';
    }
}

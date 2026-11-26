<?php

declare(strict_types=1);

namespace MultiagentSecurity;

use MultiagentSecurity\Adapters\MysqlIdentityProvider;
use MultiagentSecurity\Adapters\PgsqlIdentityProvider;
use MultiagentSecurity\Adapters\SqliteIdentityProvider;

final class EngineIdentity
{
    public static function make(string $driver): ConnectionIdentityProvider
    {
        return match (strtolower(trim($driver))) {
            'mysql', 'mariadb' => new MysqlIdentityProvider(),
            'pgsql', 'postgres', 'postgresql' => new PgsqlIdentityProvider(),
            'sqlite' => new SqliteIdentityProvider(),
            default => throw new GuardViolation('El motor de la conexión no tiene adaptador de identidad aprobado.'),
        };
    }

    public static function canonicalEngine(string $driver): string
    {
        return match (strtolower(trim($driver))) {
            'mysql' => 'mysql',
            'mariadb' => 'mariadb',
            'pgsql', 'postgres', 'postgresql' => 'postgresql',
            'sqlite' => 'sqlite',
            default => throw new GuardViolation('El motor de la conexión no está catalogado.'),
        };
    }
}

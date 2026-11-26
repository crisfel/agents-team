<?php

declare(strict_types=1);

namespace MultiagentSecurity;

use PDO;

interface ConnectionIdentityProvider
{
    /**
     * Obtiene la identidad real de una conexión usando únicamente consultas de
     * lectura. No debe registrar ni devolver credenciales.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function identity(string $connectionName, array $config, ?PDO $pdo = null): array;
}

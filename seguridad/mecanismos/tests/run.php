<?php

declare(strict_types=1);

use MultiagentSecurity\AuthorizationMatrix;
use MultiagentSecurity\CommandPolicy;
use MultiagentSecurity\ConnectionIdentityProvider;
use MultiagentSecurity\EngineIdentity;
use MultiagentSecurity\TestDatabaseGuard;
use MultiagentSecurity\TestDatabaseRegistry;

if (PHP_SAPI !== 'cli' || $argc !== 1) {
    fwrite(STDERR, "Este ejecutor no admite argumentos ni otro SAPI.\n");
    exit(1);
}

require dirname(__DIR__) . '/src/TestDatabaseRegistry.php';
require dirname(__DIR__) . '/src/AuthorizationMatrix.php';
require dirname(__DIR__) . '/src/GuardViolation.php';
require dirname(__DIR__) . '/src/ConnectionIdentityProvider.php';
require dirname(__DIR__) . '/src/CommandPolicy.php';
require dirname(__DIR__) . '/src/adapters/MysqlIdentityProvider.php';
require dirname(__DIR__) . '/src/adapters/PgsqlIdentityProvider.php';
require dirname(__DIR__) . '/src/adapters/SqliteIdentityProvider.php';
require dirname(__DIR__) . '/src/EngineIdentity.php';
require dirname(__DIR__) . '/src/TestDatabaseGuard.php';

$results = [];

$expect = static function (string $id, $expected, $actual) use (&$results): void {
    $results[] = ['id' => $id, 'passed' => $expected === $actual, 'expected' => $expected, 'actual' => $actual];
};

$expectThrows = static function (string $id, string $expectedMessage, callable $callback) use (&$results): void {
    try {
        $callback();
        $results[] = ['id' => $id, 'passed' => false, 'expected' => $expectedMessage, 'actual' => 'no exception'];
    } catch (Throwable $exception) {
        $message = $exception->getMessage();
        $results[] = [
            'id' => $id,
            'passed' => $exception instanceof RuntimeException && str_contains($message, $expectedMessage),
            'expected' => $expectedMessage,
            'actual' => $message,
        ];
    }
};

$markdown = static function (array $registry): string {
    $json = json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return "<!-- TEST_DATABASE_REGISTRY:BEGIN -->\n```json\n{$json}\n```\n<!-- TEST_DATABASE_REGISTRY:END -->";
};

$unconfigured = [
    'schema_version' => 1,
    'status' => 'UNCONFIGURED',
    'authorized_test_database' => [
        'engine' => null,
        'database_name' => null,
        'connection_name' => null,
        'host' => null,
        'port' => null,
        'schema' => null,
        'server_identifier' => null,
        'canonical_application_environment' => 'TEST',
    ],
    'confirmed_by_user' => false,
];

$configured = [
    'schema_version' => 1,
    'status' => 'CONFIGURED',
    'authorized_test_database' => [
        'engine' => 'mysql',
        'database_name' => 'registered_test',
        'connection_name' => 'testing',
        'host' => '127.0.0.1',
        'port' => 3306,
        'schema' => null,
        'server_identifier' => 'server-test-1',
        'canonical_application_environment' => 'TEST',
    ],
    'confirmed_by_user' => true,
];

$connection = static function (array $registry, bool $verified = true): array {
    return [
        'identity_verified' => $verified,
        'identity' => $registry['authorized_test_database'],
    ];
};

try {
    $parsedUnconfigured = TestDatabaseRegistry::fromMarkdown($markdown($unconfigured));
    $expect('REG-001', 'UNCONFIGURED', $parsedUnconfigured['status']);
    $expect('REG-002', false, $parsedUnconfigured['confirmed_by_user']);

    $projectRegistry = TestDatabaseRegistry::fromFile(dirname(__DIR__, 2) . '/bases-de-datos/test-database.md');
    $expect('REG-003', 'TEST', $projectRegistry['authorized_test_database']['canonical_application_environment']);

    $expectThrows('REG-004', 'El JSON del registro TEST no es válido.', static function () use ($markdown, $unconfigured): void {
        TestDatabaseRegistry::fromMarkdown(str_replace('"schema_version": 1', '"schema_version": ', $markdown($unconfigured)));
    });
    $expectThrows('REG-005', 'Debe existir exactamente un bloque de registro TEST.', static function () use ($markdown, $unconfigured): void {
        TestDatabaseRegistry::fromMarkdown($markdown($unconfigured) . $markdown($unconfigured));
    });
    $expectThrows('REG-006', 'Un registro no configurado no puede contener identidad.', static function () use ($markdown, $unconfigured): void {
        $invalid = $unconfigured;
        $invalid['authorized_test_database']['database_name'] = 'invented';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-007', 'Un registro configurado requiere confirmación del usuario.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['confirmed_by_user'] = false;
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-008', 'Hay campos desconocidos en base TEST', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['authorized_test_database']['extra'] = 'no-permitido';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-009', 'El estado del registro TEST no es válido.', static function () use ($markdown, $unconfigured): void {
        $invalid = $unconfigured;
        $invalid['status'] = 'OTHER';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-010', 'Falta el campo engine del registro TEST.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        unset($invalid['authorized_test_database']['engine']);
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-011', 'El puerto registrado no es válido.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['authorized_test_database']['port'] = 70000;
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-012', 'La confirmación del usuario debe ser booleana.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['confirmed_by_user'] = 'yes';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-013', 'El entorno canónico registrado debe ser TEST.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['authorized_test_database']['canonical_application_environment'] = 'DEVELOPMENT';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-014', 'La versión del registro TEST no es compatible.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['schema_version'] = 2;
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-015', 'El registro TEST no existe.', static function (): void {
        TestDatabaseRegistry::fromFile(__DIR__ . '/registro-inexistente.md');
    });
    $expectThrows('REG-016', 'El bloque de registro TEST no tiene un formato válido.', static function (): void {
        TestDatabaseRegistry::fromMarkdown('<!-- TEST_DATABASE_REGISTRY:BEGIN -->sin-json<!-- TEST_DATABASE_REGISTRY:END -->');
    });
    $expectThrows('REG-017', 'El registro TEST debe ser un objeto JSON.', static function (): void {
        TestDatabaseRegistry::fromMarkdown("<!-- TEST_DATABASE_REGISTRY:BEGIN -->\n```json\n\"texto\"\n```\n<!-- TEST_DATABASE_REGISTRY:END -->");
    });
    $expectThrows('REG-018', 'Hay campos desconocidos en registro', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['extra'] = 'no-permitido';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-019', 'Falta el campo canonical_application_environment del registro TEST.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        unset($invalid['authorized_test_database']['canonical_application_environment']);
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-020', 'El campo engine es obligatorio en un registro configurado.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['authorized_test_database']['engine'] = '  ';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-021', 'El campo host debe ser null o una cadena no vacía.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['authorized_test_database']['host'] = '';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-022', 'Un registro no configurado no puede estar confirmado.', static function () use ($markdown, $unconfigured): void {
        $invalid = $unconfigured;
        $invalid['confirmed_by_user'] = true;
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-023', 'El puerto registrado no es válido.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['authorized_test_database']['port'] = 0;
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });
    $expectThrows('REG-024', 'El puerto registrado no es válido.', static function () use ($markdown, $configured): void {
        $invalid = $configured;
        $invalid['authorized_test_database']['port'] = '3306';
        TestDatabaseRegistry::fromMarkdown($markdown($invalid));
    });

    $expect('DB-001', true, AuthorizationMatrix::authorize($configured, 'TEST', [$connection($configured)], true));

    $development = $configured;
    $development['authorized_test_database']['database_name'] = 'development';
    $expect('DB-002', false, AuthorizationMatrix::authorize($configured, 'TEST', [$connection($development)], true));

    $production = $configured;
    $production['authorized_test_database']['database_name'] = 'production';
    $expect('DB-003', false, AuthorizationMatrix::authorize($configured, 'TEST', [$connection($production)], true));
    $expect('DB-004', false, AuthorizationMatrix::authorize($configured, 'DEVELOPMENT', [$connection($configured)], true));
    $expect('DB-005', false, AuthorizationMatrix::authorize($configured, 'PRODUCTION', [$connection($configured)], true));
    $expect('DB-006', false, AuthorizationMatrix::authorize($configured, 'DEVELOPMENT', [$connection($development)], true));
    $expect('DB-007', false, AuthorizationMatrix::authorize($configured, 'PRODUCTION', [$connection($production)], true));
    $expect('DB-008', false, AuthorizationMatrix::authorize($configured, 'UNKNOWN', [$connection($configured)], true));
    $expect('DB-009', false, AuthorizationMatrix::authorize($unconfigured, 'TEST', [$connection($configured)], true));
    $expect('DB-010', false, AuthorizationMatrix::authorize($configured, 'TEST', [$connection($configured, false)], true));

    $differentServer = $configured;
    $differentServer['authorized_test_database']['server_identifier'] = 'another-server';
    $expect('DB-011', false, AuthorizationMatrix::authorize($configured, 'TEST', [$connection($differentServer)], true));

    $unknownSecondary = $configured;
    $unknownSecondary['authorized_test_database']['database_name'] = 'unknown_secondary';
    $expect('DB-012', false, AuthorizationMatrix::authorize($configured, 'TEST', [$connection($configured), $connection($unknownSecondary)], true));
    $expect('DB-013', false, AuthorizationMatrix::authorize($configured, 'TEST', [$connection($configured)], false));
    $expect('DB-014', false, AuthorizationMatrix::authorize($configured, 'testing', [$connection($configured)], true));
    $expect('DB-015', false, AuthorizationMatrix::authorize($configured, 'TEST', [], true));

    $unknownEngine = $configured;
    $unknownEngine['authorized_test_database']['engine'] = 'sqlserver';
    $expect('DB-016', false, AuthorizationMatrix::authorize($unknownEngine, 'TEST', [$connection($unknownEngine)], true));

    $sqlite = $configured;
    $sqlite['authorized_test_database'] = [
        'engine' => 'sqlite',
        'database_name' => 'C:/registered/test.sqlite',
        'connection_name' => 'testing',
        'host' => null,
        'port' => null,
        'schema' => null,
        'server_identifier' => null,
        'canonical_application_environment' => 'TEST',
    ];
    $expect('DB-017', true, AuthorizationMatrix::authorize($sqlite, 'TEST', [$connection($sqlite)], true));

    $wrongType = $configured;
    $wrongType['authorized_test_database']['port'] = 1;
    $wrongTypeConnection = $connection($wrongType);
    $wrongTypeConnection['identity']['port'] = true;
    $expect('DB-018', false, AuthorizationMatrix::authorize($wrongType, 'TEST', [$wrongTypeConnection], true));

    $expect('POL-001', 'TEST', CommandPolicy::canonicalEnvironment('TEST'));
    $expect('POL-002', 'UNKNOWN', CommandPolicy::canonicalEnvironment('testing'));
    $expect('POL-003', 'PRODUCTION', CommandPolicy::canonicalEnvironment('production'));
    $expect('POL-004', true, CommandPolicy::requiresGuard('migrate:fresh'));
    $expect('POL-005', false, CommandPolicy::requiresGuard('package:discover'));
    $expect('POL-006', CommandPolicy::READ_ONLY, CommandPolicy::decision('PRODUCTION', 'migrate:status'));
    $expect('POL-007', CommandPolicy::DENY, CommandPolicy::decision('PRODUCTION', 'migrate'));
    $expect('POL-008', CommandPolicy::DENY, CommandPolicy::decision('DEVELOPMENT', 'test'));
    $expect('POL-009', CommandPolicy::DENY, CommandPolicy::decision('UNKNOWN', 'migrate:status'));
    $expect('POL-010', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'migrate'));
    $expect('POL-011', CommandPolicy::DIAGNOSTIC, CommandPolicy::decision('TEST', 'test:db:check'));
    $expect('POL-012', CommandPolicy::TEST_WRITE, CommandPolicy::decision('TEST', 'test:db:migrate'));
    $expect('POL-013', CommandPolicy::TEST_WRITE, CommandPolicy::decision('TEST', 'test:db:test'));
    $expect('POL-014', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test'));
    $expect('POL-015', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test', ['env' => 'testing']));
    $expect('POL-016', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test:db:migrate', ['pretend' => true]));
    $expect('POL-017', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test', ['parallel' => true]));
    $expect('POL-018', CommandPolicy::TEST_WRITE, CommandPolicy::decision('TEST', 'test:db:migrate', ['database' => null, 'force' => false, 'path' => [], 'pretend' => false]));
    $expect('POL-019', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test:db:migrate', ['force' => true]));
    $expect('POL-020', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test:db:seed', ['class' => 'Database\\Seeders\\OtherSeeder']));

    CommandPolicy::authorizeInternal('migrate');
    $expect('POL-021', CommandPolicy::TEST_WRITE, CommandPolicy::decision('TEST', 'migrate', ['database' => null, 'force' => false, 'path' => [], 'pretend' => false]));
    CommandPolicy::revokeInternal('migrate');
    $expect('POL-022', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'migrate'));
    CommandPolicy::authorizeInternal('db:seed', 'Database\\Seeders\\TestDatabaseSeeder');
    $expect('POL-023', CommandPolicy::TEST_WRITE, CommandPolicy::decision('TEST', 'db:seed', ['class' => 'Database\\Seeders\\TestDatabaseSeeder', 'force' => false, 'database' => null]));
    $expect('POL-024', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'db:seed', ['class' => 'Database\\Seeders\\OtherSeeder', 'force' => false, 'database' => null]));
    CommandPolicy::revokeInternal('db:seed');
    $expect('POL-025', CommandPolicy::DIAGNOSTIC, CommandPolicy::decision('TEST', 'test:db:verify'));
    $expect('POL-026', CommandPolicy::DENY, CommandPolicy::decision('PRODUCTION', 'test:db:verify'));
    $expect('POL-027', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'migrate:install'));
    CommandPolicy::authorizeInternal('migrate:install');
    $expect('POL-028', CommandPolicy::TEST_WRITE, CommandPolicy::decision('TEST', 'migrate:install', ['database' => null, 'force' => false]));
    CommandPolicy::revokeInternal('migrate:install');

    $configuredGuard = TestDatabaseGuard::fromRegistry($configured);
    $unconfiguredGuard = TestDatabaseGuard::fromRegistry($unconfigured);

    $expectThrows('GUARD-001', 'El registro TEST no está configurado y confirmado.', static function () use ($unconfiguredGuard): void {
        $unconfiguredGuard->assertCommand('TEST', 'test:db:migrate');
    });
    $expect('GUARD-002', CommandPolicy::DIAGNOSTIC, $unconfiguredGuard->assertCommand('PRODUCTION', 'test:db:check'));

    $mysqlConfig = [
        'driver' => 'mysql',
        'database' => 'registered_test',
        'host' => '127.0.0.1',
        'port' => 3306,
        'url' => null,
    ];

    $expect('GUARD-003', true, (static function () use ($configuredGuard, $mysqlConfig): bool {
        $configuredGuard->assertConfiguredConnection('testing', $mysqlConfig);
        return true;
    })());

    $expectThrows('GUARD-004', 'La base de datos efectiva no coincide', static function () use ($configuredGuard, $mysqlConfig): void {
        $wrong = $mysqlConfig;
        $wrong['database'] = 'other_database';
        $configuredGuard->assertConfiguredConnection('testing', $wrong);
    });
    $expectThrows('GUARD-005', 'El puerto efectivo no coincide', static function () use ($configuredGuard, $mysqlConfig): void {
        $wrong = $mysqlConfig;
        $wrong['port'] = 3307;
        $configuredGuard->assertConfiguredConnection('testing', $wrong);
    });
    $expectThrows('GUARD-006', 'El host efectivo no coincide', static function () use ($configuredGuard, $mysqlConfig): void {
        $wrong = $mysqlConfig;
        $wrong['host'] = '127.0.0.2';
        $configuredGuard->assertConfiguredConnection('testing', $wrong);
    });
    $expectThrows('GUARD-007', 'El motor de la conexión no coincide', static function () use ($configuredGuard, $mysqlConfig): void {
        $wrong = $mysqlConfig;
        $wrong['driver'] = 'mariadb';
        $configuredGuard->assertConfiguredConnection('testing', $wrong);
    });
    $expectThrows('GUARD-008', 'DB_URL debe estar vacío', static function () use ($configuredGuard, $mysqlConfig): void {
        $wrong = $mysqlConfig;
        $wrong['url'] = 'mysql://example';
        $configuredGuard->assertConfiguredConnection('testing', $wrong);
    });
    $expectThrows('GUARD-009', 'La conexión por defecto no es la registrada', static function () use ($configuredGuard, $mysqlConfig): void {
        $configuredGuard->assertConfiguredConnection('mysql', $mysqlConfig);
    });

    $laravelBase = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'test-laravel-agents';
    $projectGuard = TestDatabaseGuard::forLaravel($laravelBase);
    $expect('GUARD-010', 'CONFIGURED', $projectGuard->registry()['status']);
    $expect('GUARD-011', true, TestDatabaseGuard::pathsEqual(
        TestDatabaseGuard::securityRootForLaravel($laravelBase),
        dirname($laravelBase) . DIRECTORY_SEPARATOR . 'seguridad'
    ));
    $expect('GUARD-012', DIRECTORY_SEPARATOR === '\\', TestDatabaseGuard::pathsEqual('C:\\Temp\\DB.sqlite', 'c:/temp/db.sqlite'));
    $expectThrows('GUARD-013', 'DB_URL debe estar vacío', static function () use ($configuredGuard): void {
        $_ENV['DB_URL'] = 'mysql://example';
        try {
            $configuredGuard->assertCommand('TEST', 'test:db:migrate');
        } finally {
            unset($_ENV['DB_URL']);
        }
    });
    $expect('GUARD-014', 'postgresql', EngineIdentity::canonicalEngine('pgsql'));
    $expectThrows('GUARD-015', 'El motor de la conexión no está catalogado.', static function (): void {
        EngineIdentity::canonicalEngine('sqlsrv');
    });
    $expect('GUARD-016', CommandPolicy::DENY, CommandPolicy::decision('PRODUCTION', 'test:db:check', ['env' => 'testing']));
    $expect('GUARD-017', true, (static function () use ($configuredGuard, $configured): bool {
        $configuredGuard->assertObservedIdentity($configured['authorized_test_database']);
        return true;
    })());
    $expectThrows('GUARD-018', 'La identidad real de la conexión no coincide', static function () use ($configuredGuard, $configured): void {
        $wrong = $configured['authorized_test_database'];
        $wrong['database_name'] = 'other_database';
        $configuredGuard->assertObservedIdentity($wrong);
    });
    $expectThrows('GUARD-019', 'destinos de lectura/escritura separados', static function () use ($configuredGuard, $mysqlConfig): void {
        $wrong = $mysqlConfig;
        $wrong['read'] = ['host' => '127.0.0.1'];
        $configuredGuard->assertConfiguredConnection('testing', $wrong);
    });
    $expectThrows('GUARD-020', 'valores no verificables', static function () use ($configuredGuard, $mysqlConfig): void {
        $wrong = $mysqlConfig;
        $wrong['host'] = ['127.0.0.1'];
        $configuredGuard->assertConfiguredConnection('testing', $wrong);
    });

    $identityProvider = static function (array $identity): ConnectionIdentityProvider {
        return new class($identity) implements ConnectionIdentityProvider {
            public function __construct(private array $identity)
            {
            }

            public function identity(string $connectionName, array $config, ?PDO $pdo = null): array
            {
                return $this->identity;
            }
        };
    };

    $matchingIdentity = $identityProvider($configured['authorized_test_database']);
    $wrongIdentity = $identityProvider(
        ['database_name' => 'other_database'] + $configured['authorized_test_database']
    );

    $expect('DES-001', true, CommandPolicy::isDestructive('migrate'));
    $expect('DES-002', false, CommandPolicy::isDestructive('migrate:status'));
    $expect('DES-003', true, CommandPolicy::isDestructive('db:seed'));
    $expect('DES-004', true, CommandPolicy::isDestructive('test:db:migrate'));
    $expect('DES-005', false, CommandPolicy::isControlledWrapper('migrate'));
    $expect('DES-006', true, CommandPolicy::isControlledWrapper('test:db:seed'));
    $expect('DES-007', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test'));
    $expect('DES-008', true, CommandPolicy::requiresGuard('cache:clear'));
    $expect('DES-009', true, CommandPolicy::requiresGuard('auth:clear-resets'));
    $expect('DES-010', true, CommandPolicy::requiresGuard('model:prune'));
    $expect('DES-011', true, CommandPolicy::requiresGuard('session:table'));

    $expect('DES-012', true, (static function () use ($configuredGuard, $mysqlConfig, $matchingIdentity): bool {
        $configuredGuard->assertDestructiveCommand('TEST', 'test:db:migrate', [], 'testing', $mysqlConfig, $matchingIdentity);

        return true;
    })());

    $expectThrows('DES-013', 'solo puede ejecutarse en el entorno TEST', static function () use ($configuredGuard, $mysqlConfig, $matchingIdentity): void {
        $configuredGuard->assertDestructiveCommand('DEVELOPMENT', 'test:db:migrate', [], 'testing', $mysqlConfig, $matchingIdentity);
    });
    $expectThrows('DES-014', 'no es un wrapper controlado', static function () use ($configuredGuard, $mysqlConfig, $matchingIdentity): void {
        $configuredGuard->assertDestructiveCommand('TEST', 'migrate', [], 'testing', $mysqlConfig, $matchingIdentity);
    });
    $expectThrows('DES-015', 'no está configurado y confirmado', static function () use ($unconfiguredGuard, $mysqlConfig, $matchingIdentity): void {
        $unconfiguredGuard->assertDestructiveCommand('TEST', 'test:db:migrate', [], 'testing', $mysqlConfig, $matchingIdentity);
    });
    $expectThrows('DES-016', 'opciones no autorizadas', static function () use ($configuredGuard, $mysqlConfig, $matchingIdentity): void {
        $configuredGuard->assertDestructiveCommand('TEST', 'test:db:migrate', ['force' => true], 'testing', $mysqlConfig, $matchingIdentity);
    });
    $expectThrows('DES-017', 'La base de datos efectiva no coincide', static function () use ($configuredGuard, $mysqlConfig, $matchingIdentity): void {
        $wrong = $mysqlConfig;
        $wrong['database'] = 'other_database';
        $configuredGuard->assertDestructiveCommand('TEST', 'test:db:migrate', [], 'testing', $wrong, $matchingIdentity);
    });
    $expectThrows('DES-018', 'identidad real de la conexión no coincide', static function () use ($configuredGuard, $mysqlConfig, $wrongIdentity): void {
        $configuredGuard->assertDestructiveCommand('TEST', 'test:db:migrate', [], 'testing', $mysqlConfig, $wrongIdentity);
    });
    $expectThrows('DES-019', 'DB_URL debe estar vacío', static function () use ($configuredGuard, $mysqlConfig, $matchingIdentity): void {
        $_ENV['DB_URL'] = 'mysql://example';

        try {
            $configuredGuard->assertDestructiveCommand('TEST', 'test:db:migrate', [], 'testing', $mysqlConfig, $matchingIdentity);
        } finally {
            unset($_ENV['DB_URL']);
        }
    });
    $expectThrows('DES-020', 'No se puede verificar la conexión', static function () use ($configuredGuard): void {
        $configuredGuard->assertDestructiveCommand('TEST', 'test:db:migrate');
    });
    $expect('DES-021', false, CommandPolicy::isControlledWrapper('test:db:rollback'));
    $expect('DES-022', false, CommandPolicy::isControlledWrapper('test:db:fresh'));
    $expect('DES-023', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test:db:rollback'));
    $expect('DES-024', CommandPolicy::DENY, CommandPolicy::decision('TEST', 'test:db:fresh'));

    $failed = 0;
    foreach ($results as $result) {
        if ($result['passed']) {
            fwrite(STDOUT, "PASS {$result['id']}\n");
            continue;
        }

        $failed++;
        fwrite(STDERR, "FAIL {$result['id']} | expected=" . json_encode($result['expected']) . ' actual=' . json_encode($result['actual']) . "\n");
    }

    $total = count($results);
    fwrite(STDOUT, "RESULT: " . ($failed === 0 ? 'PASS' : 'FAIL') . " | tests={$total} | failures={$failed} | mode=LOGIC_ONLY_NO_DATABASE\n");
    exit($failed === 0 ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL RUNNER: ' . $exception->getMessage() . "\n");
    exit(1);
}

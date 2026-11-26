<?php

declare(strict_types=1);

namespace MultiagentSecurity;

final class CommandPolicy
{
    public const READ_ONLY = 'READ_ONLY';
    public const TEST_WRITE = 'TEST_WRITE';
    public const DIAGNOSTIC = 'DIAGNOSTIC';
    public const DENY = 'DENY';

    /**
     * Comandos que solo leen información y no modifican la base de datos.
     * La lista es cerrada y se aplica fuera de TEST.
     *
     * @var list<string>
     */
    private const READ_ONLY_COMMANDS = [
        'migrate:status',
        'db:show',
        'db:table',
        'model:show',
    ];

    /**
     * Puntos de entrada controlados para operaciones con efecto en TEST.
     *
     * @var list<string>
     */
    private const TEST_WRAPPERS = [
        'test:db:migrate',
        'test:db:seed',
        'test:db:test',
    ];

    /**
     * Comandos u operaciones que crean, modifican o eliminan datos o
     * estructura en una base de datos, o que pueden hacerlo de forma
     * arbitraria. La lista es explícita y cerrada.
     *
     * @var list<string>
     */
    private const DESTRUCTIVE_COMMANDS = [
        'migrate',
        'migrate:fresh',
        'migrate:install',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'db:seed',
        'db:wipe',
        'schema:dump',
        'schema:load',
        'model:prune',
        'test',
        'pest',
        'dusk',
        'tinker',
        'db',
        'queue:work',
        'queue:listen',
        'queue:retry',
        'queue:retry-batch',
        'queue:forget',
        'queue:flush',
        'queue:clear',
        'queue:prune-batches',
        'queue:prune-failed',
        'queue:restart',
        'queue:pause',
        'queue:resume',
        'queue:table',
        'queue:failed-table',
        'queue:batches-table',
        'schedule:run',
        'schedule:work',
        'schedule:clear-cache',
        'schedule:interrupt',
        'schedule:test',
        'cache:clear',
        'cache:forget',
        'cache:prune-stale-tags',
        'cache:table',
        'session:table',
        'auth:clear-resets',
        'test:db:migrate',
        'test:db:rollback',
        'test:db:fresh',
        'test:db:seed',
        'test:db:test',
    ];

    /**
     * Comando de diagnóstico que puede ejecutarse en cualquier entorno sin
     * abrir una conexión cuando el registro no está configurado.
     *
     * @var list<string>
     */
    private const DIAGNOSTIC_COMMANDS = [
        'test:db:check',
    ];

    /**
     * Diagnóstico de solo lectura que necesita el entorno TEST pero no un
     * registro previamente configurado: lee la identidad real para que el
     * usuario pueda confirmar los metadatos antes de registrar la base.
     *
     * @var list<string>
     */
    private const TEST_DIAGNOSTIC_COMMANDS = [
        'test:db:verify',
    ];

    /**
     * Conjunto de comandos que el guard de Laravel debe interceptar. No se
     * interceptan comandos de ciclo de vida como package:discover, config:cache
     * o route:cache para no romper el arranque ni los despliegues normales.
     *
     * @var list<string>
     */
    private const GUARDED_COMMANDS = [
        'migrate',
        'migrate:fresh',
        'migrate:install',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'migrate:status',
        'db:seed',
        'db:wipe',
        'db:show',
        'db:table',
        'db:monitor',
        'db',
        'schema:dump',
        'schema:load',
        'model:prune',
        'model:show',
        'test',
        'pest',
        'dusk',
        'tinker',
        'queue:work',
        'queue:listen',
        'queue:retry',
        'queue:retry-batch',
        'queue:forget',
        'queue:flush',
        'queue:clear',
        'queue:prune-batches',
        'queue:prune-failed',
        'queue:restart',
        'queue:pause',
        'queue:resume',
        'queue:table',
        'queue:failed-table',
        'queue:batches-table',
        'queue:failed',
        'queue:monitor',
        'schedule:run',
        'schedule:work',
        'schedule:clear-cache',
        'schedule:interrupt',
        'schedule:test',
        'schedule:list',
        'cache:clear',
        'cache:forget',
        'cache:prune-stale-tags',
        'cache:table',
        'session:table',
        'auth:clear-resets',
        'test:db:check',
        'test:db:migrate',
        'test:db:rollback',
        'test:db:fresh',
        'test:db:seed',
        'test:db:test',
        'test:db:verify',
    ];

    public static function canonicalEnvironment(string $environment): string
    {
        return match (strtolower(trim($environment))) {
            'test' => 'TEST',
            'development', 'local', 'dev' => 'DEVELOPMENT',
            'staging', 'stage' => 'STAGING',
            'production', 'prod' => 'PRODUCTION',
            // El alias testing de Laravel no se acepta de forma implícita.
            default => 'UNKNOWN',
        };
    }

    public static function requiresGuard(string $command): bool
    {
        if (in_array($command, self::GUARDED_COMMANDS, true)) {
            return true;
        }

        foreach (['migrate:', 'db:', 'queue:', 'schedule:', 'cache:', 'auth:', 'model:', 'session:', 'schema:', 'test:db:'] as $prefix) {
            if (str_starts_with($command, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indica si el comando puede crear, modificar o eliminar datos o
     * estructura, o ejecutar código arbitrario con ese potencial.
     */
    public static function isDestructive(string $command): bool
    {
        return in_array($command, self::DESTRUCTIVE_COMMANDS, true);
    }

    /**
     * Solo los wrappers test:db:* pueden ejecutar operaciones destructivas.
     * Los comandos directos de Laravel, aunque estén autorizados internamente,
     * quedan fuera de esta puerta.
     */
    public static function isControlledWrapper(string $command): bool
    {
        return in_array($command, self::TEST_WRAPPERS, true);
    }

    /** @var array<string, true> */
    private static array $internallyAuthorized = [];

    /** @var array<string, string> */
    private static array $internalAllowedClasses = [];

    public static function authorizeInternal(string $command, ?string $allowedClass = null): void
    {
        self::$internallyAuthorized[$command] = true;

        if ($allowedClass !== null) {
            self::$internalAllowedClasses[$command] = $allowedClass;
        }
    }

    public static function revokeInternal(string $command): void
    {
        unset(self::$internallyAuthorized[$command], self::$internalAllowedClasses[$command]);
    }

    public static function isInternallyAuthorized(string $command): bool
    {
        return isset(self::$internallyAuthorized[$command]);
    }

    public static function decision(string $environment, string $command, array $options = []): string
    {
        $internal = self::isInternallyAuthorized($command);
        $allowedClass = $internal ? (self::$internalAllowedClasses[$command] ?? null) : null;

        if (self::hasDangerousOptions($options, $allowedClass)) {
            return self::DENY;
        }

        if (in_array($command, self::DIAGNOSTIC_COMMANDS, true)) {
            return self::DIAGNOSTIC;
        }

        if (in_array($command, self::TEST_DIAGNOSTIC_COMMANDS, true)) {
            return $environment === 'TEST' ? self::DIAGNOSTIC : self::DENY;
        }

        if ($environment === 'UNKNOWN') {
            return self::DENY;
        }

        if ($environment !== 'TEST') {
            return in_array($command, self::READ_ONLY_COMMANDS, true)
                ? self::READ_ONLY
                : self::DENY;
        }

        if (in_array($command, self::READ_ONLY_COMMANDS, true)) {
            return self::READ_ONLY;
        }

        if ($internal) {
            return self::TEST_WRITE;
        }

        if (in_array($command, self::TEST_WRAPPERS, true)) {
            return self::TEST_WRITE;
        }

        return self::DENY;
    }

    public static function hasDangerousOptions(array $options, ?string $allowedClass = null): bool
    {
        foreach (['env', 'database', 'path', 'output'] as $key) {
            if (array_key_exists($key, $options) && !self::isEmptyOption($options[$key])) {
                return true;
            }
        }

        foreach ([
            'realpath',
            'pretend',
            'parallel',
            'recreate-databases',
            'isolated',
            'force',
            'seed',
            'without-tty',
            'coverage',
            'coverage-clover',
            'coverage-cobertura',
            'coverage-html',
            'coverage-text',
            'coverage-xml',
        ] as $key) {
            if (($options[$key] ?? false) === true) {
                return true;
            }
        }

        if (array_key_exists('isolated', $options) && is_array($options['isolated']) && $options['isolated'] !== []) {
            return true;
        }

        if (array_key_exists('class', $options)
            && !self::isEmptyOption($options['class'])
            && ($allowedClass === null || $options['class'] !== $allowedClass)) {
            return true;
        }

        return false;
    }

    private static function isEmptyOption(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [] || $value === false;
    }

    public static function assertControlledOptions(array $options): void
    {
        if (self::hasDangerousOptions($options, 'Database\\Seeders\\TestDatabaseSeeder')) {
            throw new GuardViolation('La operación controlada contiene opciones no autorizadas.');
        }
    }
}

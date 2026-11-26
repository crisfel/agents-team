<?php

declare(strict_types=1);

namespace MultiagentSecurity;

use PDO;
use WeakMap;

/**
 * Guard de ejecución para la base TEST. Decide qué comandos pueden ejecutarse
 * y exige que toda conexión abierta coincida con el registro TEST oficial.
 *
 * El guard es una defensa en la aplicación. No sustituye los privilegios del
 * motor: si las credenciales usadas permiten escribir en otras bases, esta
 * clase no puede impedirlo desde fuera de Laravel.
 */
final class TestDatabaseGuard
{
    private const REGISTRY_RELATIVE_PATH = 'bases-de-datos/test-database.md';

    /** @var WeakMap<PDO, string>|null */
    private ?WeakMap $validatedPdos = null;

    private ?array $registry = null;

    private bool $registryLoaded = false;

    private function __construct(
        private readonly ?string $registryPath,
        ?array $registry = null
    ) {
        if ($registry !== null) {
            TestDatabaseRegistry::assertValid($registry);
            $this->registry = $registry;
            $this->registryLoaded = true;
        }
    }

    public static function fromFile(string $registryPath): self
    {
        if (!is_file($registryPath)) {
            throw new GuardViolation('El registro TEST no existe en la ruta fijada.');
        }

        return new self($registryPath);
    }

    /**
     * Solo para pruebas lógicas sin archivo. No se usa para operar.
     */
    public static function fromRegistry(array $registry): self
    {
        return new self(null, $registry);
    }

    /**
     * La raíz de seguridad se deduce de la ubicación del proyecto Laravel y no
     * puede sustituirse mediante una variable de entorno. Así el registro no
     * puede redirigirse a otro archivo desde la aplicación.
     */
    public static function securityRootForLaravel(string $basePath): string
    {
        $basePath = rtrim($basePath, "\\/");

        return dirname($basePath) . DIRECTORY_SEPARATOR . 'seguridad';
    }

    public static function forLaravel(string $basePath): self
    {
        return self::fromFile(
            self::securityRootForLaravel($basePath) . DIRECTORY_SEPARATOR . self::REGISTRY_RELATIVE_PATH
        );
    }

    public function registry(): array
    {
        if ($this->registryLoaded && $this->registry !== null) {
            return $this->registry;
        }

        if ($this->registryPath === null) {
            throw new GuardViolation('No hay registro TEST cargado.');
        }

        $registry = TestDatabaseRegistry::fromFile($this->registryPath);
        $this->registry = $registry;
        $this->registryLoaded = true;

        return $registry;
    }

    public function configuredRegistry(): array
    {
        $registry = $this->registry();

        if (($registry['status'] ?? null) !== 'CONFIGURED' || ($registry['confirmed_by_user'] ?? null) !== true) {
            throw new GuardViolation('El registro TEST no está configurado y confirmado.');
        }

        return $registry;
    }

    /**
     * @return string CommandPolicy::READ_ONLY, TEST_WRITE o DIAGNOSTIC
     */
    public function assertCommand(string $rawEnvironment, string $command, array $options = []): string
    {
        $environment = CommandPolicy::canonicalEnvironment($rawEnvironment);
        $decision = CommandPolicy::decision($environment, $command, $options);

        if ($decision === CommandPolicy::DENY) {
            throw new GuardViolation(
                sprintf('El comando "%s" no está autorizado en el entorno %s.', $command, $environment)
            );
        }

        if ($decision === CommandPolicy::TEST_WRITE) {
            $this->configuredRegistry();
            $this->assertEnvironmentDbUrlEmpty();
        }

        return $decision;
    }

    /**
     * Puerta única para comandos destructivos: solo se admiten en TEST, solo
     * mediante un wrapper test:db:* y solo si la conexión efectiva coincide al
     * 100 % con el registro oficial. La identidad se lee de una conexión real
     * de solo lectura antes de ejecutar; después, el hook de cada PDO vuelve a
     * validar la conexión que realmente escribe.
     *
     * @param array<string, mixed> $options
     * @param array<string, mixed>|null $config
     */
    public function assertDestructiveCommand(
        string $rawEnvironment,
        string $command,
        array $options = [],
        ?string $connectionName = null,
        ?array $config = null,
        ?ConnectionIdentityProvider $identityProvider = null
    ): void {
        if (CommandPolicy::canonicalEnvironment($rawEnvironment) !== 'TEST') {
            throw new GuardViolation('Un comando destructivo solo puede ejecutarse en el entorno TEST.');
        }

        if (!CommandPolicy::isDestructive($command) || !CommandPolicy::isControlledWrapper($command)) {
            throw new GuardViolation('El comando destructivo no es un wrapper controlado de la base TEST.');
        }

        CommandPolicy::assertControlledOptions($options);

        if ($connectionName === null || $connectionName === '' || $config === null) {
            throw new GuardViolation('No se puede verificar la conexión que ejecutaría el comando destructivo.');
        }

        $this->configuredRegistry();
        $this->assertEnvironmentDbUrlEmpty();
        $this->assertConfiguredConnection($connectionName, $config);

        $provider = $identityProvider ?? EngineIdentity::make((string) ($config['driver'] ?? ''));
        $identity = $provider->identity($connectionName, $config);

        $this->assertObservedIdentity($identity);
    }

    /**
     * Comprueba la configuración efectiva de la conexión antes de abrir PDO.
     * No sustituye la verificación de identidad real.
     */
    public function assertConfiguredConnection(string $connectionName, array $config): void
    {
        $registry = $this->configuredRegistry();
        $registered = $registry['authorized_test_database'];

        if ($connectionName !== $registered['connection_name']) {
            throw new GuardViolation('La conexión por defecto no es la registrada para TEST.');
        }

        $engine = EngineIdentity::canonicalEngine((string) ($config['driver'] ?? ''));
        if ($engine !== $registered['engine']) {
            throw new GuardViolation('El motor de la conexión no coincide con el registro TEST.');
        }

        if (!empty($config['url'])) {
            throw new GuardViolation('DB_URL debe estar vacío: no se admite una URL que sustituya la conexión.');
        }

        $this->assertEnvironmentDbUrlEmpty();

        if (array_key_exists('read', $config) || array_key_exists('write', $config)) {
            throw new GuardViolation('La configuración declara destinos de lectura/escritura separados; solo se admite una conexión TEST.');
        }

        foreach (['database', 'host', 'port', 'schema', 'search_path'] as $key) {
            if (array_key_exists($key, $config) && $config[$key] !== null && !is_scalar($config[$key])) {
                throw new GuardViolation('La configuración de la conexión contiene valores no verificables.');
            }
        }

        if ($engine === 'sqlite') {
            $configured = (string) ($config['database'] ?? '');
            if ($configured === '' || $configured === ':memory:') {
                throw new GuardViolation('SQLite en memoria no es una base TEST registrable.');
            }

            $configuredReal = realpath($configured);
            $registeredReal = realpath((string) $registered['database_name']);

            if ($configuredReal === false || $registeredReal === false || !self::pathsEqual($configuredReal, $registeredReal)) {
                throw new GuardViolation('El archivo SQLite efectivo no coincide con el registrado para TEST.');
            }

            return;
        }

        if ((string) ($config['database'] ?? '') !== (string) $registered['database_name']) {
            throw new GuardViolation('La base de datos efectiva no coincide con el registro TEST.');
        }

        if ($registered['host'] !== null
            && strcasecmp((string) ($config['host'] ?? ''), (string) $registered['host']) !== 0) {
            throw new GuardViolation('El host efectivo no coincide con el registro TEST.');
        }

        if ($registered['port'] !== null && (int) ($config['port'] ?? 0) !== (int) $registered['port']) {
            throw new GuardViolation('El puerto efectivo no coincide con el registro TEST.');
        }

        if ($registered['schema'] !== null) {
            $effectiveSchema = $config['search_path'] ?? $config['schema'] ?? null;
            if ((string) ($effectiveSchema ?? '') !== (string) $registered['schema']) {
                throw new GuardViolation('El schema efectivo no coincide con el registro TEST.');
            }
        }
    }

    /**
     * Obtiene la identidad desde el PDO real y la compara con el registro.
     */
    public function assertIdentity(string $connectionName, array $config, PDO $pdo): void
    {
        $this->assertConfiguredConnection($connectionName, $config);

        $actual = EngineIdentity::make((string) ($config['driver'] ?? ''))
            ->identity($connectionName, $config, $pdo);

        $this->assertObservedIdentity($actual);
    }

    /**
     * Compara una identidad ya observada con el registro. Lo usa el comando
     * test:db:verify para validar la identidad sin abrir la conexión de
     * Laravel ni reutilizar una validación anterior.
     */
    public function assertObservedIdentity(array $identity): void
    {
        $authorized = AuthorizationMatrix::authorize(
            $this->configuredRegistry(),
            'TEST',
            [[
                'identity_verified' => true,
                'identity' => $identity,
            ]],
            true
        );

        if (!$authorized) {
            throw new GuardViolation('La identidad real de la conexión no coincide con el registro TEST.');
        }
    }

    /**
     * Valida cada objeto PDO una sola vez y vuelve a validar si Laravel crea
     * una conexión nueva (reconexión, read/write separados o purge).
     */
    public function assertPdo(string $connectionName, array $config, PDO $pdo): void
    {
        $this->validatedPdos ??= new WeakMap();
        $fingerprint = $this->fingerprint($connectionName, $config);

        if (isset($this->validatedPdos[$pdo]) && $this->validatedPdos[$pdo] === $fingerprint) {
            return;
        }

        $this->assertIdentity($connectionName, $config, $pdo);
        $this->validatedPdos[$pdo] = $fingerprint;
    }

    public function assertEnvironmentDbUrlEmpty(): void
    {
        foreach ([$_ENV, $_SERVER] as $source) {
            if (array_key_exists('DB_URL', $source) && trim((string) $source['DB_URL']) !== '') {
                throw new GuardViolation('DB_URL debe estar vacío en el entorno TEST.');
            }
        }

        $value = getenv('DB_URL');
        if ($value !== false && trim($value) !== '') {
            throw new GuardViolation('DB_URL debe estar vacío en el entorno TEST.');
        }
    }

    public static function pathsEqual(string $left, string $right): bool
    {
        $normalize = static function (string $path): string {
            $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);

            return rtrim($path, DIRECTORY_SEPARATOR);
        };

        $left = $normalize($left);
        $right = $normalize($right);

        return DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp($left, $right) === 0
            : $left === $right;
    }

    private function fingerprint(string $connectionName, array $config): string
    {
        $parts = [
            $connectionName,
            (string) ($config['driver'] ?? ''),
            (string) ($config['database'] ?? ''),
            (string) ($config['host'] ?? ''),
            (string) ($config['port'] ?? ''),
            (string) ($config['search_path'] ?? $config['schema'] ?? ''),
            (string) ($config['url'] ?? ''),
        ];

        return hash('sha256', implode("\0", $parts));
    }
}

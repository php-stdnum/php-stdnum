<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Doctrine;

use Closure;
use Doctrine\DBAL\Connection;
use LogicException;
use ReflectionObject;
use Stdnum\Doctrine\IdentifierTypeRegistry;

/**
 * Checks global type conflicts immediately before DoctrineBundle initializes types.
 *
 * @internal
 */
final readonly class IdentifierConnectionFactory
{
    private Closure $createConnection;

    /** @param array<array-key, mixed> $typesConfig DoctrineBundle's final constructor argument. */
    public function __construct(#[\SensitiveParameter] object $factory, #[\SensitiveParameter] array $typesConfig)
    {
        self::assertConfiguredTypes($typesConfig);
        $callback = [$factory, 'createConnection'];
        if (! is_callable($callback)) {
            throw new LogicException('The Doctrine connection factory must support createConnection.');
        }
        $this->createConnection = Closure::fromCallable($callback);
    }

    /**
     * DoctrineBundle 2 passes four arguments and Bundle 3 passes three. A
     * variadic boundary accepts both contracts and protects every supplied
     * argument, including connection parameters and their credentials.
     */
    public function createConnection(#[\SensitiveParameter] mixed ...$arguments): Connection
    {
        IdentifierTypeRegistry::assertCompatible();
        $connection = ($this->createConnection)(...$arguments);
        if (! $connection instanceof Connection) {
            throw new LogicException('The Doctrine connection factory returned an incompatible connection.');
        }
        self::assertEffectiveTypes($connection);

        return $connection;
    }

    /**
     * DBAL 4.6 converts through the type provider of each connection. A compiler pass
     * that runs after the container was inspected can still replace that provider, so
     * the provider in force is checked once the connection exists: every identifier
     * type name it resolves must give the generated type, and no generated type may
     * be provided under another name.
     */
    private static function assertEffectiveTypes(#[\SensitiveParameter] Connection $connection): void
    {
        $configuration = $connection->getConfiguration();
        $reflection = new ReflectionObject($configuration);
        if (! $reflection->hasMethod('getTypeProvider')) {
            // Earlier DBAL versions resolve every connection through the global registry checked above.
            return;
        }
        $provider = $reflection->getMethod('getTypeProvider')->invoke($configuration);
        if (! is_object($provider) || ! is_iterable($provider) || ! method_exists($provider, 'has') || ! method_exists($provider, 'get')) {
            throw new LogicException('The Doctrine connection type provider cannot be inspected.');
        }
        $expected = IdentifierTypeRegistry::typeMap();
        foreach ($expected as $name => $class) {
            $type = $provider->has($name) === true ? $provider->get($name) : null;
            if ($type !== null && (! is_object($type) || $type::class !== $class)) {
                throw new LogicException('A Doctrine connection type provider resolves an identifier type to another class.');
            }
        }
        $namesByClass = array_flip($expected);
        foreach ($provider as $name => $type) {
            $expectedName = is_object($type) ? ($namesByClass[$type::class] ?? null) : null;
            if ($expectedName !== null && $expectedName !== $name) {
                throw new LogicException('A Doctrine connection type provider supplies an identifier type under another name.');
            }
        }
    }

    /** @param array<array-key, mixed> $typesConfig */
    public static function assertConfiguredTypes(#[\SensitiveParameter] array $typesConfig): void
    {
        $expected = IdentifierTypeRegistry::typeMap();
        foreach ($expected as $name => $class) {
            $definition = $typesConfig[$name] ?? null;
            $configuredClass = is_array($definition) ? ($definition['class'] ?? null) : $definition;
            if ($configuredClass !== $class) {
                throw new LogicException('The final Doctrine identifier type configuration is incomplete or conflicting.');
            }
        }
        $namesByClass = array_flip($expected);
        foreach ($typesConfig as $name => $definition) {
            $configuredClass = is_array($definition) ? ($definition['class'] ?? null) : $definition;
            if (is_string($configuredClass) && isset($namesByClass[$configuredClass]) && $namesByClass[$configuredClass] !== $name) {
                throw new LogicException('A Doctrine identifier type class is configured under another name.');
            }
        }
    }

}

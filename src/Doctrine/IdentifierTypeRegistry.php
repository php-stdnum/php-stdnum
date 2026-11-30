<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Doctrine;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\TypeRegistry;
use LogicException;
use ReflectionObject;
use Stdnum\Doctrine\Types\AbstractIdentifierType;
use Stdnum\Registry\Registry;
use Stdnum\Support\BundledData;
use Throwable;

/** Explicit registration only; installing or loading the core changes no DBAL state. */
final class IdentifierTypeRegistry
{
    /** @var array<string, class-string<Type>>|null Immutable generated metadata only. */
    private static ?array $validatedMap = null;

    /**
     * Safe for configuration discovery without a Doctrine installation: class
     * names are read as strings, never instantiated by this operation.
     *
     * @return array<string, class-string<Type>>
     */
    public static function typeMap(): array
    {
        if (self::$validatedMap !== null) {
            return self::$validatedMap;
        }
        /** @var array<string, array{id:string,class:class-string,type:class-string<Type>}> $definitions */
        $definitions = BundledData::table(__DIR__.'/../../resources/doctrine/types.generated.php');
        $map = [];
        foreach ($definitions as $name => $definition) {
            $map[$name] = $definition['type'];
        }

        return $map;
    }

    /**
     * Preflight the complete mapping before any registration. Matching existing
     * name/class pairs retain their instances; foreign names/classes are never
     * overridden. An injected registry supports isolated DBAL applications/tests.
     */
    public static function assertCompatible(#[\SensitiveParameter] ?TypeRegistry $registry = null): void
    {
        $registry ??= self::defaultRegistry();
        $map = self::$validatedMap ??= self::validateMap();
        try {
            $reflection = new ReflectionObject($registry);
            $existing = $reflection->hasMethod('getMap') ? $reflection->getMethod('getMap')->invoke($registry) : $registry;
            if (! is_iterable($existing)) {
                throw new LogicException('A Doctrine type registry must expose iterable registered types.');
            }
            $aliases = [];
            foreach ($existing as $name => $instance) {
                if ($instance instanceof AbstractIdentifierType && $instance::TYPE_NAME !== $name) {
                    $aliases[$instance::class] = true;
                }
            }
        } catch (Throwable) {
            throw new LogicException('The Doctrine type registry could not be inspected.');
        }
        foreach ($map as $name => $class) {
            if ($registry->has($name) && $registry->get($name)::class !== $class) {
                throw new LogicException('A Doctrine identifier type name is already registered with another class.');
            }
            if (isset($aliases[$class])) {
                throw new LogicException('A Doctrine identifier type class is already registered under another name.');
            }
        }
    }

    /** Register only after the complete non-mutating conflict preflight succeeds. */
    public static function registerAll(#[\SensitiveParameter] ?TypeRegistry $registry = null): void
    {
        $registry ??= self::defaultRegistry();
        self::assertCompatible($registry);
        foreach (self::typeMap() as $name => $class) {
            if (! $registry->has($name)) {
                $registry->register($name, new $class());
            }
        }
    }

    /** @return array<string, class-string<Type>> */
    private static function validateMap(): array
    {
        $map = self::typeMap();
        $identifiers = array_column(Registry::all(), 'class', 'id');
        foreach ($map as $name => $class) {
            if (! is_a($class, AbstractIdentifierType::class, true) || $class::TYPE_NAME !== $name
                || $name !== 'stdnum_'.str_replace('.', '_', $class::TYPE_ID)
                || ($identifiers[$class::TYPE_ID] ?? null) !== $class::IDENTIFIER_CLASS) {
                throw new LogicException('The generated Doctrine type mapping is inconsistent.');
            }
        }

        return $map;
    }

    private static function defaultRegistry(): TypeRegistry
    {
        if (! class_exists(Type::class)) {
            throw new LogicException('Install doctrine/dbal before registering identifier types.');
        }
        // On DBAL 4.6 a fresh configuration uses the shared default registry.
        $configuration = new Configuration();
        $reflection = new ReflectionObject($configuration);
        if ($reflection->hasMethod('getTypeProvider')) {
            $registry = $reflection->getMethod('getTypeProvider')->invoke($configuration);
            if (! $registry instanceof TypeRegistry) {
                throw new LogicException('The default Doctrine type provider must be a mutable type registry.');
            }

            return $registry;
        }

        return Type::getTypeRegistry();
    }
}

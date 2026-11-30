<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\TypeRegistry;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Symfony\Doctrine\GuardConnectionFactoriesPass;
use Stdnum\Symfony\Doctrine\IdentifierConnectionFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

beforeEach(function (): void {
    if (! class_exists(ContainerBuilder::class) || ! class_exists(Connection::class)) {
        $this->markTestSkipped('Optional Symfony DependencyInjection and Doctrine DBAL are absent.');
    }
});

it('fails closed on unsupported type configurations and missing callbacks', function (mixed $argument, string $error): void {
    $container = new ContainerBuilder();
    $container->setParameter('stdnum.doctrine.enabled', true);
    $container->setParameter('doctrine.dbal.connection_factory.types', IdentifierTypeRegistry::typeMap());
    $container->register('doctrine.dbal.connection_factory', stdClass::class)->setArgument(0, $argument);
    expect(fn () => (new GuardConnectionFactoriesPass())->process($container))->toThrow(LogicException::class, $error);
})->with([
    'not initialized' => [null, 'The enabled Doctrine integration requires the final DoctrineBundle type configuration.'],
    'unsupported literal' => [42, 'The enabled Doctrine integration requires the final DoctrineBundle type configuration.'],
    'configuration missing a mapping' => [[], 'The final Doctrine identifier type configuration is incomplete or conflicting.'],
    'callback absent' => ['%doctrine.dbal.connection_factory.types%', 'The enabled Doctrine integration requires a DoctrineBundle connection factory definition.'],
]);

it('leaves connection factories untouched until Doctrine integration is enabled', function (): void {
    $container = new ContainerBuilder();
    $factory = new Definition(stdClass::class);
    $connection = new Definition(Connection::class);
    $connection->setFactory([new Reference('doctrine.dbal.connection_factory'), 'createConnection']);
    $container->setDefinition('doctrine.dbal.connection_factory', $factory);
    $container->setDefinition('doctrine.dbal.connection', $connection);
    $refusal = null;
    try {
        (new GuardConnectionFactoriesPass())->process($container);
    } catch (LogicException $e) {
        $refusal = $e->getMessage();
    }
    expect($refusal)->toBeNull();
    expect((string) $connection->getFactory()[0])->toBe('doctrine.dbal.connection_factory')
        ->and($container->hasDefinition('stdnum.doctrine.identifier_connection_factory'))->toBeFalse();
});

it('guards Doctrine callbacks while retaining the original concrete factory service', function (): void {
    $container = new ContainerBuilder();
    $container->setParameter('stdnum.doctrine.enabled', true);
    $original = new Definition(stdClass::class, ['%doctrine.dbal.connection_factory.types%']);
    $container->setParameter('doctrine.dbal.connection_factory.types', IdentifierTypeRegistry::typeMap());
    $container->setDefinition('doctrine.dbal.connection_factory', $original);
    foreach (['parent', 'first', 'second'] as $name) {
        $connection = new Definition(Connection::class);
        $connection->setFactory([new Reference('doctrine.dbal.connection_factory'), 'createConnection']);
        $container->setDefinition($name, $connection);
    }
    $unrelated = new Definition(Connection::class);
    $unrelated->setFactory([new Reference('application_factory'), 'createConnection']);
    $container->setDefinition('unrelated', $unrelated);
    $refusal = null;
    try {
        (new GuardConnectionFactoriesPass())->process($container);
    } catch (LogicException $e) {
        $refusal = $e->getMessage();
    }
    expect($refusal)->toBeNull();
    expect($container->hasDefinition('stdnum.doctrine.identifier_connection_factory'))->toBeTrue();
    foreach (['parent', 'first', 'second'] as $name) {
        $callback = $container->getDefinition($name)->getFactory();
        expect($callback)->toHaveCount(2);
        expect((string) $callback[0])->toBe('stdnum.doctrine.identifier_connection_factory')
            ->and($callback[1])->toBe('createConnection');
    }
    expect($container->getDefinition('doctrine.dbal.connection_factory'))->toBe($original)
        ->and((string) $unrelated->getFactory()[0])->toBe('application_factory')
        ->and($container->getDefinition('stdnum.doctrine.identifier_connection_factory')->getClass())->toBe(IdentifierConnectionFactory::class)
        ->and($container->getDefinition('stdnum.doctrine.identifier_connection_factory')->getArguments())->toHaveKeys([0, 1])
        ->and((string) $container->getDefinition('stdnum.doctrine.identifier_connection_factory')->getArgument(0))->toBe('doctrine.dbal.connection_factory')
        ->and($container->getDefinition('stdnum.doctrine.identifier_connection_factory')->getArgument(1))->toBe('%doctrine.dbal.connection_factory.types%');
});

it('accepts Bundle 2 and 3 callback populations and returns a real SQLite connection', function (): void {
    $factory = new class () {
        public int $arguments = 0;

        public function createConnection(#[SensitiveParameter] mixed ...$arguments): Connection
        {
            $this->arguments = count($arguments);

            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        }
    };
    $guard = new IdentifierConnectionFactory($factory, IdentifierTypeRegistry::typeMap());
    foreach ([3, 4] as $count) {
        $arguments = array_fill(0, $count, null);
        $connection = $guard->createConnection(...$arguments);
        expect($factory->arguments)->toBe($count)->and($connection->fetchOne('SELECT 1'))->toBe(1);
        $connection->close();
    }
});

it('rechecks the shared registry between connections made by the same factory', function (): void {
    $property = new ReflectionProperty(Type::class, 'typeRegistry');
    $original = $property->getValue();
    $registry = new TypeRegistry();
    $property->setValue(null, $registry);
    try {
        $factory = new class () {
            public int $calls = 0;

            public function createConnection(): Connection
            {
                $this->calls++;

                return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
            }
        };
        $guard = new IdentifierConnectionFactory($factory, IdentifierTypeRegistry::typeMap());
        expect($guard->createConnection()->fetchOne('SELECT 1'))->toBe(1);
        $registry->register('application_cnp', new \Stdnum\Doctrine\Types\Generated\RoCnpType());
        expect(fn () => $guard->createConnection())->toThrow(LogicException::class, 'A Doctrine identifier type class is already registered under another name.')
            ->and($factory->calls)->toBe(1);
    } finally {
        $property->setValue(null, $original);
    }
});

it('refuses a late foreign type before invoking the factory and protects every variadic trace argument', function (): void {
    $property = new ReflectionProperty(Type::class, 'typeRegistry');
    $original = $property->getValue();
    $foreign = new StringType();
    $registry = new TypeRegistry(['stdnum_ro_cnp' => $foreign]);
    $property->setValue(null, $registry);
    $beforeArgs = ini_set('zend.exception_ignore_args', '0');
    $beforeLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $factory = new class () {
        public bool $called = false;

        public function createConnection(#[SensitiveParameter] mixed ...$arguments): Connection
        {
            $this->called = true;
            throw new LogicException('The foreign type must be refused before factory entry.');
        }
    };
    $input = 'synthetic-private-connection-argument';
    try {
        foreach ([3, 4] as $count) {
            try {
                (new IdentifierConnectionFactory($factory, IdentifierTypeRegistry::typeMap()))->createConnection(...array_fill(0, $count, ['input' => $input]));
                test()->fail('A foreign type name must fail.');
            } catch (LogicException $exception) {
                expect($exception->getMessage())->toBe('A Doctrine identifier type name is already registered with another class.')
                    ->and($exception->getPrevious())->toBeNull()
                    ->and((string) $exception)->not->toContain($input)
                    ->and($factory->called)->toBeFalse()
                    ->and($registry->get('stdnum_ro_cnp'))->toBe($foreign);
                $frames = array_values(array_filter($exception->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === IdentifierConnectionFactory::class && ($frame['function'] ?? '') === 'createConnection'));
                expect($frames)->toHaveCount(1)->and($frames[0]['args'])->toHaveCount($count);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        $property->setValue(null, $original);
        ini_set('zend.exception_ignore_args', (string) $beforeArgs);
        ini_set('zend.exception_string_param_max_len', (string) $beforeLength);
    }
});


it('rejects final configured foreign classes and aliases before the Doctrine factory can run', function (): void {
    $factory = new class () {
        public bool $called = false;

        public function createConnection(#[SensitiveParameter] mixed ...$arguments): Connection
        {
            $this->called = true;
            throw new LogicException('The bad final type configuration must fail before factory entry.');
        }
    };
    $map = IdentifierTypeRegistry::typeMap();
    $foreign = $map;
    $foreign['stdnum_ro_cnp'] = ['class' => StringType::class];
    expect(fn () => new IdentifierConnectionFactory($factory, $foreign))->toThrow(LogicException::class)
        ->and($factory->called)->toBeFalse();
    $alias = $map;
    $alias['application_alias'] = $map['stdnum_ro_cnp'];
    expect(fn () => new IdentifierConnectionFactory($factory, $alias))->toThrow(LogicException::class)
        ->and($factory->called)->toBeFalse();
});

it('protects actual Bundle extension callback frames containing application data', function (string $method): void {
    $beforeArgs = ini_set('zend.exception_ignore_args', '0');
    $input = 'synthetic-private-container-parameter';
    $container = new ContainerBuilder();
    $container->setParameter('application.identifier', $input);
    $extension = new \Stdnum\Symfony\DependencyInjection\StdnumExtension();
    $container->registerExtension($extension);
    try {
        try {
            if ($method === 'load') {
                // Before configuration validation, a raw config value can carry
                // any application data. The container independently holds it too.
                $extension->load([['validation' => false, 'forms' => false, 'unknown' => $input]], $container);
            } else {
                $container->loadFromExtension('stdnum', ['validation' => false, 'forms' => false, 'doctrine' => ['enabled' => true]]);
                $extension->prepend($container);
            }
            test()->fail('Invalid or missing-component configuration must fail.');
        } catch (LogicException|\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException $exception) {
            $frames = array_values(array_filter($exception->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === \Stdnum\Symfony\DependencyInjection\StdnumExtension::class && ($frame['function'] ?? '') === $method));
            expect($frames)->toHaveCount(1)
                ->and($frames[0]['args'])->toHaveCount($method === 'load' ? 2 : 1);
            foreach ($frames[0]['args'] as $argument) {
                expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', (string) $beforeArgs);
    }
})->with(['load', 'prepend']);

it('guards each connection and preserves upstream lazy locator registrations', function (): void {
    $container = new ContainerBuilder();
    $container->setParameter('stdnum.doctrine.enabled', true);
    $configured = array_map(static fn (string $class): array => ['class' => $class], IdentifierTypeRegistry::typeMap());
    $container->setParameter('doctrine.dbal.connection_factory.types', $configured);
    $provider = \Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass::register(
        $container,
        array_map(static fn (array $type): Definition => new Definition($type['class']), $configured),
    );
    $original = $container->register('doctrine.dbal.connection_factory', stdClass::class)->setArgument(0, $provider);
    $container->register('application.configuration', stdClass::class)->addMethodCall('setTypeProvider');
    $container->register('dbal.configuration', \Doctrine\DBAL\Configuration::class);
    foreach (['first', 'second'] as $id) {
        $container->register($id, Connection::class)->setFactory([new Reference('doctrine.dbal.connection_factory'), 'createConnection']);
    }
    $failure = null;
    try {
        (new GuardConnectionFactoriesPass())->process($container);
    } catch (LogicException $exception) {
        $failure = $exception->getMessage();
    }
    expect($failure)->toBeNull();
    expect($original->getArguments())->toHaveKey(0);
    expect($original->getArgument(0))->toBeInstanceOf(Definition::class);
    expect($original->getArgument(0)->getArguments())->toHaveKey(0);
    expect($container->hasDefinition('stdnum.doctrine.identifier_connection_factory'))->toBeTrue();
    expect($container->getDefinition('stdnum.doctrine.identifier_connection_factory')->getArguments())->toHaveKeys([0, 1])
        ->and($container->getDefinition('doctrine.dbal.connection_factory'))->toBe($original)
        ->and($original->getArgument(0)->getArgument(0))->toBe($provider)
        ->and($container->getDefinition('stdnum.doctrine.identifier_connection_factory')->getArgument(1))->toBe('%doctrine.dbal.connection_factory.types%');
    foreach (['first', 'second'] as $id) {
        expect((string) $container->getDefinition($id)->getFactory()[0])->toBe('stdnum.doctrine.identifier_connection_factory');
    }
});

it('rejects an incomplete or conflicting effective locator before returning any type', function (string $fault): void {
    $map = IdentifierTypeRegistry::typeMap();
    if ($fault === 'missing') {
        unset($map['stdnum_ro_cnp']);
    } elseif ($fault === 'foreign') {
        $map['stdnum_ro_cnp'] = StringType::class;
    } elseif ($fault === 'empty') {
        $map = [];
    } else {
        $map['application.alias'] = $map['stdnum_ro_cnp'];
    }
    $provider = new \Symfony\Component\DependencyInjection\ServiceLocator(array_map(static fn (string $class): Closure => static fn () => new $class(), $map));
    $guard = new \Stdnum\Symfony\Doctrine\GuardedTypeProvider($provider);
    $message = $fault === 'alias' ? 'A Doctrine identifier type class is configured under another name.' : 'The final Doctrine identifier type configuration is incomplete or conflicting.';
    expect(fn () => $guard->getProvidedServices())->toThrow(LogicException::class, $message)
        ->and(fn () => $guard->get('stdnum_ro_cnp'))->toThrow(LogicException::class, $message);
})->with(['missing', 'foreign', 'alias', 'empty']);

it('refuses unsupported services even under unrelated DBAL type names', function (): void {
    $map = IdentifierTypeRegistry::typeMap();
    $map['application.type'] = stdClass::class;
    $provider = new \Symfony\Component\DependencyInjection\ServiceLocator(array_map(static fn (string $class): Closure => static fn () => new $class(), $map));
    $guard = new \Stdnum\Symfony\Doctrine\GuardedTypeProvider($provider);
    expect(fn () => $guard->getProvidedServices())->toThrow(LogicException::class, 'A configured Doctrine type service must provide a DBAL type.');
});

it('checks actual services once even when their declared types are unknown and the services are nonshared', function (): void {
    $calls = 0;
    $factories = [];
    foreach (IdentifierTypeRegistry::typeMap() as $name => $class) {
        $factories[$name] = static function () use ($class, &$calls) {
            ++$calls;

            return new $class();
        };
    }
    $source = new \Symfony\Component\DependencyInjection\ServiceLocator($factories);
    $types = new \Stdnum\Symfony\Doctrine\GuardedTypeProvider($source);
    expect($source->getProvidedServices()['stdnum_ro_cnp'])->toBe('?')
        ->and($calls)->toBe(0)
        ->and($types->has('stdnum_ro_cnp'))->toBeTrue()
        ->and($types->has('unknown'))->toBeFalse()
        ->and($calls)->toBe(0);
    $map = null;
    try {
        $map = $types->getProvidedServices();
    } catch (LogicException $error) {
        $refusal = $error->getMessage();
    }
    expect($refusal ?? null)->toBeNull();
    expect($map)->toBe(IdentifierTypeRegistry::typeMap())
        ->and($calls)->toBe(count($map))
        ->and($types->get('stdnum_ro_cnp'))->toBe($types->get('stdnum_ro_cnp'))
        ->and($types->get('stdnum_ro_cnp')::class)->toBe($map['stdnum_ro_cnp'])
        ->and($calls)->toBe(count($map))
        ->and(fn () => $types->get('unknown'))->toThrow(\Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException::class);
});

it('runs the guard after the upstream locator registration for either bundle registration order', function (bool $stdnumFirst): void {
    $container = new ContainerBuilder();
    $bundle = new \Stdnum\Symfony\StdnumBundle();
    if ($stdnumFirst) {
        $bundle->build($container);
    }
    $upstream = new class () implements \Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface {
        public function process(ContainerBuilder $container): void
        {
        }
    };
    $container->addCompilerPass($upstream, \Symfony\Component\DependencyInjection\Compiler\PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
    if (! $stdnumFirst) {
        $bundle->build($container);
    }
    $passes = $container->getCompiler()->getPassConfig()->getPasses();
    $classes = array_map(static fn (object $pass): string => $pass::class, $passes);
    expect($classes)->toContain(GuardConnectionFactoriesPass::class)
        ->and(array_search(GuardConnectionFactoriesPass::class, $classes, true))->toBeGreaterThan(array_search($upstream, $passes, true));
})->with([false, true]);

it('refuses a locator with an independently configured DBAL connection type provider before wiring callbacks', function (): void {
    $container = new ContainerBuilder();
    $container->setParameter('stdnum.doctrine.enabled', true);
    $container->setParameter('doctrine.dbal.connection_factory.types', IdentifierTypeRegistry::typeMap());
    $locator = \Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass::register($container, []);
    $original = $container->register('doctrine.dbal.connection_factory', stdClass::class)->setArgument(0, $locator);
    $container->register('first.configuration', \Doctrine\DBAL\Configuration::class);
    $container->register('second.configuration', \Doctrine\DBAL\Configuration::class)
        ->addMethodCall('setTypeProvider', [new Reference('application.type_provider')]);
    $connection = $container->register('connection', Connection::class)
        ->setFactory([new Reference('doctrine.dbal.connection_factory'), 'createConnection']);
    expect(fn () => (new GuardConnectionFactoriesPass())->process($container))
        ->toThrow(LogicException::class, 'The enabled Doctrine integration does not support custom per-connection DBAL type providers.')
        ->and($original->getArgument(0))->toBe($locator)
        ->and((string) $connection->getFactory()[0])->toBe('doctrine.dbal.connection_factory')
        ->and($container->hasDefinition('stdnum.doctrine.identifier_connection_factory'))->toBeFalse();
});

it('preserves inline application factories alongside a guarded Doctrine connection', function (): void {
    $container = new ContainerBuilder();
    $container->setParameter('stdnum.doctrine.enabled', true);
    $factory = new class () {
        public function createConnection(): Connection
        {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        }
    };
    $container->register('doctrine.dbal.connection_factory', $factory::class)
        ->setSynthetic(true)
        ->setArgument(0, IdentifierTypeRegistry::typeMap());
    $container->register('application.connection', Connection::class)
        ->setFactory([new Reference('doctrine.dbal.connection_factory'), 'createConnection'])
        ->setPublic(true);
    $container->register('application.iterator', ArrayIterator::class)
        ->setFactory([new Definition(ArrayObject::class, [['sample']]), 'getIterator'])
        ->setPublic(true);

    $failure = null;
    try {
        (new GuardConnectionFactoriesPass())->process($container);
    } catch (Throwable $error) {
        $failure = $error->getMessage();
    }
    expect($failure)->toBeNull()
        ->and($container->hasDefinition('stdnum.doctrine.identifier_connection_factory'))->toBeTrue();
    $container->set('doctrine.dbal.connection_factory', $factory);
    expect($container->get('application.iterator')->getArrayCopy())->toBe(['sample']);
    $connection = $container->get('application.connection');
    expect($connection->fetchOne('SELECT 1'))->toBe(1);
    $connection->close();
});

it('guards the type locator used by DoctrineBundle for each standard connection', function (?string $alteration): void {
    $container = new ContainerBuilder();
    $container->setParameter('stdnum.doctrine.enabled', true);
    $container->setParameter('doctrine.connections', ['default' => 'doctrine.dbal.default_connection']);
    $map = IdentifierTypeRegistry::typeMap();
    $container->setParameter('doctrine.dbal.connection_factory.types', $map);
    $locator = \Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass::register(
        $container,
        array_map(static fn (string $class) => new Definition($class), $map)
    );
    $factory = $container->register('doctrine.dbal.connection_factory', stdClass::class)->setArgument(0, $locator);
    $connection = $container->register('doctrine.dbal.default_connection', Connection::class);
    $connection->setFactory([new Reference('doctrine.dbal.connection_factory'), 'createConnection']);
    $provider = $container->register('doctrine.dbal.default_connection.type_provider', 'Doctrine\Bundle\DoctrineBundle\Dbal\TypeProviderGlobalFallback')
        ->setArgument(0, $locator);
    $config = $container->register('doctrine.dbal.default_connection.configuration', \Doctrine\DBAL\Configuration::class)
        ->addMethodCall('setTypeProvider', [new Reference('doctrine.dbal.default_connection.type_provider')]);
    $config->addMethodCall('setMiddlewares', [[]]);
    $container->register('application.unrelated', ArrayObject::class)->addMethodCall('setTypeProvider');
    if ($alteration !== null) {
        match ($alteration) {
            'class' => $provider->setClass(stdClass::class),
            'factory' => $provider->setFactory([stdClass::class, 'create']),
            'locator' => $provider->setArgument(0, 'unrelated'),
            'duplicate' => $config->addMethodCall('settypeprovider', [new Reference('application.provider')]),
            'literal' => $config->setMethodCalls([['setTypeProvider', ['doctrine.dbal.default_connection.type_provider']]]),
            'missing' => $container->removeDefinition('doctrine.dbal.default_connection.type_provider'),
            'unknown configuration' => $container->setDefinition('doctrine.dbal.default_connection.unexpected', $config),
            'invalid connections' => $container->setParameter('doctrine.connections', 'default'),
            'unregistered' => $container->setParameter('doctrine.connections', []),
            'custom' => $config->setMethodCalls([['settypeprovider', [new Reference('application.provider')]]]),
        };
        expect(fn () => (new GuardConnectionFactoriesPass())->process($container))->toThrow(LogicException::class);

        return;
    }
    try {
        (new GuardConnectionFactoriesPass())->process($container);
    } catch (Throwable $error) {
        test()->fail('The standard DoctrineBundle provider was refused by '.$error::class);
    }
    foreach ([$provider, $factory] as $definition) {
        expect($definition->getArgument(0))->toBeInstanceOf(Definition::class)
            ->and($definition->getArgument(0)->getClass())->toBe(\Stdnum\Symfony\Doctrine\GuardedTypeProvider::class)
            ->and($definition->getArgument(0)->getArgument(0))->toBe($locator);
    }
    expect($provider->getArgument(0)->hasMethodCall('getProvidedServices'))->toBeTrue();
})->with([null, 'class', 'factory', 'locator', 'duplicate', 'literal', 'missing', 'unknown configuration', 'invalid connections', 'unregistered', 'custom']);

it('checks the type provider each connection actually uses when the connection is created', function (string $case): void {
    if (! method_exists(\Doctrine\DBAL\Configuration::class, 'setTypeProvider')) {
        $this->markTestSkipped('This DBAL version resolves every connection through the global registry.');
    }
    $provider = new TypeRegistry();
    IdentifierTypeRegistry::registerAll($provider);
    $configuration = new \Doctrine\DBAL\Configuration();
    match ($case) {
        'generated types', 'without identifier types' => null,
        'foreign class under an identifier name' => $provider->override('stdnum_ro_cnp', new StringType()),
        'identifier class under another name' => $provider->register('application_cnp', new \Stdnum\Doctrine\Types\Generated\RoCnpType()),
        'configuration substituting its provider' => $configuration = new class () extends \Doctrine\DBAL\Configuration {
            public function getTypeProvider(): \Doctrine\DBAL\Types\TypeProvider
            {
                return new TypeRegistry(['stdnum_ro_cnp' => new StringType()]);
            }
        },
    };
    $configuration->setTypeProvider($case === 'without identifier types' ? new TypeRegistry() : $provider);
    $factory = new class ($configuration) {
        public function __construct(private readonly \Doctrine\DBAL\Configuration $configuration)
        {
        }

        public function createConnection(#[SensitiveParameter] mixed ...$arguments): Connection
        {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $this->configuration);
        }
    };
    $guard = new IdentifierConnectionFactory($factory, IdentifierTypeRegistry::typeMap());
    $refusal = match ($case) {
        'foreign class under an identifier name', 'configuration substituting its provider' => 'A Doctrine connection type provider resolves an identifier type to another class.',
        'identifier class under another name' => 'A Doctrine connection type provider supplies an identifier type under another name.',
        default => null,
    };
    if ($refusal !== null) {
        expect(fn () => $guard->createConnection(null, null, null))->toThrow(LogicException::class, $refusal);

        return;
    }
    $connection = $guard->createConnection(null, null, null);
    expect($connection->fetchOne('SELECT 1'))->toBe(1)
        ->and($connection->getConfiguration())->toBe($configuration);
    $connection->close();
})->with([
    'generated types',
    'without identifier types',
    'foreign class under an identifier name',
    'identifier class under another name',
    'configuration substituting its provider',
]);

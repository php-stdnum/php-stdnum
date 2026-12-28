<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Doctrine;

use Doctrine\DBAL\Configuration;
use LogicException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Leave DoctrineBundle's concrete factory service and its decorators intact; guard their connection callbacks.
 *
 * @internal
 */
final class GuardConnectionFactoriesPass implements CompilerPassInterface
{
    public function process(#[\SensitiveParameter] ContainerBuilder $container): void
    {
        if (! $container->hasParameter('stdnum.doctrine.enabled') || $container->getParameter('stdnum.doctrine.enabled') !== true) {
            return;
        }
        $bundleId = $calledId = 'doctrine.dbal.connection_factory';
        while ($container->hasAlias($calledId)) {
            $calledId = (string) $container->getAlias($calledId);
        }
        // Connections call the outermost decorator, while the types belong to the factory it finally decorates.
        $factoryDefinition = $container->getDefinition($calledId);
        $decorated = false;
        while (is_array($decorator = $factoryDefinition->getTag('container.decorator')[0] ?? null) && is_string($decorator['inner'] ?? null)) {
            $decorated = $decorated || ($decorator['id'] ?? null) === $bundleId;
            $factoryDefinition = $container->findDefinition($decorator['inner']);
        }
        if ($calledId !== $bundleId && ! $decorated) {
            // Another service took over the ID through an alias, and nothing shows that it registers the types.
            throw new LogicException('The enabled Doctrine integration requires a DoctrineBundle connection factory definition.');
        }
        $typesArgument = $factoryDefinition->getArgument(0);
        if ($typesArgument instanceof Reference) {
            $this->guardConnectionProviders($container);
            $factoryDefinition->setArgument(0, new Definition(GuardedTypeProvider::class, [$typesArgument]));
            $typesArgument = '%doctrine.dbal.connection_factory.types%';
        }
        $typesConfig = $container->getParameterBag()->resolveValue($typesArgument);
        if (! is_array($typesConfig)) {
            throw new LogicException('The enabled Doctrine integration requires the final DoctrineBundle type configuration.');
        }
        IdentifierConnectionFactory::assertConfiguredTypes($typesConfig);
        $guardId = 'stdnum.doctrine.identifier_connection_factory';
        $guarded = 0;
        foreach ($container->getDefinitions() as $definition) {
            $factory = $definition->getFactory();
            if (! is_array($factory) || ! ($factory[0] ?? null) instanceof Reference || ! in_array((string) $factory[0], [$bundleId, $calledId], true) || ($factory[1] ?? null) !== 'createConnection') {
                continue;
            }
            $definition->setFactory([new Reference($guardId), 'createConnection']);
            $guarded++;
        }
        if ($guarded === 0) {
            throw new LogicException('The enabled Doctrine integration requires a DoctrineBundle connection factory definition.');
        }
        $container->setDefinition($guardId, new Definition(IdentifierConnectionFactory::class, [new Reference($calledId), $typesArgument]));
    }

    private function guardConnectionProviders(#[\SensitiveParameter] ContainerBuilder $container): void
    {
        $connections = $container->hasParameter('doctrine.connections') ? $container->getParameter('doctrine.connections') : [];
        foreach ($container->getDefinitions() as $id => $config) {
            $setters = [];
            foreach ($config->getMethodCalls() as $call) {
                if (is_array($call) && is_string($call[0] ?? null) && strcasecmp($call[0], 'setTypeProvider') === 0) {
                    $setters[] = is_array($call[1] ?? null) ? ($call[1][0] ?? null) : null;
                }
            }
            if ($setters === [] || ! is_a($config->getClass() ?? '', Configuration::class, true)) {
                continue;
            }

            $connection = substr($id, 0, -strlen('.configuration'));
            $providerId = $connection.'.type_provider';
            $argument = $setters[0];
            if ($id !== $connection.'.configuration' || ! is_array($connections) || ! in_array($connection, $connections, true)
                || count($setters) !== 1 || ! $argument instanceof Reference || (string) $argument !== $providerId
                || ! $container->hasDefinition($providerId)) {
                throw new LogicException('The enabled Doctrine integration does not support custom per-connection DBAL type providers.');
            }

            $provider = $container->getDefinition($providerId);
            $locator = $provider->getArguments()[0] ?? null;
            if ($provider->getClass() !== 'Doctrine\Bundle\DoctrineBundle\Dbal\TypeProviderGlobalFallback' || $provider->getFactory() !== null || ! $locator instanceof Reference) {
                throw new LogicException('The enabled Doctrine integration requires the standard DoctrineBundle connection type provider.');
            }
            // Validate every effective instance before the connection factory can modify the global registry.
            $guard = new Definition(GuardedTypeProvider::class, [$locator]);
            $guard->addMethodCall('getProvidedServices');
            $provider->setArgument(0, $guard);
        }
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/** @internal Optional validation, form, Serializer and Doctrine feature configuration. */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('stdnum');
        $this->configureRoot($tree->getRootNode());

        return $tree;
    }

    private function configureRoot(NodeDefinition $root): void
    {
        if (! $root instanceof ArrayNodeDefinition) {
            throw new \LogicException('The stdnum configuration root must be an array.');
        }
        $root->info('Use literal values. They are read while the container is compiled, before parameters are resolved.');
        // Symfony 6.4's end() exposes its broad parent interface. Retain the
        // concrete builders rather than relying on newer fluent return types.
        $children = $root->children();
        $children->booleanNode('validation')->defaultTrue()
            ->info('Registers the validators of Identifier and CnpConstraint. Requires symfony/validator.');
        $children->enumNode('forms')->values(['auto', true, false])->defaultValue('auto')
            ->info('Registers IdentifierType. "auto" does so when symfony/form is installed, true requires it.');
        $serializer = $children->arrayNode('serializer')->addDefaultsIfNotSet()->children();
        $serializer->booleanNode('enabled')->defaultFalse()
            ->info('Registers IdentifierNormalizer. Requires symfony/serializer.');
        $serializer->enumNode('representation')->values(['masked', 'canonical'])->defaultValue('canonical')
            ->info('Default output of IdentifierNormalizer. Masked text cannot be read back.');
        $doctrine = $children->arrayNode('doctrine')->addDefaultsIfNotSet()->children();
        $doctrine->booleanNode('enabled')->defaultFalse()
            ->info('Registers the DBAL types of the package. Requires DoctrineBundle and doctrine/dbal.');
    }
}

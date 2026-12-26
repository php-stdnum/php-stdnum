<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\DependencyInjection;

use LogicException;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\RO\Cnp\Symfony\CnpConstraintValidator;
use Stdnum\Symfony\Form\Type\IdentifierType;
use Stdnum\Symfony\Serializer\IdentifierNormalizer;
use Stdnum\Symfony\Validator\IdentifierCodecFactory;
use Stdnum\Symfony\Validator\IdentifierValidator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Validator\Constraint;

/** @internal Container definitions of StdnumBundle. */
final class StdnumExtension extends Extension implements PrependExtensionInterface
{
    /** @param array<array<string, mixed>> $configs */
    public function load(#[\SensitiveParameter] array $configs, #[\SensitiveParameter] ContainerBuilder $container): void
    {
        $this->preflightSerializer($configs);
        $config = $this->processConfiguration(new Configuration(), $configs);
        $formsInstalled = $config['forms'] !== false && interface_exists(FormTypeInterface::class);
        if ($config['forms'] === true && ! $formsInstalled) {
            throw new LogicException('Install symfony/form before enabling stdnum.forms.');
        }
        if ($config['forms'] !== false && $formsInstalled && ! $container->has(IdentifierType::class)) {
            $container->register(IdentifierType::class)->setPublic(false)->addTag('form.type');
        }
        $serializer = $config['serializer'] ?? [];
        if (is_array($serializer) && ($serializer['enabled'] ?? false) === true) {
            // Do not load a class implementing optional interfaces while disabled.
            if (! interface_exists(NormalizerInterface::class)) {
                throw new LogicException('Install symfony/serializer before enabling stdnum.serializer.enabled.');
            }
            if (! $container->has(IdentifierNormalizer::class)) {
                $container->register(IdentifierNormalizer::class)
                    ->setArguments([
                        new Definition(IdentifierPresenter::class),
                        new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                        $serializer['representation'] ?? 'canonical',
                    ])
                    ->setPublic(false)
                    ->addTag('serializer.normalizer', ['priority' => 1000]);
            }
        }
        if ($this->doctrineEnabled($config)
            && (! $container->hasParameter('stdnum.doctrine.prepend_checked') || $container->getParameter('stdnum.doctrine.prepend_checked') !== true)
            && ! $container->hasExtension('doctrine')) {
            throw new LogicException('Install and enable DoctrineBundle before enabling stdnum.doctrine.');
        }
        if ($this->doctrineEnabled($config)) {
            $container->setParameter('stdnum.doctrine.enabled', true);
        }
        if (! $config['validation']) {
            return;
        }
        if (! class_exists(Constraint::class)) {
            throw new LogicException('Install symfony/validator before enabling stdnum.validation.');
        }

        if (! $container->has(IdentifierCodecFactory::class)) {
            $container->register(IdentifierCodecFactory::class)->setPublic(false);
        }
        if (! $container->has(IdentifierValidator::class)) {
            $container->register(IdentifierValidator::class)
                ->setArguments([
                    new Reference(IdentifierCodecFactory::class),
                    new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                ])
                ->setPublic(false)
                ->addTag('validator.constraint_validator');
        }
        if (! $container->has(CnpConstraintValidator::class)) {
            $container->register(CnpConstraintValidator::class)
                ->setPublic(false)
                ->addTag('validator.constraint_validator');
        }
    }

    public function prepend(#[\SensitiveParameter] ContainerBuilder $container): void
    {
        $configs = $container->getExtensionConfig($this->getAlias());
        $this->preflightSerializer($configs);
        $config = $this->processConfiguration(new Configuration(), $configs);
        if (! $this->doctrineEnabled($config)) {
            return;
        }
        if (! $container->hasExtension('doctrine') || ! class_exists(\Doctrine\DBAL\Types\Type::class)) {
            throw new LogicException('Install and enable DoctrineBundle and doctrine/dbal before enabling stdnum.doctrine.');
        }
        IdentifierTypeRegistry::assertCompatible();
        $types = IdentifierTypeRegistry::typeMap();
        foreach (array_filter($container->getExtensionConfig('doctrine'), 'is_array') as $doctrineConfig) {
            $dbal = $doctrineConfig['dbal'] ?? [];
            $configuredTypes = is_array($dbal) ? ($dbal['types'] ?? []) : [];
            if (! is_array($configuredTypes)) {
                continue; // DoctrineBundle reports malformed configuration itself.
            }
            foreach ($types as $name => $class) {
                if (! array_key_exists($name, $configuredTypes)) {
                    continue;
                }
                $configured = $configuredTypes[$name];
                $configuredClass = is_array($configured) ? ($configured['class'] ?? null) : $configured;
                if ($configuredClass !== $class) {
                    throw new LogicException('The Doctrine identifier type name '.$name.' is already configured for another class.');
                }
            }
        }
        $container->prependExtensionConfig('doctrine', ['dbal' => ['types' => $types]]);
        // Symfony loads extensions in temporary builders without an extension
        // registry. The shared parameter bag carries this lifecycle preflight.
        $container->setParameter('stdnum.doctrine.prepend_checked', true);
    }

    /** @param array<array-key, mixed> $config */
    private function doctrineEnabled(array $config): bool
    {
        $doctrine = $config['doctrine'] ?? null;

        return is_array($doctrine) && ($doctrine['enabled'] ?? false) === true;
    }

    /**
     * Symfony's enum-node diagnostics quote rejected values. Refuse malformed
     * serializer settings before Symfony can include their values in an error.
     * Existing validation/Form/Doctrine configuration keeps its native behavior.
     *
     * @param array<array-key, mixed> $configs
     */
    private function preflightSerializer(#[\SensitiveParameter] array $configs): void
    {
        foreach ($configs as $config) {
            if (! is_array($config) || ! array_key_exists('serializer', $config)) {
                continue;
            }
            $serializer = $config['serializer'];
            $invalid = ! is_array($serializer);
            if (is_array($serializer)) {
                foreach ($serializer as $key => $value) {
                    if (($key !== 'enabled' && $key !== 'representation')
                        || ($key === 'enabled' && ! is_bool($value))
                        || ($key === 'representation' && ! in_array($value, ['masked', 'canonical'], true))) {
                        $invalid = true;
                    }
                }
            }
            if ($invalid) {
                throw new InvalidConfigurationException('Invalid stdnum.serializer configuration; use the literal values enabled: true|false and representation: masked|canonical, which are read when the container is compiled.');
            }
        }
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Stdnum\Doctrine\IdentifierConversionException;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Doctrine\TypeGenerator;
use Stdnum\Doctrine\Types\Generated\RoVatType;
use Stdnum\RO\Cnp\Symfony\CnpConstraintValidator;
use Stdnum\Symfony\DependencyInjection\Configuration;
use Stdnum\Symfony\DependencyInjection\StdnumExtension;
use Stdnum\Symfony\Doctrine\IdentifierConnectionFactory;
use Stdnum\Symfony\Form\Type\IdentifierType;
use Stdnum\Symfony\Serializer\IdentifierNormalizer;
use Stdnum\Symfony\Validator\IdentifierCodecFactory;
use Stdnum\Symfony\Validator\IdentifierValidator;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

it('uses the requested database column width and reports invalid storage types safely', function (): void {
    $platform = new PostgreSQLPlatform();
    $type = new RoVatType();
    expect($type->getSQLDeclaration(['length' => 17], $platform))->toBe('VARCHAR(17)')
        ->and(fn () => $type->convertToPHPValue(123, $platform))
        ->toThrow(IdentifierConversionException::class, 'Identifier conversion failed (ro.vat, from_database, invalid_type).');
})->skip(! class_exists(PostgreSQLPlatform::class), 'Optional Doctrine DBAL is absent.');

it('accepts DoctrineBundle class declarations and rejects an incompatible callback result', function (): void {
    $definitions = array_map(static fn (string $type): array => ['class' => $type], IdentifierTypeRegistry::typeMap());
    $factory = new class () {
        public function createConnection(): stdClass
        {
            return new stdClass();
        }
    };
    $guard = new IdentifierConnectionFactory($factory, $definitions);
    expect(fn () => $guard->createConnection())->toThrow(LogicException::class, 'The Doctrine connection factory returned an incompatible connection.');
    $definitions['application_alias'] = $definitions['stdnum_ro_vat'];
    expect(fn () => new IdentifierConnectionFactory($factory, $definitions))
        ->toThrow(LogicException::class, 'A Doctrine identifier type class is configured under another name.');
})->skip(! class_exists(PostgreSQLPlatform::class), 'Optional Doctrine DBAL is absent.');

it('refuses two identifiers which would overwrite the same generated Doctrine class', function (): void {
    $generator = new TypeGenerator();
    $first = ['id' => 'xx.one_two', 'class' => ArrayObject::class];
    foreach ([['id' => 'xx.onetwo', 'class' => ArrayIterator::class], ['id' => 'xx.other', 'class' => ArrayObject::class]] as $second) {
        expect(fn () => $generator->definitions([$first, $second]))
            ->toThrow(InvalidArgumentException::class, 'Generated Doctrine IDs, classes and names must be unique.');
    }
});

it('identifies a blocked generation directory before attempting to write artifacts', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'stdnum-generation-root-');
    $previous = set_error_handler(static function (int $level, string $message, string $source, int $line) use (&$previous): bool {
        if ($message === 'mkdir(): Not a directory') {
            return true;
        }

        return $previous !== null && $previous($level, $message, $source, $line) !== false;
    }, E_WARNING);
    try {
        expect(fn () => (new TypeGenerator())->write($file))
            ->toThrow(RuntimeException::class, 'Unable to create the generated Doctrine artifact directory.');
    } finally {
        restore_error_handler();
        unlink($file);
    }
});

it('publishes the opt-in integration defaults and preserves application service replacements', function (): void {
    $config = (new Processor())->processConfiguration(new Configuration(), [[]]);
    expect((new Processor())->processConfiguration(new Configuration(), [['forms' => 'auto', 'serializer' => ['representation' => 'canonical']]]))->toEqual($config);
    expect($config)->toEqual([
        'validation' => true,
        'forms' => 'auto',
        'serializer' => ['enabled' => false, 'representation' => 'canonical'],
        'doctrine' => ['enabled' => false],
    ]);
    $container = new ContainerBuilder();
    $extension = new StdnumExtension();
    $extension->load([['serializer' => ['enabled' => true]]], $container);
    foreach ([IdentifierType::class, IdentifierNormalizer::class, IdentifierCodecFactory::class, IdentifierValidator::class, CnpConstraintValidator::class] as $service) {
        expect($container->hasDefinition($service))->toBeTrue();
        expect($container->getDefinition($service)->isPublic())->toBeFalse();
    }
    expect($container->getDefinition(IdentifierNormalizer::class)->getArgument(2))->toBe('canonical')
        ->and(array_map(strval(...), $container->getDefinition(IdentifierValidator::class)->getArguments()))->toBe([IdentifierCodecFactory::class, 'translator']);
    $app = new ContainerBuilder();
    $replacements = [];
    foreach ([IdentifierType::class, IdentifierNormalizer::class, IdentifierCodecFactory::class, IdentifierValidator::class, CnpConstraintValidator::class] as $service) {
        $replacements[$service] = $app->register($service)->setPublic(true);
    }
    $extension->load([['forms' => true, 'serializer' => ['enabled' => true, 'representation' => 'canonical']]], $app);
    foreach ($replacements as $service => $definition) {
        expect($app->getDefinition($service))->toBe($definition);
    }
})->skip(! class_exists(ContainerBuilder::class) || ! interface_exists(\Symfony\Component\Form\FormTypeInterface::class) || ! interface_exists(\Symfony\Component\Serializer\Normalizer\NormalizerInterface::class) || ! class_exists(\Symfony\Component\Validator\Constraint::class), 'Optional Symfony components are absent.');

it('masks serialized identifiers when the bundle is configured to', function (): void {
    $vat = \Stdnum\RO\Vat::parse('11111110');
    foreach (['masked' => $vat->format(\Stdnum\RO\VatFormat::Masked), 'canonical' => $vat->value()] as $representation => $expected) {
        $container = new ContainerBuilder();
        (new StdnumExtension())->load([['serializer' => ['enabled' => true, 'representation' => $representation]]], $container);
        $container->getDefinition(IdentifierNormalizer::class)->setPublic(true);
        $container->compile();
        expect($container->get(IdentifierNormalizer::class)->normalize($vat))->toBe($expected);
    }
})->skip(! class_exists(ContainerBuilder::class) || ! interface_exists(\Symfony\Component\Serializer\Normalizer\NormalizerInterface::class), 'Optional Symfony components are absent.');

it('builds the validator without a translator', function (): void {
    $container = new ContainerBuilder();
    (new StdnumExtension())->load([], $container);
    $container->getDefinition(IdentifierValidator::class)->setPublic(true);
    $container->compile();

    expect($container->get(IdentifierValidator::class))->toBeInstanceOf(IdentifierValidator::class);
})->skip(! class_exists(ContainerBuilder::class) || ! class_exists(\Symfony\Component\Validator\Constraint::class), 'Optional Symfony components are absent.');

it('checks every merged serializer block without echoing application values', function (): void {
    $extension = new StdnumExtension();
    $container = new ContainerBuilder();
    $container->registerExtension($extension);
    $container->loadFromExtension('stdnum', ['serializer' => ['representation' => 'private-configuration-value']]);
    expect(fn () => $extension->prepend($container))
        ->toThrow(InvalidConfigurationException::class, 'Invalid stdnum.serializer configuration; use the literal values enabled: true|false and representation: masked|canonical, which are read when the container is compiled.');
    expect(fn () => $extension->load([['forms' => false], ['serializer' => ['representation' => 'private-configuration-value']]], new ContainerBuilder()))
        ->toThrow(InvalidConfigurationException::class, 'Invalid stdnum.serializer configuration; use the literal values enabled: true|false and representation: masked|canonical, which are read when the container is compiled.');
    foreach ([['enabled' => '%env(bool:STDNUM_SERIALIZER)%'], ['representation' => '%env(STDNUM_REPRESENTATION)%']] as $serializer) {
        expect(fn () => $extension->load([['serializer' => $serializer]], new ContainerBuilder()))
            ->toThrow(InvalidConfigurationException::class, 'Invalid stdnum.serializer configuration; use the literal values enabled: true|false and representation: masked|canonical, which are read when the container is compiled.');
    }
})->skip(! class_exists(ContainerBuilder::class), 'Optional Symfony DI is absent.');

it('requires the Doctrine extension or a successful prepend preflight before enabling integration', function (): void {
    $extension = new StdnumExtension();
    $container = new ContainerBuilder();
    $config = [['doctrine' => ['enabled' => true], 'forms' => false, 'validation' => false]];
    foreach ([false, 'yes'] as $flag) {
        $container->setParameter('stdnum.doctrine.prepend_checked', $flag);
        expect(fn () => $extension->load($config, $container))
            ->toThrow(LogicException::class, 'Install and enable DoctrineBundle before enabling stdnum.doctrine.');
    }
    $container->setParameter('stdnum.doctrine.prepend_checked', true);
    $extension->load($config, $container);
    expect($container->hasParameter('stdnum.doctrine.enabled'))->toBeTrue();
    expect($container->getParameter('stdnum.doctrine.enabled'))->toBeTrue();
})->skip(! class_exists(ContainerBuilder::class), 'Optional Symfony DI is absent.');

it('prepends compatible DBAL mappings and rejects conflicting application types', function (): void {
    $extension = new StdnumExtension();
    $container = new ContainerBuilder();
    $container->registerExtension($extension);
    $container->registerExtension(new class () extends \Symfony\Component\DependencyInjection\Extension\Extension {
        public function getAlias(): string
        {
            return 'doctrine';
        }

        public function load(array $configs, ContainerBuilder $container): void
        {
        }
    });
    $container->loadFromExtension('stdnum', ['doctrine' => ['enabled' => true]]);
    $types = IdentifierTypeRegistry::typeMap();
    $container->loadFromExtension('doctrine', ['dbal' => ['types' => ['stdnum_ro_vat' => ['class' => $types['stdnum_ro_vat']]]]]);
    $container->loadFromExtension('doctrine', ['dbal' => ['types' => 'upstream handles malformed types']]);
    $container->loadFromExtension('doctrine', ['dbal' => false]);
    $configs = $container->getExtensionConfig('doctrine');
    if (method_exists($container, 'setExtensionConfig')) {
        $configs[] = new stdClass();
        $container->setExtensionConfig('doctrine', $configs);
    }
    $extension->prepend($container);
    expect($container->getExtensionConfig('doctrine'))->toBe([['dbal' => ['types' => $types]], ...$configs])
        ->and($container->getParameter('stdnum.doctrine.prepend_checked'))->toBeTrue();
    $registry = \Doctrine\DBAL\Types\Type::getTypeRegistry();
    $original = $registry->get('string');
    try {
        $registry->override('string', new RoVatType());
        expect(fn () => $extension->prepend($container))
            ->toThrow(LogicException::class, 'A Doctrine identifier type class is already registered under another name.');
    } finally {
        $registry->override('string', $original);
    }
    $container->loadFromExtension('doctrine', ['dbal' => ['types' => ['stdnum_ro_vat' => ['class' => stdClass::class]]]]);
    expect(fn () => $extension->prepend($container))
        ->toThrow(LogicException::class, 'The Doctrine identifier type name stdnum_ro_vat is already configured for another class.');
})->skip(! class_exists(ContainerBuilder::class) || ! class_exists(PostgreSQLPlatform::class), 'Optional Symfony DI or Doctrine DBAL is absent.');

it('auto-registers the identifier form only when the component is available', function (): void {
    $extension = new StdnumExtension();
    $container = new ContainerBuilder();
    $extension->load([['validation' => false]], $container);
    $available = interface_exists(\Symfony\Component\Form\FormTypeInterface::class);
    expect($container->hasDefinition(IdentifierType::class))->toBe($available);
    if (! $available) {
        expect(fn () => $extension->load([['validation' => false, 'forms' => true]], $container))
            ->toThrow(LogicException::class, 'Install symfony/form before enabling stdnum.forms.');
    }
})->skip(! class_exists(ContainerBuilder::class), 'Optional Symfony DI is absent.');

it('describes every setting for the configuration reference', function (): void {
    $silent = [];
    $visit = static function (ArrayNode $node) use (&$visit, &$silent): void {
        foreach ($node->getChildren() as $setting) {
            if ($setting instanceof ArrayNode) {
                $visit($setting);
            } elseif (trim((string) $setting->getInfo()) === '') {
                $silent[] = $setting->getPath();
            }
        }
    };
    $visit((new Configuration())->getConfigTreeBuilder()->buildTree());

    expect($silent)->toBe([]);
})->skip(! class_exists(ContainerBuilder::class), 'Optional Symfony DI is absent.');

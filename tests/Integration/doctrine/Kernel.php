<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\DoctrineApplication;

use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\Type;
use Stdnum\Doctrine\Types\Generated\RoCnpType;
use Stdnum\Symfony\StdnumBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    private readonly string $cache;

    public function __construct(private readonly bool $lateTypeConfig = false, private readonly bool $deferConnections = false, private readonly bool $multipleContexts = false, private readonly bool $conflictingTag = false, private readonly bool $lateTypeProvider = false, private readonly bool $decoratedFactory = false, private readonly bool $singleType = false)
    {
        parent::__construct('test', true);
        $this->cache = (getenv('STDNUM_DOCTRINE_ENV') ?: sys_get_temp_dir()).'/var/kernel-'.bin2hex(random_bytes(8));
    }

    protected function build(ContainerBuilder $container): void
    {
        parent::build($container);
        // Only targeted late-registration tests defer Doctrine warmers, so their
        // compile -> first connection interval exists on both Bundle majors.
        if ($this->deferConnections) {
            $container->addCompilerPass(new class () implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    foreach (['doctrine.orm.proxy_cache_warmer', 'doctrine.orm.default_metadata_cache_warmer'] as $id) {
                        if ($container->hasDefinition($id)) {
                            $container->getDefinition($id)->clearTag('kernel.cache_warmer');
                        }
                    }
                }
            }, PassConfig::TYPE_BEFORE_OPTIMIZATION, -1500);
        }
        if ($this->lateTypeConfig) {
            $container->addCompilerPass(new class () implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    $types = $container->getParameter('doctrine.dbal.connection_factory.types');
                    $types['stdnum_ro_cnp'] = ['class' => \Doctrine\DBAL\Types\StringType::class];
                    $container->setParameter('doctrine.dbal.connection_factory.types', $types);
                }
            }, PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
        }
        if ($this->lateTypeProvider) {
            // After the guard inspected the container: give the default connection another provider.
            $container->addCompilerPass(new class () implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    $container->register('stdnum.test.late_type_provider', \Doctrine\DBAL\Types\TypeRegistry::class)
                        ->setArguments([['stdnum_ro_cnp' => new Definition(StringType::class)]]);
                    $container->getDefinition('doctrine.dbal.default_connection.configuration')
                        ->addMethodCall('setTypeProvider', [new Reference('stdnum.test.late_type_provider')]);
                }
            }, PassConfig::TYPE_BEFORE_REMOVING);
        }
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new StdnumBundle();
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $multipleContexts = $this->multipleContexts;
        $conflictingTag = $this->conflictingTag;
        $decoratedFactory = $this->decoratedFactory;
        $singleType = $this->singleType;
        $loader->load(static function (ContainerBuilder $container) use ($multipleContexts, $conflictingTag, $decoratedFactory, $singleType): void {
            if ($decoratedFactory) {
                $container->register('stdnum.test.decorated_factory', DecoratedConnectionFactory::class)
                    ->setDecoratedService('doctrine.dbal.connection_factory')
                    ->setArguments([new Reference('.inner')]);
            }
            if (self::usesTypeLocator()) {
                $container->register('stdnum.test.tagged_type', StringType::class)
                    ->setShared(false)
                    ->addTag('doctrine.dbal.type', ['type_name' => $conflictingTag ? 'stdnum_ro_cnp' : 'application.tagged_type']);
            }
            $container->loadFromExtension('framework', ['secret' => 'stdnum-doctrine-application-test', 'test' => true]);
            $container->loadFromExtension('stdnum', ['validation' => false, 'forms' => false, 'doctrine' => ['enabled' => ! $singleType]]);
            $connection = ['driver' => 'pdo_sqlite', 'memory' => true];
            if ($singleType) {
                $connection['types'] = [RoCnpType::TYPE_NAME => RoCnpType::class];
            }
            $mapping = ['mappings' => ['stdnum_fixture' => ['type' => 'attribute', 'dir' => __DIR__.'/entities', 'prefix' => __NAMESPACE__, 'is_bundle' => false]]];
            $configuration = ['dbal' => $connection, 'orm' => $mapping];
            if ($multipleContexts) {
                $configuration = [
                    'dbal' => ['connections' => ['default' => $connection, 'second' => $connection]],
                    'orm' => ['entity_managers' => ['default' => ['connection' => 'default', ...$mapping], 'second' => ['connection' => 'second', ...$mapping]]],
                ];
                $container->setAlias('stdnum.test.second_em', 'doctrine.orm.second_entity_manager')->setPublic(true);
            }
            if (PHP_VERSION_ID >= 80400) {
                $configuration['orm']['enable_native_lazy_objects'] = true;
            }
            $container->loadFromExtension('doctrine', $configuration);
            $container->setAlias('stdnum.test.em', 'doctrine.orm.default_entity_manager')->setPublic(true);
            $container->setAlias('stdnum.test.connection', 'doctrine.dbal.default_connection')->setPublic(true);
        });
    }

    public static function taggedType(Connection $connection): Type
    {
        $config = $connection->getConfiguration();

        return method_exists($config, 'getTypeProvider')
            ? $config->getTypeProvider()->get('application.tagged_type')
            : Type::getType('application.tagged_type');
    }

    public static function usesTypeLocator(): bool
    {
        return version_compare(InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '', '3.4.2', '>=');
    }

    public function getCacheDir(): string
    {
        return $this->cache;
    }

    public function getLogDir(): string
    {
        return $this->cache.'/log';
    }

    protected function getContainerClass(): string
    {
        return 'StdnumDoctrine'.md5($this->cache).'Container';
    }
}

/** An application service around DoctrineBundle's connection factory. */
final class DecoratedConnectionFactory
{
    public static int $calls = 0;

    public function __construct(private readonly object $inner)
    {
    }

    public function createConnection(#[\SensitiveParameter] mixed ...$arguments): Connection
    {
        self::$calls++;

        return $this->inner->createConnection(...$arguments);
    }
}

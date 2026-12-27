<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\SymfonyApplication;

use Stdnum\Symfony\Serializer\IdentifierNormalizer;
use Stdnum\Symfony\Validator\IdentifierValidator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class InstallationKernel extends BaseKernel
{
    /**
     * @param array<string, mixed> $stdnum
     * @param array<string, mixed> $framework
     */
    public function __construct(
        private readonly array $stdnum = [],
        private readonly array $framework = [],
        private readonly bool $applicationNormalizer = false,
        private readonly bool $applicationValidator = false,
    ) {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        // This is the real, manual application activation contract. Composer's
        // library package metadata does not add the package's bundle here.
        $bundles = require __DIR__.'/config/bundles.php';
        foreach ($bundles as $class => $environments) {
            if ($environments[$this->environment] ?? $environments['all'] ?? false) {
                yield new $class();
            }
        }
    }

    public function getProjectDir(): string
    {
        return $this->getCacheDir();
    }

    public function getCacheDir(): string
    {
        $environment = getenv('STDNUM_SYMFONY_ENV') ?: sys_get_temp_dir();

        return $environment.'/var/installation/'.PHP_VERSION_ID.'/'.getmypid().'/'.$this->configurationId();
    }

    public function getLogDir(): string
    {
        return $this->getCacheDir().'/logs';
    }

    protected function getContainerClass(): string
    {
        return parent::getContainerClass().'_'.$this->configurationId();
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new class () implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach (['validator.constraint_validator', 'form.type', 'serializer.normalizer'] as $tag) {
                    $container->setParameter('stdnum_installation.'.$tag, $container->findTaggedServiceIds($tag));
                }
            }
        });
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $stdnum = $this->stdnum;
        $framework = $this->framework;
        $applicationNormalizer = $this->applicationNormalizer;
        $applicationValidator = $this->applicationValidator;
        $loader->load(static function (ContainerBuilder $container) use ($stdnum, $framework, $applicationNormalizer, $applicationValidator): void {
            $framework = array_replace_recursive([
                'secret' => 'disposable-installation-fixture',
                'http_method_override' => false,
                // Application Validator services can stay enabled while package
                // validation is disabled independently of Form/Serializer.
                'validation' => ['enabled' => class_exists(\Symfony\Component\Validator\Constraint::class)],
                'translator' => ['enabled' => false],
                'form' => ['enabled' => false],
                'serializer' => ['enabled' => false],
            ], $framework);
            $container->loadFromExtension('framework', $framework);
            if ($container->hasExtension('stdnum')) {
                $container->loadFromExtension('stdnum', $stdnum);
            }
            foreach (['validator' => 'validation', 'form.factory' => 'form', 'serializer' => 'serializer', 'translator' => 'translator'] as $service => $feature) {
                if ($framework[$feature]['enabled']) {
                    $container->setAlias('stdnum_installation.'.$service, $service)->setPublic(true);
                }
            }
            if ($applicationNormalizer) {
                $container->register(PriorityNormalizer::class)->addTag('serializer.normalizer', ['priority' => 2000]);
            }
            if ($applicationValidator) {
                $container->register(ApplicationTranslator::class);
                $container->register(IdentifierValidator::class)
                    ->setArguments([null, new Reference(ApplicationTranslator::class)])
                    ->addTag('validator.constraint_validator');
            }
            $container->setParameter('stdnum_installation.normalizer_id', IdentifierNormalizer::class);
        });
    }

    private function configurationId(): string
    {
        return hash('sha256', serialize([$this->stdnum, $this->framework, file_get_contents(__DIR__.'/config/bundles.php'), $this->applicationNormalizer, $this->applicationValidator]));
    }
}

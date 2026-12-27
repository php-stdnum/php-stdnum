<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\SymfonyApplication;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Symfony\CnpConstraintValidator;
use Stdnum\RO\Cnp\Symfony\StdnumRoCnpBundle;
use Stdnum\Symfony\Form\Type\IdentifierType;
use Stdnum\Symfony\Serializer\IdentifierNormalizer;
use Stdnum\Symfony\StdnumBundle;
use Stdnum\Symfony\Validator\Identifier;
use Stdnum\Symfony\Validator\IdentifierValidator;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class InstallationSuite extends TestCase
{
    private function validationConfiguration(): array
    {
        return ['validation' => class_exists(\Symfony\Component\Validator\Constraint::class), 'forms' => false];
    }

    private function frameworkValidation(): array
    {
        return ['validation' => ['enabled' => class_exists(\Symfony\Component\Validator\Constraint::class)]];
    }

    public function testManualBundlesPhpActivatesGenericBundleAndWarmsRealCache(): void
    {
        $kernel = new InstallationKernel($this->validationConfiguration(), $this->frameworkValidation());
        try {
            $kernel->boot();
            self::assertArrayHasKey('StdnumBundle', $kernel->getBundles());
            self::assertArrayNotHasKey('StdnumRoCnpBundle', $kernel->getBundles());
            $tags = $kernel->getContainer()->getParameter('stdnum_installation.validator.constraint_validator');
            self::assertSame(class_exists(\Symfony\Component\Validator\Constraint::class) ? 1 : 0, count($tags[IdentifierValidator::class] ?? []));
            $application = new Application($kernel);
            $application->setAutoExit(false);
            $output = new BufferedOutput();
            self::assertSame(0, $application->run(new ArrayInput(['command' => 'cache:warmup']), $output), $output->fetch());
            self::assertDirectoryExists($kernel->getCacheDir());
        } finally {
            $kernel->shutdown();
        }
    }

    public static function bundleOrders(): iterable
    {
        yield 'legacy only' => [[StdnumRoCnpBundle::class]];
        yield 'legacy then generic' => [[StdnumRoCnpBundle::class, StdnumBundle::class]];
        yield 'generic then legacy' => [[StdnumBundle::class, StdnumRoCnpBundle::class]];
    }

    #[DataProvider('bundleOrders')]
    public function testRealManualBundleFilesPreserveLegacyCoexistence(array $classes): void
    {
        // The old CNP bundle intentionally needs the Validator component.
        if (! class_exists(\Symfony\Component\Validator\Constraint::class)) {
            self::assertSame('0', getenv('STDNUM_SYMFONY_VALIDATOR'));
            self::assertFalse(class_exists(CnpConstraintValidator::class, false));

            return;
        }
        $base = getenv('STDNUM_SYMFONY_ENV') ?: __DIR__;
        $file = $base.'/var/bundles-'.getmypid().'-'.hash('sha256', serialize($classes)).'.php';
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        $bundles = [FrameworkBundle::class => ['all' => true]];
        foreach ($classes as $class) {
            $bundles[$class] = ['all' => true];
        }
        file_put_contents($file, '<?php return '.var_export($bundles, true).';');
        $kernel = new InstallationKernel($this->validationConfiguration(), $this->frameworkValidation(), $file);
        try {
            $kernel->boot();
            $tags = $kernel->getContainer()->getParameter('stdnum_installation.validator.constraint_validator');
            self::assertCount(1, $tags[CnpConstraintValidator::class]);
            self::assertSame(in_array(StdnumBundle::class, $classes, true) ? 1 : 0, count($tags[IdentifierValidator::class] ?? []));
            self::assertSame($classes, array_values(array_filter(array_map(static fn ($bundle): string => $bundle::class, $kernel->getBundles()), static fn (string $class): bool => $class === StdnumBundle::class || $class === StdnumRoCnpBundle::class)));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testValidationOnlyConfigurationDisablesOtherInstalledServices(): void
    {
        $kernel = new InstallationKernel($this->validationConfiguration(), $this->frameworkValidation());
        try {
            $kernel->boot();
            $container = $kernel->getContainer();
            self::assertArrayNotHasKey(IdentifierType::class, $container->getParameter('stdnum_installation.form.type'));
            self::assertArrayNotHasKey(IdentifierNormalizer::class, $container->getParameter('stdnum_installation.serializer.normalizer'));
            self::assertFalse($container->hasParameter('stdnum.doctrine.enabled'));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testFormsEnableIndependentlyOfPackageValidation(): void
    {
        $installed = interface_exists(\Symfony\Component\Form\FormTypeInterface::class);
        $kernel = new InstallationKernel(['validation' => false, 'forms' => true], ['form' => ['enabled' => $installed]]);
        try {
            if (! $installed) {
                $this->expectException(LogicException::class);
                $this->expectExceptionMessage('Install symfony/form before enabling stdnum.forms.');
                $kernel->boot();

                return;
            }
            $kernel->boot();
            $container = $kernel->getContainer();
            self::assertArrayNotHasKey(IdentifierValidator::class, $container->getParameter('stdnum_installation.validator.constraint_validator'));
            self::assertCount(1, $container->getParameter('stdnum_installation.form.type')[IdentifierType::class]);
            $form = $container->get('stdnum_installation.form.factory')->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat']);
            $form->submit('11111110');
            self::assertSame(\Stdnum\RO\Vat::class, $form->getData()::class);
            self::assertSame('11111110', $form->getData()->compact());
        } finally {
            $kernel->shutdown();
        }
    }

    public function testSerializerEnablesIndependentlyAndCoversEveryRegisteredClass(): void
    {
        $installed = interface_exists(\Symfony\Component\Serializer\Normalizer\NormalizerInterface::class);
        $kernel = new InstallationKernel(['validation' => false, 'forms' => false, 'serializer' => ['enabled' => true]], ['serializer' => ['enabled' => $installed]]);
        try {
            if (! $installed) {
                $this->expectException(LogicException::class);
                $this->expectExceptionMessage('Install symfony/serializer before enabling stdnum.serializer.enabled.');
                $kernel->boot();

                return;
            }
            $kernel->boot();
            $container = $kernel->getContainer();
            self::assertArrayNotHasKey(IdentifierValidator::class, $container->getParameter('stdnum_installation.validator.constraint_validator'));
            self::assertSame([['priority' => 1000]], $container->getParameter('stdnum_installation.serializer.normalizer')[IdentifierNormalizer::class]);
            $serializer = $container->get('stdnum_installation.serializer');
            $classes = [];
            foreach (IdentifierSamples::all() as $class => $sample) {
                $object = (new IdentifierCodec($class, now: IdentifierSamples::now()))->parse($sample['valid']);
                self::assertNotSame(json_encode($sample['canonical']), $serializer->serialize($object, 'json', ['stdnum_representation' => 'masked']));
                self::assertSame(json_encode($sample['canonical']), $serializer->serialize($object, 'json'));
                $classes[] = $class;
            }
            self::assertSame(array_column(Registry::all(), 'class'), $classes);
        } finally {
            $kernel->shutdown();
        }
    }

    public function testMissingComponentsFailDuringActualKernelCompilation(): void
    {
        $cases = [['config' => ['validation' => false, 'forms' => false, 'doctrine' => ['enabled' => true]], 'message' => 'DoctrineBundle']];
        if (! class_exists(\Symfony\Component\Validator\Constraint::class)) {
            $cases[] = ['config' => ['validation' => true, 'forms' => false], 'message' => 'symfony/validator'];
        }
        foreach ($cases as $case) {
            $kernel = new InstallationKernel($case['config']);
            try {
                $kernel->boot();
                self::fail('Explicitly enabled absent components must fail.');
            } catch (LogicException $exception) {
                self::assertStringContainsString($case['message'], $exception->getMessage());
                self::assertNull($exception->getPrevious());
            } finally {
                $kernel->shutdown();
            }
        }
    }

    public function testDisabledAdaptersAreAbsentAfterFreshRealKernelBoot(): void
    {
        $base = getenv('STDNUM_SYMFONY_ENV') ?: __DIR__;
        $program = <<<'PHP'
require $argv[1];
require $argv[2];
$attempts = [];
spl_autoload_register(static function (string $class) use (&$attempts): void {
    foreach (['Stdnum\\Symfony\\Form\\', 'Stdnum\\Symfony\\Serializer\\', 'Stdnum\\Doctrine\\Types\\'] as $prefix) {
        if (str_starts_with($class, $prefix)) { $attempts[] = $class; }
    }
}, true, true);
$kernel = new Stdnum\Tests\Integration\SymfonyApplication\InstallationKernel(['validation' => false, 'forms' => false, 'serializer' => ['enabled' => false], 'doctrine' => ['enabled' => false]]);
try {
    $kernel->boot();
    echo json_encode(['booted' => true, 'attempts' => $attempts], JSON_THROW_ON_ERROR), PHP_EOL;
} finally { $kernel->shutdown(); }
PHP;
        $process = proc_open([PHP_BINARY, '-r', $program, $base.'/vendor/autoload.php', __DIR__.'/InstallationKernel.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $diagnostics = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $diagnostics);
        self::assertSame(['booted' => true, 'attempts' => []], json_decode($output, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testManualApplicationUsesEveryIndependentSample(): void
    {
        self::assertSame(array_column(Registry::all(), 'class'), array_keys(IdentifierSamples::all()));
        $kernel = new InstallationKernel($this->validationConfiguration(), $this->frameworkValidation());
        try {
            $kernel->boot();
            $executed = [];
            foreach (IdentifierSamples::all() as $class => $sample) {
                if (class_exists(\Symfony\Component\Validator\Constraint::class)) {
                    $validator = $kernel->getContainer()->get('stdnum_installation.validator');
                    self::assertCount(0, $validator->validate($sample['normalized'], new Identifier(type: $class, now: IdentifierSamples::now())));
                    self::assertCount(1, $validator->validate($sample['invalid'], new Identifier(type: $class, now: IdentifierSamples::now())));
                } else {
                    self::assertSame($sample['canonical'], (new IdentifierCodec($class, now: IdentifierSamples::now()))->parse($sample['valid'])->compact());
                }
                $executed[] = $class;
            }
            self::assertSame(array_column(Registry::all(), 'class'), $executed);
        } finally {
            $kernel->shutdown();
        }
    }

    public function testApplicationNormalizerPriorityRemainsExplicit(): void
    {
        if (! interface_exists(\Symfony\Component\Serializer\Normalizer\NormalizerInterface::class)) {
            self::assertSame('0', getenv('STDNUM_SYMFONY_SERIALIZER'));

            return;
        }
        require_once __DIR__.'/PriorityNormalizer.php';
        $kernel = new InstallationKernel(['validation' => false, 'forms' => false, 'serializer' => ['enabled' => true]], ['serializer' => ['enabled' => true]], applicationNormalizer: true);
        try {
            $kernel->boot();
            $tags = $kernel->getContainer()->getParameter('stdnum_installation.serializer.normalizer');
            self::assertSame([['priority' => 2000]], $tags[PriorityNormalizer::class]);
            self::assertSame([['priority' => 1000]], $tags[IdentifierNormalizer::class]);
            $cnp = (new IdentifierCodec('ro.cnp', now: IdentifierSamples::now()))->parse(IdentifierSamples::all()[Cnp::class]['valid']);
            self::assertSame('"application-policy"', $kernel->getContainer()->get('stdnum_installation.serializer')->serialize($cnp, 'json'));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testInstalledSerializerDoesNotActivatePackageNormalizerByItself(): void
    {
        if (! interface_exists(\Symfony\Component\Serializer\Normalizer\NormalizerInterface::class)) {
            self::assertSame('0', getenv('STDNUM_SYMFONY_SERIALIZER'));

            return;
        }
        $kernel = new InstallationKernel(['validation' => false, 'forms' => false], ['serializer' => ['enabled' => true]]);
        try {
            $kernel->boot();
            self::assertArrayNotHasKey(IdentifierNormalizer::class, $kernel->getContainer()->getParameter('stdnum_installation.serializer.normalizer'));
            $cnp = (new IdentifierCodec('ro.cnp', now: IdentifierSamples::now()))->parse(IdentifierSamples::all()[Cnp::class]['valid']);
            self::assertSame(json_encode($cnp->compact()), $kernel->getContainer()->get('stdnum_installation.serializer')->serialize($cnp, 'json'));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testCanonicalBundleDefaultAndPerOperationMaskSelection(): void
    {
        if (! interface_exists(\Symfony\Component\Serializer\Normalizer\NormalizerInterface::class)) {
            self::assertSame('0', getenv('STDNUM_SYMFONY_SERIALIZER'));

            return;
        }
        $kernel = new InstallationKernel(['validation' => false, 'forms' => false, 'serializer' => ['enabled' => true, 'representation' => 'canonical']], ['serializer' => ['enabled' => true]]);
        try {
            $kernel->boot();
            $serializer = $kernel->getContainer()->get('stdnum_installation.serializer');
            $cnp = (new IdentifierCodec('ro.cnp', now: IdentifierSamples::now()))->parse(IdentifierSamples::all()[Cnp::class]['valid']);
            self::assertSame(json_encode($cnp->compact()), $serializer->serialize($cnp, 'json'));
            self::assertSame(json_encode($cnp->format(\Stdnum\RO\Cnp\Enum\CnpFormat::Masked)), $serializer->serialize($cnp, 'json', ['stdnum_representation' => 'masked']));
        } finally {
            $kernel->shutdown();
        }
    }
}

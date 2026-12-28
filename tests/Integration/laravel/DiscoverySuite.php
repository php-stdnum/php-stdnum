<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\RegisterFacades;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Factory;
use Illuminate\Validation\ValidationServiceProvider;
use PHPUnit\Framework\TestCase;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Laravel\StdnumServiceProvider;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

final class DiscoverySuite extends TestCase
{
    public function testAllLaravelSurfaceDatasetsEqualTheRegistryAndSamples(): void
    {
        foreach (['ApplicationSuite', 'EloquentSuite', 'ResourceSuite'] as $suite) {
            require_once __DIR__.'/'.$suite.'.php';
        }
        $expected = [];
        foreach (Registry::all() as $entry) {
            $expected[$entry['id']] = $entry['class'];
        }
        ksort($expected);
        $samples = IdentifierSamples::all();
        foreach ([ApplicationSuite::class, EloquentSuite::class, ResourceSuite::class] as $surface) {
            $rows = $surface::identifiers();
            $actual = [];
            foreach ($rows as [$class, $sample]) {
                self::assertSame($samples[$class], $sample);
                $id = Registry::idFor($class);
                self::assertArrayNotHasKey($id, $actual);
                self::assertSame($class, Registry::resolve($id)['class']);
                $actual[$id] = $class;
            }
            ksort($actual);
            self::assertSame($expected, $actual);
        }
    }

    public function testManualActivationUsesTheApplicationProviderFile(): void
    {
        $app = identifierTestApp(optOut: true, manual: true);
        try {
            $file = $app->basePath('bootstrap/providers.php');
            self::assertFileExists($file, 'Manual installation must execute the documented application provider list.');
            self::assertSame([StdnumServiceProvider::class], require $file);
            self::assertNotNull($app->getProvider(StdnumServiceProvider::class));
            $app->setLocale('ro');
            self::assertSame('identificator', $app['translator']->get('stdnum::validation.resource_label'));
            $factory = $app->make('validator');
            self::assertSame('Valoarea din câmpul id este prea lungă pentru a fi verificată.', $factory->make(['id' => str_repeat('x', 129)], ['id' => 'stdnum:ro.cnp'])->errors()->first());
            self::assertTrue($factory->make(['id' => IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid']], ['id' => 'stdnum:ro.cnp'])->passes());
        } finally {
            removeIdentifierTestApp($app, $this);
        }
    }

    public function testDiscoveryReadsTheInstalledComposerPackageMetadata(): void
    {
        $vendor = getenv('STDNUM_APP_VENDOR');
        self::assertIsString($vendor);
        $installed = json_decode(file_get_contents($vendor.'/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR)['packages'];
        $package = array_values(array_filter($installed, static fn (array $package): bool => $package['name'] === 'php-stdnum/php-stdnum'));
        self::assertCount(1, $package);
        self::assertSame([StdnumServiceProvider::class], $package[0]['extra']['laravel']['providers']);
        $app = identifierTestApp();
        try {
            $providers = array_filter($app->make(PackageManifest::class)->providers(), static fn (string $provider): bool => str_starts_with($provider, 'Stdnum\\'));
            self::assertSame([StdnumServiceProvider::class], array_values($providers));
            self::assertCount(1, $app->getProviders(StdnumServiceProvider::class));
            self::assertFileExists($app->basePath('bootstrap/cache/packages.php'));
            self::assertSame(200, submitIdentifierRequest($app, ['identifier' => IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid']])->getStatusCode());
        } finally {
            removeIdentifierTestApp($app, $this);
        }
    }

    public function testThePackageDiscoverCommandRebuildsTheInstalledManifest(): void
    {
        $app = identifierTestApp();
        try {
            $manifest = $app->basePath('bootstrap/cache/packages.php');
            self::assertFileExists($manifest);
            // A cached manifest can name a provider that the installed release does not have.
            file_put_contents($manifest, '<?php return '.var_export(['php-stdnum/php-stdnum' => ['providers' => ['Stdnum\RO\Cnp\Laravel\CnpServiceProvider', StdnumServiceProvider::class]]], true).';');
            $console = $app->make(\Illuminate\Contracts\Console\Kernel::class);
            self::assertSame(0, $console->call('package:discover'));
            $packages = require $manifest;
            self::assertArrayHasKey('php-stdnum/php-stdnum', $packages);
            self::assertSame([StdnumServiceProvider::class], $packages['php-stdnum/php-stdnum']['providers']);
            $rebuilt = new Application($app->basePath());
            $rebuilt->bootstrapWith([LoadConfiguration::class, RegisterFacades::class, RegisterProviders::class, BootProviders::class]);
            self::assertSame(['stdnum'], self::ruleNames($rebuilt));
        } finally {
            removeIdentifierTestApp($app, $this);
        }
    }

    public function testOptOutLeavesDirectRulesUsableWithoutRegisteringTheProvider(): void
    {
        $app = identifierTestApp(optOut: true);
        try {
            self::assertNotContains(StdnumServiceProvider::class, $app->make(PackageManifest::class)->providers());
            $factory = $app->make('validator');
            self::assertSame(Factory::class, $factory::class, 'The package never installs a replacement Validator factory.');
            self::assertSame([], self::ruleNames($app));
            self::assertTrue($factory->make(['id' => IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid']], ['id' => [IdentifierRule::for('ro.cnp')]])->passes());
            self::assertSame('data', JsonResource::$wrap);
        } finally {
            removeIdentifierTestApp($app, $this);
        }
    }

    public function testAnApplicationWithoutTheValidationProviderBoots(): void
    {
        $app = identifierTestApp(omit: [ValidationServiceProvider::class]);
        try {
            self::assertFalse($app->bound('validator'));
            self::assertCount(1, $app->getProviders(StdnumServiceProvider::class));
            self::assertSame('identifier', $app['translator']->get('stdnum::validation.resource_label'));
        } finally {
            removeIdentifierTestApp($app, $this);
        }
    }

    public function testAnApplicationRuleNamedCnpBelongsToTheApplicationInEveryBootOrder(): void
    {
        foreach ([
            // Laravel boots discovered packages before the providers the application lists.
            'discovery' => [false, [ApplicationCnpProvider::class]],
            'discovery and a redundant manual list' => [false, [ApplicationCnpProvider::class, StdnumServiceProvider::class]],
            'manual, application last' => [true, [StdnumServiceProvider::class, ApplicationCnpProvider::class]],
            'manual, application first' => [true, [ApplicationCnpProvider::class, StdnumServiceProvider::class]],
        ] as $case => [$optOut, $providers]) {
            $app = identifierTestApp(optOut: $optOut, manual: true, providers: $providers);
            try {
                $errors = static fn (string $value, array $messages = []): array => $app->make('validator')
                    ->make(['id' => $value], ['id' => ['stdnum:ro.cnp', 'cnp:185']], $messages)->errors()->all();
                self::assertSame([], $errors(IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid']), $case);
                self::assertSame(['The id must start with 185.'], $errors('5080615121007'), $case);
                self::assertSame(['The id has an invalid format.', 'App id: 185'], $errors('?', ['id.cnp' => 'App :attribute: :prefix']), $case);
            } finally {
                removeIdentifierTestApp($app, $this);
            }
        }
    }

    public function testDiscoveryAndManualCoexistenceDoNotDuplicateOrReplaceRegistrations(): void
    {
        $app = identifierTestApp(manual: true);
        try {
            $factory = $app->make('validator');
            self::assertSame(Factory::class, $factory::class);
            $extensions = new ReflectionProperty($factory, 'extensions');
            $replacers = new ReflectionProperty($factory, 'replacers');
            $before = [$extensions->getValue($factory), $replacers->getValue($factory)];
            self::assertCount(1, $app->getProviders(StdnumServiceProvider::class));
            $app->register(StdnumServiceProvider::class);
            self::assertSame($before, [$extensions->getValue($factory), $replacers->getValue($factory)]);
            self::assertSame([['stdnum'], ['stdnum']], array_map(array_keys(...), $before));
            self::assertSame('data', JsonResource::$wrap);
            self::assertTrue($factory->make(['id' => IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid']], ['id' => 'stdnum:ro.cnp'])->passes());
        } finally {
            removeIdentifierTestApp($app, $this);
        }
    }

    /** @return list<string> the names of the rules that providers added to the validator */
    private static function ruleNames(Application $app): array
    {
        return array_keys($app->make('validator')->make([], [])->extensions);
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Symfony\Component\HttpFoundation\Response;

final class DeprecatedFixtureProvider extends ServiceProvider
{
    public function boot(): void
    {
        trigger_error('Raised while booting.', E_USER_DEPRECATED);
    }
}

final class IdentifierFixtureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $type = $this->container->make('identifier.fixture.type');
        $mode = $this->container->make('identifier.fixture.mode');

        return ['identifier' => [$this->container->make('identifier.fixture.presence'), $mode === 'object'
            ? IdentifierRule::for($type, now: IdentifierSamples::now()) : 'stdnum:'.$type]];
    }
}

/** An application rule named cnp, with its own parameter, placeholder and message. */
final class ApplicationCnpProvider extends ServiceProvider
{
    public function boot(): void
    {
        Validator::extend('cnp', static fn (string $attribute, mixed $value, array $parameters): bool => str_starts_with($value, $parameters[0]), 'The :attribute must start with :prefix.');
        Validator::replacer('cnp', static fn (string $message, string $attribute, string $rule, array $parameters): string => str_replace(':prefix', $parameters[0], $message));
    }
}

function identifierTestApp(string $type = 'ro.cnp', string $mode = 'declarative', string $presence = 'required', bool $optOut = false, bool $manual = false, ?array $providers = null, ?string $languageRoot = null, array $omit = []): Application
{
    Facade::clearResolvedInstances();
    \Illuminate\Foundation\Bootstrap\RegisterProviders::flushState();
    $base = sys_get_temp_dir().'/stdnum-laravel-validation-'.getmypid().'-'.bin2hex(random_bytes(6));
    foreach (['bootstrap/cache', 'config', 'storage/framework', 'storage/logs'] as $path) {
        mkdir($base.'/'.$path, 0o700, true);
    }
    file_put_contents($base.'/composer.json', json_encode(['extra' => ['laravel' => ['dont-discover' => $optOut ? ['php-stdnum/php-stdnum'] : []]]], JSON_THROW_ON_ERROR));
    file_put_contents($base.'/config/app.php', "<?php return ['env'=>'testing','debug'=>false,'key'=>'stdnum-integration-test-key-00000','cipher'=>'AES-256-CBC','locale'=>'en','fallback_locale'=>'en'"
        .($omit === [] ? '' : ",'providers'=>".var_export(ServiceProvider::defaultProviders()->except($omit)->toArray(), true)).'];');
    if ($manual) {
        $providers ??= [\Stdnum\Laravel\StdnumServiceProvider::class];
        file_put_contents($base.'/bootstrap/providers.php', '<?php return '.var_export($providers, true).';');
    }
    $app = Application::configure(basePath: $base)->withRouting(using: function (): void {
        Route::post('/identifier', function (IdentifierFixtureRequest $request): array {
            return ['valid' => true];
        });
    })->withMiddleware()->withExceptions()->create();
    if ($languageRoot !== null) {
        $app->useLangPath($base.'/'.$languageRoot);
    }
    symlink(getenv('STDNUM_APP_VENDOR') ?: __DIR__.'/vendor', $base.'/vendor');
    $app->instance('identifier.fixture.type', $type);
    $app->instance('identifier.fixture.mode', $mode);
    $app->instance('identifier.fixture.presence', $presence);
    $phpunit = currentErrorHandler();
    // Laravel discards deprecations while it runs tests. Give them to PHPUnit, whose handler it replaces.
    $app->afterBootstrapping(HandleExceptions::class, static function () use ($phpunit): void {
        $laravel = currentErrorHandler();
        set_error_handler(static function (int $level, string $message, string $file, int $line) use ($phpunit, $laravel): mixed {
            $handler = in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true) ? $phpunit : $laravel;

            return $handler === null ? false : $handler($level, $message, $file, $line);
        });
    });
    $app->make(Kernel::class)->bootstrap();

    return $app;
}

function currentErrorHandler(): ?callable
{
    $handler = set_error_handler(null);
    restore_error_handler();

    return $handler;
}

function submitIdentifierRequest(Application $app, array $data): Response
{
    $request = \Illuminate\Http\Request::create('/identifier', 'POST', $data, server: ['HTTP_ACCEPT' => 'application/json']);
    $kernel = $app->make(Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
}

function removeIdentifierTestApp(Application $app, \PHPUnit\Framework\TestCase $test): void
{
    $base = $app->basePath();
    HandleExceptions::flushState($test);
    \Illuminate\Foundation\Bootstrap\RegisterProviders::flushState();
    $app->flush();
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication(null);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() && ! $file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($base);
}

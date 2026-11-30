<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\SymfonyApplication;

use PHPUnit\Framework\TestCase;

final class OptionalLoadingTest extends TestCase
{
    public function testExplicitlyDisabledFeaturesDoNotProbeOrLoadOptionalComponents(): void
    {
        $environment = getenv('STDNUM_SYMFONY_ENV') ?: dirname(__DIR__, 3);
        $program = <<<'PHP'
require $argv[1];
$attempts = [];
spl_autoload_register(static function (string $class) use (&$attempts): void {
    foreach (['Symfony\\Component\\Form\\', 'Symfony\\Component\\Serializer\\', 'Doctrine\\DBAL\\', 'Stdnum\\Symfony\\Form\\', 'Stdnum\\Symfony\\Serializer\\', 'Stdnum\\Doctrine\\Types\\'] as $prefix) {
        if (str_starts_with($class, $prefix)) {
            $attempts[] = $class;
        }
    }
}, true, true);
$container = new Symfony\Component\DependencyInjection\ContainerBuilder();
(new Stdnum\Symfony\DependencyInjection\StdnumExtension())->load([[
    'validation' => false,
    'forms' => false,
    'serializer' => ['enabled' => false],
    'doctrine' => ['enabled' => false],
]], $container);
echo json_encode(['attempts' => $attempts, 'services' => $container->getServiceIds()], JSON_THROW_ON_ERROR), PHP_EOL;
PHP;
        $process = proc_open([PHP_BINARY, '-r', $program, $environment.'/vendor/autoload.php'], [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $diagnostics = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $diagnostics);
        self::assertNotSame('', $output);
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([], $result['attempts']);
        self::assertSame(['service_container'], $result['services']);
    }
}

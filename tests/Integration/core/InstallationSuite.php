<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\CoreApplication;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

require_once __DIR__.'/../Fixtures/IdentifierSamples.php';

/** Black-box assertions run by development tooling against a no-dev consumer. */
final class InstallationSuite extends TestCase
{
    /** @return array{int, string, string} */
    private function probe(): array
    {
        $consumer = getenv('STDNUM_CORE_CONSUMER');
        self::assertNotFalse($consumer);
        $process = proc_open([PHP_BINARY, __DIR__.'/probe.php', $consumer], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output, $errors];
    }

    /** @return array<string, mixed> */
    private function passingProbe(): array
    {
        [$exit, $output, $errors] = $this->probe();
        self::assertSame(0, $exit, $errors);
        $result = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        $expected = count(IdentifierSamples::all());
        foreach (['registered', 'valid', 'normalized', 'typed', 'invalid', 'canonical', 'masked', 'metadata'] as $group) {
            self::assertSame($expected, $result['counts'][$group]);
        }
        self::assertSame([], $result['optional_framework_classes_loaded']);
        self::assertTrue($result['gs1_roundtrip']);
        self::assertTrue($result['vid_transient_check']);
        self::assertTrue($result['ice_enterprise_component']);

        return $result;
    }

    public function testFreshProductionConsumerExecutesTheCompleteNativePopulation(): void
    {
        $result = $this->passingProbe();
        $packages = $result['production_packages'];
        sort($packages);
        self::assertSame(['php-stdnum/core-consumer', 'php-stdnum/php-stdnum'], $packages);
        self::assertSame(array_keys(IdentifierSamples::all()), array_keys($result['loaded_from']));
        self::assertGreaterThan(380, $result['byte_matching_source_files']);
        self::assertSame(PHP_VERSION, $result['php']);
    }

    public function testConsumerRejectsASourceDirectoryThatEscapesItsInstallation(): void
    {
        $result = $this->passingProbe();
        $source = $result['source_root'];
        $foreign = dirname(__DIR__, 3).'/src';
        $backup = $source.'.physical-control-'.bin2hex(random_bytes(6));
        self::assertNotSame(realpath($foreign), realpath($source));
        self::assertTrue(rename($source, $backup));
        try {
            self::assertTrue(symlink($foreign, $source));
            self::assertTrue(is_link($source));
            self::assertSame(realpath($foreign), realpath($source));
            [$exit, , $errors] = $this->probe();
            self::assertNotSame(0, $exit, 'The consumer accepted source code outside its physical installation.');
            self::assertStringContainsString('source tree escaped its physical installation', $errors);
        } finally {
            if (is_link($source)) {
                unlink($source);
            }
            self::assertTrue(rename($backup, $source));
            self::assertFalse(is_link($source));
        }
        self::assertSame($result['counts'], $this->passingProbe()['counts']);
    }

    #[DataProvider('changedRequirements')]
    public function testConsumerRejectsChangedProductionRequirements(string $package, string $constraint): void
    {
        $result = $this->passingProbe();
        $manifest = dirname($result['source_root']).'/composer.json';
        self::assertFalse(is_link($manifest));
        $before = file_get_contents($manifest);
        self::assertIsString($before);
        $changed = json_decode($before, true, flags: JSON_THROW_ON_ERROR);
        $changed['require'][$package] = $constraint;
        $fault = json_encode($changed, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
        self::assertNotSame($before, $fault);
        try {
            self::assertSame(strlen($fault), file_put_contents($manifest, $fault));
            self::assertSame($fault, file_get_contents($manifest));
            [$exit, , $errors] = $this->probe();
            self::assertNotSame(0, $exit, 'The installed core probe accepted a changed production requirement.');
            self::assertStringContainsString('mandatory production requirements changed', $errors);
        } finally {
            file_put_contents($manifest, $before);
            self::assertSame($before, file_get_contents($manifest));
        }
        self::assertSame($result['counts'], $this->passingProbe()['counts']);
    }

    /** @return array<string, array{string, string}> */
    public static function changedRequirements(): array
    {
        return [
            'changed PHP floor' => ['php', '^8.4'],
            'mandatory Symfony' => ['symfony/validator', '^7.4'],
            'mandatory Illuminate' => ['illuminate/contracts', '^12.0'],
            'mandatory Doctrine' => ['doctrine/dbal', '^4.5'],
        ];
    }
}

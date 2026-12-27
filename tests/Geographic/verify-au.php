<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/**
 * Run independent AU equations/seeds against physical disposable sources and
 * prove eight formation/identity faults cause assertion failures. Every source
 * mutation is read back; exact restoration is followed by the same GREEN probe.
 *
 * php8.4 tests/Geographic/verify-au.php --out=/absolute/evidence/directory
 * Requires the project's development dependencies. Pest runs with 28 workers.
 */
$repo = dirname(__DIR__, 2);
$out = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    } else {
        throw new InvalidArgumentException('Expected --out=/absolute/evidence/directory.');
    }
}
if ($out === null || ! str_starts_with($out, '/') || file_exists($out)) {
    throw new InvalidArgumentException('Choose a new absolute --out directory.');
}
if (! mkdir($out, 0777, true)) {
    throw new RuntimeException('Cannot create evidence directory.');
}
$resolvedOut = realpath($out);
if ($resolvedOut === false || $resolvedOut === realpath($repo) || str_starts_with($resolvedOut, realpath($repo).'/')) {
    rmdir($out);
    throw new InvalidArgumentException('Evidence and disposable source must be outside the repository.');
}

/** Copy bytes, never symlink source or share mutable vendor files. */
function auCopyTree(string $from, string $to): void
{
    if (! mkdir($to, 0777, true)) {
        throw new RuntimeException('Cannot create physical source directory.');
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file->isFile() || $file->isLink()) {
            throw new RuntimeException('Expected regular physical source files.');
        }
        $target = $to.substr($file->getPathname(), strlen($from));
        if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0777, true)) {
            throw new RuntimeException('Cannot create source subdirectory.');
        }
        if (! copy($file->getPathname(), $target) || file_get_contents($target) !== file_get_contents($file->getPathname())) {
            throw new RuntimeException('Physical source copy differs.');
        }
    }
}

function auWrite(string $path, string $content): void
{
    if (file_put_contents($path, $content) !== strlen($content) || file_get_contents($path) !== $content) {
        throw new RuntimeException('Write/readback failed.');
    }
}

/** @return array{exit:int, tests:int, assertions:int, failures:int, errors:int, skipped:int} */
function auRunProbe(string $repo, string $dir, string $label): array
{
    $command = [PHP_BINARY, $repo.'/vendor/pestphp/pest/bin/pest', '--no-configuration', '--bootstrap='.$dir.'/bootstrap.php', '--parallel', '--processes=28', '--colors=never', '--log-junit='.$dir.'/'.$label.'.xml', $dir.'/AuFormationProbeTest.php'];
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $dir.'/'.$label.'.out', 'w'], 2 => ['file', $dir.'/'.$label.'.err', 'w']], $pipes, $repo);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start the probe.');
    }
    fclose($pipes[0]);
    $exit = proc_close($process);
    if (! is_file($dir.'/'.$label.'.xml')) {
        throw new RuntimeException('Probe supplied no JUnit result; bootstrap failures do not count.');
    }
    $xml = simplexml_load_file($dir.'/'.$label.'.xml');
    if ($xml === false || $xml->getName() !== 'testsuites') {
        throw new RuntimeException('Malformed JUnit result.');
    }
    $result = ['exit' => $exit];
    foreach (['tests', 'assertions', 'failures', 'errors', 'skipped'] as $field) {
        $sum = 0;
        foreach ($xml->testsuite as $suite) {
            if (! isset($suite[$field])) {
                throw new RuntimeException('JUnit count is absent.');
            }
            $sum += (int) $suite[$field];
        }
        $result[$field] = $sum;
    }
    if ($result['tests'] !== 5 || $result['assertions'] <= 0 || $result['errors'] !== 0 || $result['skipped'] !== 0) {
        throw new RuntimeException('Probe population/errors/skips are not acceptable: '.json_encode($result, JSON_THROW_ON_ERROR));
    }

    return $result;
}

$source = $out.'/src';
auCopyTree($repo.'/src', $source);
$bootstrap = '<?php'."\n".'require '.var_export($repo.'/vendor/autoload.php', true).';'."\n"
    .'define("AU_PROBE_SOURCE", '.var_export($source, true).');'."\n"
    .'spl_autoload_register(static function (string $class): void {'."\n"
    .'    if (str_starts_with($class, "Stdnum\\\\")) {'."\n"
    .'        $path = AU_PROBE_SOURCE."/".str_replace("\\\\", "/", substr($class, 7)).".php";'."\n"
    .'        if (is_file($path)) require $path;'."\n"
    .'    }'."\n".'}, true, true);'."\n";
auWrite($out.'/bootstrap.php', $bootstrap);
auWrite($out.'/AuFormationProbeTest.php', <<<'PHP'
<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Stdnum\Attribute\NumberType;
use Stdnum\AU\Abn;
use Stdnum\AU\Acn;
use Stdnum\AU\Arbn;
use Stdnum\GenericInvalidReason;

final class AuFormationProbeTest extends TestCase
{
    private function sum(string $text, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $weight) {
            $sum += (ord($text[$i]) - 48) * $weight;
        }
        return $sum;
    }

    private function attempt(Closure $call): mixed
    {
        try {
            return $call();
        } catch (Throwable $error) {
            $this->fail('An exercised native path raised '.$error::class.'.');
        }
    }

    public function testPhysicalSourcesAndDistinctIdentities(): void
    {
        foreach ([Abn::class => 'au.abn', Acn::class => 'au.acn', Arbn::class => 'au.arbn'] as $class => $id) {
            $this->assertTrue(class_exists($class));
            $reflection = new ReflectionClass($class);
            $this->assertStringStartsWith(AU_PROBE_SOURCE.'/', $reflection->getFileName());
            $this->assertFalse(is_link($reflection->getFileName()));
            $this->assertSame($id, $reflection->getAttributes(NumberType::class)[0]->newInstance()->id);
        }
        foreach ([Stdnum\AU\Internal\AbnChecksum::class, Stdnum\AU\Internal\AsicChecksum::class, Stdnum\AU\Internal\AbnFaker::class, Stdnum\AU\Internal\AsicFaker::class, Stdnum\Algorithm\Weighted::class] as $class) {
            $this->assertStringStartsWith(AU_PROBE_SOURCE.'/', (new ReflectionClass($class))->getFileName());
        }
        $this->assertSame(Acn::class, $this->attempt(fn () => Acn::parse('123456780'))::class);
        $this->assertSame(Arbn::class, $this->attempt(fn () => Arbn::parse('123456780'))::class);
    }

    public function testCompleteAbnEquation(): void
    {
        $bodies = [];
        for ($serial = 0; $serial < 1000; $serial++) {
            $body = sprintf('%09d', $serial);
            $residue = $this->sum($body, [3,5,7,9,11,13,15,17,19]) % 89;
            $bodies[$residue] ??= $body;
        }
        $this->assertCount(89, $bodies);
        $accepted = 0;
        foreach ($bodies as $residue => $body) {
            foreach (range(0, 99) as $pair) {
                $expected = ($pair - 10 + $residue) % 89 === 0;
                $this->assertSame($expected, Abn::isValid(sprintf('%02d', $pair).$body));
                $accepted += (int) $expected;
            }
        }
        $this->assertSame(100, $accepted);
        foreach (range(0, 88) as $prefixResidue) {
            $eligible = 0;
            foreach (range(0, 9) as $digit) {
                $eligible += (int) (($prefixResidue + 19 * $digit) % 89 >= 11);
            }
            $this->assertGreaterThanOrEqual(8, $eligible);
        }
    }

    public function testAbnSeedsIndependently(): void
    {
        $now = new DateTimeImmutable('2026-06-15 UTC');
        $other = new DateTimeImmutable('1800-01-01 UTC');
        foreach (range(0, 1999) as $seed) {
            $number = $this->attempt(fn () => Abn::fake(seed: $seed, now: $now));
            $value = $number->compact();
            $this->assertMatchesRegularExpression('/^[0-9]{11}$/D', $value);
            $residue = $this->sum(substr($value, 2), [3,5,7,9,11,13,15,17,19]) % 89;
            $this->assertGreaterThanOrEqual(11, $residue);
            $this->assertLessThanOrEqual(88, $residue);
            $this->assertSame(99 - $residue, (int) substr($value, 0, 2));
            $this->assertSame(0, ($this->sum($value, [10,1,3,5,7,9,11,13,15,17,19]) - 10) % 89);
            $this->assertSame($value, $this->attempt(fn () => Abn::fake(seed: $seed))->compact());
            $this->assertSame($value, $this->attempt(fn () => Abn::fake(seed: $seed, now: $other))->compact());
            $this->assertSame($value, $this->attempt(fn () => Abn::parse($value))->compact());
        }
    }

    public function testAsicVectorsAndSeedsIndependently(): void
    {
        foreach ([Acn::class, Arbn::class] as $class) {
            foreach (['123456780', '100000002', '876543216', '010000003'] as $value) {
                $this->assertTrue($class::isValid($value));
                $this->assertSame($value, $this->attempt(fn () => $class::parse($value))->compact());
            }
            $this->assertSame(GenericInvalidReason::InvalidChecksum, $class::check('123456781'));
            foreach (range(0, 1999) as $seed) {
                $number = $this->attempt(fn () => $class::fake(seed: $seed));
                $value = $number->compact();
                $this->assertSame($class, $number::class);
                $this->assertMatchesRegularExpression('/^[0-9]{9}$/D', $value);
                $sum = $this->sum(substr($value, 0, 8), [8,7,6,5,4,3,2,1]);
                $this->assertSame(0, ($sum + (int) $value[8]) % 10);
                $this->assertSame($value, $this->attempt(fn () => $class::fake(seed: $seed, now: new DateTimeImmutable('1800-01-01 UTC')))->compact());
                $this->assertSame($value, $this->attempt(fn () => $class::fake(seed: $seed))->compact());
            }
        }
    }

    public function testNormalizationAndSafeReasons(): void
    {
        foreach ([Abn::class => ['18123456789', '18 123 456 789'], Acn::class => ['010000003', '010 000 003'], Arbn::class => ['010000003', '010 000 003']] as $class => [$raw, $formatted]) {
            $number = $this->attempt(fn () => $class::parse(" \t".$formatted."\n"));
            $this->assertSame($raw, $number->compact());
            $enum = $class.'Format';
            $this->assertSame($formatted, $number->format(constant($enum.'::Separated')));
            // An ABN can belong to a sole trader, so its mask shows nothing.
            $masked = $class === Abn::class ? str_repeat('*', 11) : $raw[0].str_repeat('*', 7).$raw[8];
            $this->assertSame($masked, $number->format(constant($enum.'::Masked')));
            $this->assertSame('"'.$raw.'"', json_encode($number));
            $this->assertSame(GenericInvalidReason::InvalidFormat, $class::check('A'.$raw));
            $this->assertSame(GenericInvalidReason::InvalidLength, $class::check(substr($raw, 0, -1)));
        }
    }
}
PHP);

$faults = [
    'abn-weight' => ['AU/Internal/AbnChecksum.php' => ['[10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19]' => '[11, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19]']],
    'abn-decrement' => ['AU/Internal/AbnChecksum.php' => ['Weighted::sum($value, self::WEIGHTS) - 10' => 'Weighted::sum($value, self::WEIGHTS) - 0']],
    'abn-ambiguous-leading-zero' => ['AU/Internal/AbnChecksum.php' => ['return (Weighted::sum' => 'return $value[0] !== \'0\' && (Weighted::sum']],
    'abn-coupled-formation' => [
        'AU/Internal/AbnChecksum.php' => ['[10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19]' => '[10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 17]'],
        'AU/Internal/AbnFaker.php' => ['[3, 5, 7, 9, 11, 13, 15, 17, 19]' => '[3, 5, 7, 9, 11, 13, 15, 17, 17]'],
    ],
    'asic-weight' => ['AU/Internal/AsicChecksum.php' => ['[8, 7, 6, 5, 4, 3, 2, 1]' => '[9, 7, 6, 5, 4, 3, 2, 1]']],
    'asic-complement' => ['AU/Internal/AsicChecksum.php' => ['(10 - Weighted::sum' => '(9 - Weighted::sum']],
    'leading-zero-loss' => ['AU/Internal/NumberInput.php' => ["return preg_replace('/\\s+/', '', \$value) ?? '';" => "return ltrim(preg_replace('/\\s+/', '', \$value) ?? '', '0');"]],
    'arbn-identity-collapse' => ['AU/Arbn.php' => ["id: 'au.arbn'" => "id: 'au.acn'"]],
];

$baseline = auRunProbe($repo, $out, 'baseline');
if ($baseline['exit'] !== 0 || $baseline['failures'] !== 0) {
    throw new RuntimeException('Baseline must be GREEN.');
}
$receipts = ['php' => PHP_VERSION, 'source' => $source, 'baseline' => $baseline, 'faults' => []];
foreach ($faults as $label => $files) {
    $originals = [];
    $changed = [];
    try {
        foreach ($files as $path => $replacements) {
            $file = $source.'/'.$path;
            $before = file_get_contents($file);
            if ($before === false) {
                throw new RuntimeException('Mutation source missing.');
            }
            $originals[$file] = $before;
            $after = $before;
            foreach ($replacements as $find => $replace) {
                if (substr_count($after, $find) !== 1) {
                    throw new RuntimeException('Mutation precondition does not match exactly once: '.$label);
                }
                $after = str_replace($find, $replace, $after);
            }
            if ($before === $after) {
                throw new RuntimeException('Mutation did not change bytes.');
            }
            auWrite($file, $after);
            $changed[$path] = ['before' => hash('sha256', $before), 'after' => hash('sha256', file_get_contents($file)), 'applied' => true];
        }
        $red = auRunProbe($repo, $out, $label.'-red');
        if ($red['exit'] === 0 || $red['failures'] <= 0) {
            throw new RuntimeException('Applied fault escaped: '.$label);
        }
    } finally {
        foreach ($originals as $file => $bytes) {
            auWrite($file, $bytes);
        }
    }
    $green = auRunProbe($repo, $out, $label.'-restored');
    if ($green['exit'] !== 0 || $green['failures'] !== 0) {
        throw new RuntimeException('Restored source must be GREEN: '.$label);
    }
    foreach ($originals as $file => $bytes) {
        if (file_get_contents($file) !== $bytes) {
            throw new RuntimeException('Restoration was not exact.');
        }
    }
    $receipts['faults'][$label] = ['sources' => $changed, 'red' => $red, 'restored' => $green, 'exact_restoration' => true];
    auWrite($out.'/receipt.json', json_encode($receipts, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
    echo $label.": positive assertion failure, exact restoration and GREEN\n";
}
echo "Eight AU faults discriminated; no bootstrap errors or skips.\n";

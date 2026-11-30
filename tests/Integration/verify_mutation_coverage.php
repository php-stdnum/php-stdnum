<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use ParaTest\Coverage\CoverageMerger;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\PcovDriver;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Driver\XdebugDriver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\PHP as CoverageWriter;
use Stdnum\Tests\Integration\MutationCoverageReport;

function coverageFixture(array $lines, array $ids): CodeCoverage
{
    $filter = new Filter();
    // These explicit data maps also exercise the PCOV report format on PHP builds
    // without a coverage extension. Real driver collection is qualified separately.
    $driver = getenv('STDNUM_MUTATION_COMPRESS_COVERAGE') === '1'
        ? (new ReflectionClass(PcovDriver::class))->newInstanceWithoutConstructor()
        : (new Selector())->forLineCoverage($filter);
    $coverage = new CodeCoverage($driver, $filter);
    $coverage->getData(true)->setLineCoverage(['example.php' => $lines]);
    $coverage->setTests(array_fill_keys($ids, ['size' => 'small', 'status' => 'success']));

    return $coverage;
}

$first = 'example first '.str_repeat('x', 1024);
$second = 'example second';
$third = 'example third';
$left = coverageFixture([3 => [$first], 4 => null, 5 => [], 8 => [$second]], [$first, $second]);
$right = coverageFixture([3 => [$first, $third], 4 => [$first], 5 => null, 6 => [$third]], [$first, $third]);
if (getenv('STDNUM_MUTATION_COMPRESS_COVERAGE') === '1') {
    $path = sys_get_temp_dir().'/worker_01_stdout_abc1_coverage';
    $expected = (new CoverageWriter())->process($right, 'compress.zlib://'.$path);
    $compressed = file_get_contents($path);
    $reader = MutationCoverageReport::read($path);
    $receipt = json_decode(file_get_contents(getenv('STDNUM_MUTATION_COVERAGE_RECEIPTS').'/'.basename($path).'.json'), true, flags: JSON_THROW_ON_ERROR);
    if ($reader->getData(true)->lineCoverage() !== $right->getData(true)->lineCoverage()
        || $reader->getData(true)->functionCoverage() !== $right->getData(true)->functionCoverage()
        || $reader->getTests() !== $right->getTests()
        || $receipt['expanded_sha256'] !== hash('sha256', $expected)
        || $receipt['compressed_sha256'] !== hash('sha256', $compressed)
        || $receipt['expanded_bytes'] !== strlen($expected)) {
        throw new LogicException('The native writer or bounded decompressor changed coverage.');
    }
    $damaged = $compressed;
    $damaged[-8] = $damaged[-8] ^ "\x01";
    foreach ([substr($compressed, 0, -1), $compressed.$compressed, $compressed.'x', $damaged,
        gzencode('Unexpected native frame'), $expected] as $index => $broken) {
        $bad = sys_get_temp_dir().'/worker_02_stdout_abc'.$index.'_coverage';
        file_put_contents($bad, $broken);
        set_error_handler(static fn (): bool => true);
        try {
            MutationCoverageReport::read($bad);
            throw new LogicException('A different or damaged worker coverage member was accepted.');
        } catch (UnexpectedValueException $error) {
        } finally {
            restore_error_handler();
        }
    }
    $filter = new Filter();
    $xdebug = new CodeCoverage((new ReflectionClass(XdebugDriver::class))->newInstanceWithoutConstructor(), $filter);
    $functions = ['example.php' => ['foo' => [
        'branches' => [0 => ['op_start' => 0, 'op_end' => 2, 'hit' => [$first]]],
        'paths' => [0 => ['path' => [0], 'hit' => [$second]]],
    ]]];
    $xdebug->getData(true)->setFunctionCoverage($functions);
    $branchFile = sys_get_temp_dir().'/worker_03_stdout_abc3_coverage';
    (new CoverageWriter())->process($xdebug, 'compress.zlib://'.$branchFile);
    if (MutationCoverageReport::read($branchFile)->getData(true)->functionCoverage() !== $functions) {
        throw new LogicException('Compressed Xdebug branch or path coverage changed.');
    }

    echo "Exact compressed coverage and corruption controls passed.\n";

    return;
}
// A required worker can disappear or leave the empty placeholder ParaTest created.
$missing = sys_get_temp_dir().'/worker_01_stdout_fixture_coverage';
// The parent received a real zero assignment count from its stopped worker.
MutationCoverageReport::workerStopped($missing, 0);
(new CoverageMerger($left))->addCoverageFromFile(new SplFileInfo($missing));
MutationCoverageReport::workerStopped($missing, 1);
foreach ([false, true] as $empty) {
    if ($empty) {
        touch($missing);
    }
    try {
        (new CoverageMerger($left))->addCoverageFromFile(new SplFileInfo($missing));
        throw new LogicException('Missing or empty worker report silently dropped from coverage.');
    } catch (UnexpectedValueException $error) {
    }
}
$original = (new CoverageWriter())->process($right);
$path = sys_get_temp_dir().'/worker_02_stdout_fixture_coverage';
$merger = new CoverageMerger($left);
$foreign = str_replace("<?php\n", "<?php /* not PHPUnit's writer */\n", $original);
if ($foreign === $original || file_put_contents($path, $foreign) !== strlen($foreign)) {
    throw new RuntimeException('Failed to create the framing control.');
}
try {
    $merger->addCoverageFromFile(new SplFileInfo($path));
    throw new LogicException('A different but executable PHP frame was accepted.');
} catch (UnexpectedValueException $error) {
    // A reader which includes the modified PHP frame cannot pass this control.
}
$expected = coverageFixture($left->getData(true)->lineCoverage()['example.php'], [$first, $second]);
$expected->merge($right);
file_put_contents($path, $original);
$merger->addCoverageFromFile(new SplFileInfo($path));
$bytes = (new CoverageWriter())->process($left);
if ($left->getData(true)->lineCoverage() !== $expected->getData(true)->lineCoverage()
    || $left->getTests() !== $expected->getTests()
    || $left->getData(true)->functionCoverage() !== $expected->getData(true)->functionCoverage()
    || strlen($bytes) >= strlen((new CoverageWriter())->process($expected))) {
    throw new RuntimeException('Coverage or test order changed, or report still repeats the same test identity.');
}
foreach ([substr($original, 0, -1), substr_replace($original, 'junk', strrpos($original, "\nEND_OF"), 0)] as $broken) {
    file_put_contents($path, $broken);
    try {
        $merger->addCoverageFromFile(new SplFileInfo($path));
        throw new LogicException('Truncated or trailing coverage data was accepted.');
    } catch (UnexpectedValueException $error) {
    }
}
// Exercise the Xdebug report schema without starting a live Xdebug session.
$filter = new Filter();
$xdebug = new CodeCoverage((new ReflectionClass(XdebugDriver::class))->newInstanceWithoutConstructor(), $filter);
$functions = ['example.php' => ['foo' => [
    'branches' => [0 => ['op_start' => 0, 'op_end' => 2, 'hit' => [$first]]],
    'paths' => [0 => ['path' => [0], 'hit' => [$second]]],
]]];
$xdebug->getData(true)->setFunctionCoverage($functions);
file_put_contents($path, (new CoverageWriter())->process($xdebug));
$native = coverageFixture([], []);
$native->merge($xdebug);
$actual = coverageFixture([], []);
(new CoverageMerger($actual))->addCoverageFromFile(new SplFileInfo($path));
if ($actual->getData(true)->functionCoverage() !== $native->getData(true)->functionCoverage()
    || $native->getData(true)->functionCoverage() !== $functions) {
    throw new RuntimeException('The Xdebug branch or path data changed.');
}
echo "Exact native coverage merge, compact report and framing controls passed.\n";

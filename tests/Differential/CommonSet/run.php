<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Compare the shared 111-class fixture against independently loaded release trees.
// Use a disposable baseline per concurrent mode for the applied source controls.
// Usage: php run.php BASE_TREE HEAD_TREE OUTPUT_DIRECTORY verdict|format|detection|exception [--additional-inputs=FILE]
$base = realpath($argv[1] ?? '');
$head = realpath($argv[2] ?? '');
$out = $argv[3] ?? '';
$mode = $argv[4] ?? '';
$additional = $argv[5] ?? null;
if ($base === false || $head === false || $base === $head || $out === '' || ! in_array($mode, ['verdict', 'format', 'detection', 'exception'], true)
    || count($argv) > 6 || ($additional !== null && (! str_starts_with($additional, '--additional-inputs=') || substr($additional, 20) === ''))) {
    throw new RuntimeException('Provide distinct physical base/head trees, an output directory and a native comparison mode.');
}
require $head.'/vendor/autoload.php';
require_once __DIR__.'/Population.php';
require_once __DIR__.'/AdditionalCorpus.php';
require_once __DIR__.'/Projection.php';
use Stdnum\Tests\Differential\Arm;
use Stdnum\Tests\Differential\CommonSet\AdditionalCorpus;
use Stdnum\Tests\Differential\CommonSet\Population;
use Stdnum\Tests\Differential\Runner;

if (! is_dir($out) && ! mkdir($out, 0700, true)) {
    throw new RuntimeException('Cannot create comparison output.');
}
$write = static function (string $path, string $bytes): void {
    if (file_put_contents($path, $bytes) === false || file_get_contents($path) !== $bytes) {
        throw new RuntimeException('Comparison artifact write failed or did not read back.');
    }
};
$baseArm = new Arm($base, 'baseline');
$headArm = new Arm($head, 'current');
$readPopulation = static fn (Arm $arm): array => json_decode(Arm::runPhp($arm->bootstrapCode().'echo json_encode(array_column(\\Stdnum\\Registry\\Registry::all(), "class"),JSON_THROW_ON_ERROR);'), true, flags: JSON_THROW_ON_ERROR);
$current = $readPopulation($headArm);
$original = $readPopulation($baseArm);
$common = json_decode(file_get_contents(__DIR__.'/original-population.json'), true, flags: JSON_THROW_ON_ERROR)['classes'];
foreach ([$original, $current] as $registry) {
    Population::native($common, $registry);
}
if (array_values(array_intersect($current, $original)) !== $original) {
    throw new RuntimeException('A baseline class was removed or reordered.');
}
$population = $out.'/common-classes.json';
$write($population, json_encode($common, JSON_THROW_ON_ERROR));
putenv('STDNUM_COMMON_CLASSES='.$population);
putenv('STDNUM_COMPARE_GLOBAL_SCOPE=1');
$kindQuery = static fn (Arm $arm): array => json_decode(Arm::runPhp($arm->bootstrapCode().'echo json_encode(array_map(static fn(\\Stdnum\\Kind $kind):string=>$kind->value,\\Stdnum\\Kind::cases()),JSON_THROW_ON_ERROR);'), true, flags: JSON_THROW_ON_ERROR);
$baseKinds = $kindQuery($baseArm);
$headKinds = $kindQuery($headArm);
if (array_values(array_intersect($headKinds, $baseKinds)) !== $baseKinds) {
    throw new RuntimeException('Baseline kind scopes changed.');
}
putenv('STDNUM_COMPARE_KIND_VALUES='.json_encode($baseKinds, JSON_THROW_ON_ERROR));


// The shared corpus is a fixed set of independently selected regression inputs.
$corpus = json_decode(file_get_contents(__DIR__.'/base-inputs.json'), true, flags: JSON_THROW_ON_ERROR);
$first = json_encode($corpus, JSON_THROW_ON_ERROR);
if (! array_is_list($corpus) || count($corpus) !== 14705
    || hash('sha256', $first) !== 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
    || count(array_filter($corpus, 'is_string')) !== count($corpus)) {
    throw new RuntimeException('The bounded native input population is incomplete.');
}
$additionalMetadata = [];
if ($additional !== null) {
    $expanded = AdditionalCorpus::merge($corpus, substr($additional, 20), $head);
    $corpus = $expanded['inputs'];
    $first = json_encode($corpus, JSON_THROW_ON_ERROR);
    $additionalMetadata = $expanded['metadata'];
}
$write($out.'/common-inputs.json', $first);
$surface = $mode === 'exception' ? 'verdict' : $mode;
$probeFile = $mode === 'exception' ? __DIR__.'/exception-probe.php' : __DIR__.'/probe.php';
$runner = new Runner($baseArm, $headArm, $corpus, $probeFile, $common);
// The exception probe emits twelve detailed observations per input/type.
// Bound its materialized discrimination slice; the full comparison streams.
$guards = $runner->guard($surface, $mode === 'exception' ? 256 : Runner::defaultSlice($surface));
[$changed, $total, $samples] = $runner->compare($surface, 20, $out.'/changes.txt');
$expected = $mode === 'detection' ? (count($corpus) + 1) * (count($baseKinds) + 2) : count($corpus) * Population::TYPES;
if ($changed !== 0 || $total !== $expected || $samples !== []) {
    throw new RuntimeException('The common-set comparison changed or produced an incomplete population.');
}
$result = ['base' => $base, 'head' => $head, 'mode' => $mode, 'actual_base_registry_types' => count($original), 'actual_head_registry_types' => count($current), 'base_kind_values' => $baseKinds, 'head_kind_values' => $headKinds, 'baseline_classes' => $original, 'common_classes' => $common, 'new_classes' => array_values(array_diff($current, $original)),
    'inputs' => count($corpus), 'input_sha256' => hash('sha256', $first), 'observations' => $total, 'changed' => $changed, 'guards' => $guards];
$result += $additionalMetadata;
if ($mode === 'detection') {
    // Project original candidates from both full Registries, retaining payloads,
    // evidence and relative order while tracking new registry entries.
    $full = new Runner($baseArm, $headArm, $corpus, __DIR__.'/../Probe.php');
    [$fullChanges, $fullObservations, $fullSamples] = $full->compare('detection', 20, $out.'/full-detection-changes.txt');
    if ($fullObservations !== $expected) {
        throw new RuntimeException('The full additive detection population was incomplete.');
    }
    $occurrences = \Stdnum\Tests\Differential\CommonSet\Projection::countAddedCandidates(
        $out.'/full-detection-changes.txt',
        $fullChanges,
        $original,
        array_values(array_diff($current, $original))
    );
    $result['additive_changed_observations'] = $fullChanges;
    $result['new_candidate_occurrences'] = $occurrences;
    $result['full_detection_observations'] = $fullObservations;
    $result['full_detection_changed'] = $fullChanges;
    $result['original_candidates_preserved'] = true;
}
$write($out.'/result.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";

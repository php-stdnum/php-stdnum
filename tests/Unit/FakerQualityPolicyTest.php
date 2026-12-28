<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\FakerQualityGenerator;

dataset('invalid native generation policy inputs', [
    'wrong schema with valid rows' => ['schema', 'schema_version', 2, 'Invalid Faker quality source schema or empty population.'],
    'rows must be a list' => ['schema', 'rows', ['another-key' => []], 'Invalid Faker quality source schema or empty population.'],
    'rows must be populated' => ['schema', 'rows', [], 'Invalid Faker quality source schema or empty population.'],
    'policy row must be a record' => ['schema', 'rows', [false], 'Invalid Faker quality policy row.'],
    'formation rules must be a list' => ['row', 'formation_rules', ['label' => []], 'Invalid Faker quality rules.'],
    'control rules must be a list' => ['row', 'control_rules', ['label' => []], 'Invalid Faker quality rules.'],
    'rule must be a record' => ['row', 'control_rules', [7], 'Invalid Faker quality rule.'],
    'a grade names supported evidence' => ['rule', 'evidence_grade', 'PROVISIONAL', 'Unknown Faker quality rule grade.'],
    'a rule requires an actual description' => ['rule', 'rule', '', 'Missing or invalid Faker quality field: rule'],
    'a source name must be text' => ['rule', 'source', 12, 'Missing or invalid Faker quality field: source'],
    'limitations must be listed' => ['row', 'limitations', ['key' => 'Unknown assignment'], 'Invalid Faker quality limitations.'],
    'each limitation must be text' => ['row', 'limitations', [123], 'Invalid Faker quality limitation.'],
    'missing reason is explicit even for native generation' => ['omit', 'missing_generation_reason', null, 'Invalid Faker quality availability reason.'],
    'availability reason must be text' => ['row', 'missing_generation_reason', false, 'Invalid Faker quality availability reason.'],
    'an unavailable generator needs a nonempty reason' => ['row', 'missing_generation_reason', '', 'Invalid Faker quality availability reason.'],
    'unsupported control scope' => ['row', 'control_applicability', 'UNIVERSAL', 'Invalid Faker quality control scope.'],
    'empty construction subset' => ['row', 'construction_subset', '', 'Missing or invalid Faker quality field: construction_subset'],
    'missing local draws' => ['omit', 'local_draws', null, 'Missing or invalid Faker quality field: local_draws'],
    'an unexpected selector cannot replace a registry member' => ['row', 'id', 'local.unknown', 'Faker quality policies must cover every actual registry ID exactly once in registry order. Row 1 should be ad.codi_postal, found local.unknown.'],
    'a native generator cannot carry an unavailable reason' => ['row', 'missing_generation_reason', 'Awaiting formation evidence.', 'Faker quality capability and documented generation availability differ: ad.codi_postal'],
    'unrecognized clock policy' => ['row', 'clock_policy', 'FROZEN', 'Unknown Faker quality clock policy.'],
]);

it('returns a specific configuration error for an invalid reviewed policy', function (string $part, string $field, mixed $replacement, string $reason): void {
    $policy = json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/registry/faker-quality.json'), true, flags: JSON_THROW_ON_ERROR);
    if ($part === 'schema') {
        $policy[$field] = $replacement;
    } elseif ($part === 'omit') {
        unset($policy['rows'][0][$field]);
    } elseif ($part === 'rule') {
        $rule = ['rule' => 'Documented field', 'evidence_grade' => 'SOURCED', 'source' => 'Field specification', 'scope' => 'Selected profile'];
        $rule[$field] = $replacement;
        $policy['rows'][0]['formation_rules'] = [$rule];
    } else {
        $policy['rows'][0][$field] = $replacement;
    }

    $path = tempnam(sys_get_temp_dir(), 'stdnum-faker-policy-');
    try {
        file_put_contents($path, json_encode($policy, JSON_THROW_ON_ERROR));
        $observed = null;
        try {
            (new FakerQualityGenerator($path))->build();
        } catch (RuntimeException $rejection) {
            $observed = $rejection->getMessage();
        }
        expect($observed)->toBe($reason);
    } finally {
        unlink($path);
    }
})->with('invalid native generation policy inputs');

it('reports when a supplied policy file cannot be read', function (): void {
    $path = sys_get_temp_dir().'/stdnum-missing-policy-'.bin2hex(random_bytes(12));
    expect(file_exists($path))->toBeFalse();
    $observed = null;
    try {
        (new FakerQualityGenerator($path))->build();
    } catch (RuntimeException $rejection) {
        $observed = $rejection->getMessage();
    }
    expect($observed)->toBe('Cannot read reviewed Faker quality policies.');
});

it('exports reviewed native subsets and outstanding reasons as one inventory record per selector', function (): void {
    $directory = dirname(__DIR__, 2).'/resources/registry/';
    $source = json_decode(file_get_contents($directory.'faker-quality.json'), true, flags: JSON_THROW_ON_ERROR);
    $inventory = json_decode(file_get_contents($directory.'faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $expected = [];
    $nativeCount = 0;
    foreach ($inventory['rows'] as $index => $row) {
        $field = $row['fakeable'] ? 'construction_subset' : 'missing_generation_reason';
        if (in_array($row['id'], ['ke.pin', 'cy.vat'], true)) {
            $source['rows'][$index][$field] = 'First component | second component';
        }
        $nativeCount += (int) $row['fakeable'];
        $expected[] = [
            $row['id'], $row['quality_levels'], $row['control_applicability'],
            $source['rows'][$index][$field], $row['source_reference'],
        ];
    }
    $path = tempnam(sys_get_temp_dir(), 'stdnum-faker-export-');
    try {
        file_put_contents($path, json_encode($source, JSON_THROW_ON_ERROR));
        $export = (new FakerQualityGenerator($path))->renderGuide();
    } finally {
        unlink($path);
    }

    $blocks = explode("\n\n", $export, 2);
    expect(count($blocks))->toBe(2, 'The inventory table must be separate from the summary paragraph.');
    [$summary, $table] = $blocks;
    preg_match_all('/\d+/', $summary, $counts);
    expect(array_map('intval', $counts[0]))->toBe([count($expected), $nativeCount, count($expected) - $nativeCount]);
    $lines = explode("\n", $table);
    $headings = explode('|', trim(array_shift($lines), '|'));
    expect($headings)->toHaveCount(5)
        ->and(array_shift($lines))->toMatch('/^\|(?:\s*:?-{3,}:?\s*\|){5}$/');
    $actual = [];
    foreach ($lines as $line) {
        $columns = preg_split('/(?<!\\\\)\|/', trim($line, '|'));
        expect($columns)->toHaveCount(5);
        [$id, $levels, $control, $detail, $link] = array_map('trim', $columns);
        $actual[] = [
            trim($id, '`'), $levels === '—' ? [] : explode(' + ', $levels), $control,
            str_replace('\\|', '|', $detail), 'docs/reference/'.substr($link, strpos($link, '](') + 2, -1),
        ];
    }
    expect($actual === $expected)->toBeTrue('Exported records differ from the reviewed registry inventory.');
});

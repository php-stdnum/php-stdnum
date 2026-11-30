<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Read both captured detection populations and evaluate their public CandidateList
// outcomes. Usage: php detection-summary.php RUN_DIRECTORY OUTPUT_JSON [CHANGES_FILE]
require dirname(__DIR__, 3).'/vendor/autoload.php';

use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Candidate;
use Stdnum\Detection\CandidateList;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Tests\Differential\CommonSet\Projection;

$directory = $argv[1] ?? '';
$output = $argv[2] ?? '';
$result = json_decode((string) file_get_contents($directory.'/result.json'), true, flags: JSON_THROW_ON_ERROR);
$lines = file($argv[3] ?? $directory.'/full-detection-changes.txt', FILE_IGNORE_NEW_LINES);
if ($output === '' || $lines === false || count($lines) !== $result['additive_changed_observations'] * 2) {
    throw new RuntimeException('The additive detection capture is incomplete.');
}

$read = static function (string $encoded): array {
    $raw = $encoded === '' ? [] : explode(',', $encoded);
    $candidates = [];
    foreach ($raw as $row) {
        [$id, $payload] = explode(':', $row, 2);
        $data = json_decode(rawurldecode($payload), true, flags: JSON_THROW_ON_ERROR);
        $reasons = [];
        foreach ($data['corroborations'] as [$class, $name, $value]) {
            $reason = Corroboration::from($value);
            if ($class !== $reason::class || $name !== $reason->name) {
                throw new RuntimeException('Captured detection evidence lost its enum identity.');
            }
            $reasons[] = $reason;
        }
        // Ranking and ambiguity use evidence/facets/jurisdiction, not parsed data.
        $candidate = new Candidate(
            $id,
            $data['name'],
            $data['iso'] === null ? null : Iso::from($data['iso']),
            Kind::from($data['kind']),
            array_map(Kind::from(...), $data['kinds']),
            $data['matchedFacet'] === null ? null : Kind::from($data['matchedFacet']),
            $reasons,
            null,
            $data['broadScan'],
            ($data['scheme'] ?? null) === null ? null : \Stdnum\Scheme::from($data['scheme'])
        );
        if ($candidate->confidence() !== $data['confidence']) {
            throw new RuntimeException('Captured evidence and confidence disagree.');
        }
        $candidates[] = $candidate;
    }
    $list = new CandidateList($candidates);
    if (array_column($list->all(), 'id') !== array_column($candidates, 'id')) {
        throw new RuntimeException('Captured display order is inconsistent with actual CandidateList ranking.');
    }

    return [$raw, $list];
};
$summary = ['changed_scope_resolutions' => 0, 'changed_candidate_lists' => 0, 'new_candidate_occurrences' => 0,
    'previously_empty_lists_now_matching' => 0, 'ambiguity_became_true' => 0, 'ambiguity_became_false' => 0,
    'best_result_changed' => 0, 'lists_with_original_rank_positions_changed' => 0, 'new_candidates_by_class' => [],
    'old_candidate_absolute_rank_shifts' => 0, 'absolute_rank_shift_distances' => [],
    'new_candidates_by_scope' => [], 'collisions_by_new_class' => [], 'nine_digit_collisions_by_new_class' => [],
    'eight_digit_collisions_by_new_class' => [],
    'unique_collision_inputs_by_new_class' => []];
$uniqueCollisionInputs = [];
foreach ($result['new_classes'] as $class) {
    // Every original peer is measured; zero distinguishes no observed collision
    // in this bounded corpus from an omitted peer population.
    $summary['collisions_by_new_class'][$class] = array_fill_keys($result['baseline_classes'], 0);
    $summary['nine_digit_collisions_by_new_class'][$class] = $summary['collisions_by_new_class'][$class];
    $summary['eight_digit_collisions_by_new_class'][$class] = $summary['collisions_by_new_class'][$class];
    $uniqueCollisionInputs[$class] = [];
}
for ($i = 0; $i < count($lines); $i += 2) {
    if (! str_starts_with($lines[$i], '-') || ! str_starts_with($lines[$i + 1], '+')) {
        throw new RuntimeException('The captured before/after pair is malformed.');
    }
    $left = explode("\t", substr($lines[$i], 1));
    $right = explode("\t", substr($lines[$i + 1], 1));
    if (array_slice($left, 0, 2) !== array_slice($right, 0, 2)) {
        throw new RuntimeException('The captured before/after populations lost alignment.');
    }
    if ($left[0] === 'RESOLVE') {
        $summary['changed_scope_resolutions']++;

        continue;
    }
    [$before, $a] = $read($left[2]);
    [$after, $b] = $read($right[2]);
    $summary['new_candidate_occurrences'] += Projection::addedCandidates($before, $after, $result['baseline_classes'], $result['new_classes']);
    $summary['changed_candidate_lists']++;
    $summary['previously_empty_lists_now_matching'] += (int) ($a->isEmpty() && ! $b->isEmpty());
    $summary['ambiguity_became_true'] += (int) (! $a->isAmbiguous() && $b->isAmbiguous());
    $summary['ambiguity_became_false'] += (int) ($a->isAmbiguous() && ! $b->isAmbiguous());
    $summary['best_result_changed'] += (int) ($a->best()?->id !== $b->best()?->id);
    $positions = array_flip(array_column($b->all(), 'id'));
    $moved = false;
    foreach ($a as $index => $candidate) {
        $distance = $positions[$candidate->id] - $index;
        $moved = $moved || $distance !== 0;
        if ($distance !== 0) {
            $summary['old_candidate_absolute_rank_shifts']++;
            $summary['absolute_rank_shift_distances'][$distance] = ($summary['absolute_rank_shift_distances'][$distance] ?? 0) + 1;
        }
    }
    $summary['lists_with_original_rank_positions_changed'] += (int) $moved;
    foreach ($b as $candidate) {
        if (in_array($candidate->id, $result['new_classes'], true)) {
            $summary['new_candidates_by_class'][$candidate->id] = ($summary['new_candidates_by_class'][$candidate->id] ?? 0) + 1;
            $summary['new_candidates_by_scope'][$left[0]][$candidate->id] = ($summary['new_candidates_by_scope'][$left[0]][$candidate->id] ?? 0) + 1;
            foreach ($after as $encoded) {
                [$otherId, $payload] = explode(':', $encoded, 2);
                if (! in_array($otherId, $result['baseline_classes'], true)) {
                    continue;
                }
                $summary['collisions_by_new_class'][$candidate->id][$otherId] = ($summary['collisions_by_new_class'][$candidate->id][$otherId] ?? 0) + 1;
                $uniqueCollisionInputs[$candidate->id][$otherId]['v:'.$left[1]] = true;
                $other = json_decode(rawurldecode($payload), true, flags: JSON_THROW_ON_ERROR);
                if ($other['parsed'] !== null && preg_match('/\A[0-9]{9}\z/D', $other['parsed'][1]) === 1) {
                    $summary['nine_digit_collisions_by_new_class'][$candidate->id][$otherId] = ($summary['nine_digit_collisions_by_new_class'][$candidate->id][$otherId] ?? 0) + 1;
                }
                if ($other['parsed'] !== null && preg_match('/\A[0-9]{8}\z/D', $other['parsed'][1]) === 1) {
                    $summary['eight_digit_collisions_by_new_class'][$candidate->id][$otherId] = ($summary['eight_digit_collisions_by_new_class'][$candidate->id][$otherId] ?? 0) + 1;
                }
            }
        }
    }
}
if ($summary['new_candidate_occurrences'] !== $result['new_candidate_occurrences'] || $summary['changed_candidate_lists'] <= 0) {
    throw new RuntimeException('The detection outcome population disagrees with its complete comparison.');
}
foreach ($uniqueCollisionInputs as $class => $peers) {
    foreach ($summary['collisions_by_new_class'][$class] as $otherId => $count) {
        $summary['unique_collision_inputs_by_new_class'][$class][$otherId] = count($peers[$otherId] ?? []);
    }
    ksort($summary['collisions_by_new_class'][$class]);
    ksort($summary['nine_digit_collisions_by_new_class'][$class]);
    ksort($summary['eight_digit_collisions_by_new_class'][$class]);
    ksort($summary['unique_collision_inputs_by_new_class'][$class]);
}
ksort($summary['absolute_rank_shift_distances']);
ksort($summary['new_candidates_by_scope']);
ksort($summary['new_candidates_by_class']);
$bytes = json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
if (file_put_contents($output, $bytes) === false || file_get_contents($output) !== $bytes) {
    throw new RuntimeException('The detection summary did not read back exactly.');
}
echo $bytes;

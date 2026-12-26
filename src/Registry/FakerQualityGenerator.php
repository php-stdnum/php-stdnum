<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Registry;

use ReflectionMethod;
use RuntimeException;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\EU\Vat;
use Stdnum\Iso;
use Stdnum\Region;

/**
 * Development-time generation inventory. Validators, detection and the native
 * Faker API do not read this metadata. Rule evidence is documented in the source references.
 *
 * @phpstan-type Rule array{rule:string,evidence_grade:'SOURCED'|'CORROBORATED'|'UNSOURCED',source:string,scope:string}
 * @phpstan-type Policy array{id:string,source_reference:string,lexical_contract:string,construction_subset:string,formation_rules:list<Rule>,control_rules:list<Rule>,control_applicability:string,clock_policy:string,local_draws:string,limitations:list<string>,missing_generation_reason:string|null}
 * @phpstan-type Profile array{type:string,quality_levels:list<string>,control_applicability:string,source_reference:string}
 * @phpstan-type Row array{id:string,class:class-string,fakeable:bool,quality_levels:list<string>,parser_acceptance:string,construction_subset:string,source_reference:string,formation_rules:list<Rule>,control_rules:list<Rule>,control_applicability:string,limitations:list<string>,missing_generation_reason:string|null,options:list<array{name:string,type:string,optional:bool}>,clock:array{policy:string,details:string},rng:array{algorithm:string,seed_normalization:string,explicit_seed_global_draws:int,null_seed_global_draws:int,local_draws:string},assignment:array<string,false>,delegate_profiles:array<string,Profile>}
 * @phpstan-type Manifest array{schema_version:int,review_basis:string,guarantee_boundary:string,rows:list<Row>}
 *
 * @internal
 */
final class FakerQualityGenerator
{
    public const GUIDE_BEGIN = '<!-- BEGIN GENERATED: faker quality (composer generate-faker-quality) -->';

    public const GUIDE_END = '<!-- END GENERATED: faker quality -->';

    public function __construct(private readonly ?string $sourcePath = null)
    {
    }

    /** @return Manifest */
    public function build(): array
    {
        $policies = $this->policies();
        $entries = Registry::all();
        $found = array_column($policies, 'id');
        $expected = array_column($entries, 'id');
        if ($found !== $expected) {
            $row = 0;
            while (($found[$row] ?? null) === ($expected[$row] ?? null)) {
                $row++;
            }
            throw new RuntimeException(sprintf(
                'Faker quality policies must cover every actual registry ID exactly once in registry order. Row %d should be %s, found %s.',
                $row + 1,
                $expected[$row] ?? 'absent',
                $found[$row] ?? 'nothing',
            ));
        }

        $rows = [];
        foreach ($entries as $index => $entry) {
            $policy = $policies[$index];
            $class = $entry['class'];
            $fakeable = is_a($class, Fakeable::class, true);
            if ($fakeable === ($policy['missing_generation_reason'] !== null)) {
                throw new RuntimeException('Faker quality capability and documented generation availability differ: '.$entry['id']);
            }

            $options = [];
            if ($fakeable) {
                foreach ((new ReflectionMethod($class, 'fake'))->getParameters() as $parameter) {
                    $options[] = ['name' => $parameter->getName(), 'type' => (string) $parameter->getType(), 'optional' => $parameter->isOptional()];
                }
            }

            $rows[] = [
                'id' => $entry['id'],
                'class' => $class,
                'fakeable' => $fakeable,
                'quality_levels' => $fakeable ? $this->levels($policy) : [],
                'parser_acceptance' => $policy['lexical_contract'].' Parser acceptance concerns local checks, never actual issuer assignment or status.',
                'construction_subset' => $policy['construction_subset'],
                'source_reference' => $policy['source_reference'],
                'formation_rules' => $policy['formation_rules'],
                'control_rules' => $policy['control_rules'],
                'control_applicability' => $policy['control_applicability'],
                'limitations' => $policy['limitations'],
                'missing_generation_reason' => $policy['missing_generation_reason'],
                'options' => $options,
                'clock' => ['policy' => $policy['clock_policy'], 'details' => $this->clockDetails($policy['clock_policy'])],
                'rng' => [
                    'algorithm' => $fakeable ? 'mulberry32' : 'not applicable',
                    'seed_normalization' => $fakeable ? 'uint32' : 'not applicable',
                    'explicit_seed_global_draws' => 0,
                    'null_seed_global_draws' => $fakeable ? 1 : 0,
                    'local_draws' => $policy['local_draws'],
                ],
                'assignment' => ['issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false, 'fictional' => false, 'holder_association' => false, 'current_status' => false],
                'delegate_profiles' => [],
            ];
        }

        // The actual enabled national population defines dispatch, including its
        // checksum-free LV branch. Never project the registry to Fakeable first.
        foreach ($rows as &$row) {
            if ($row['class'] !== Vat::class) {
                continue;
            }
            foreach ($entries as $index => $entry) {
                if ($entry['iso'] === null || ! Region::EU->includes(Iso::from($entry['iso'])) || ! is_a($entry['class'], NationalVatNumber::class, true) || ! $rows[$index]['fakeable']) {
                    continue;
                }
                $row['delegate_profiles'][$entry['iso']] = ['type' => $entry['id'], 'quality_levels' => $rows[$index]['quality_levels'], 'control_applicability' => $rows[$index]['control_applicability'], 'source_reference' => $rows[$index]['source_reference']];
            }
        }
        unset($row);

        return [
            'schema_version' => 1,
            'review_basis' => 'Current native implementations and their source references. Each profile states its construction subset, evidence grades and assignment limitations.',
            'guarantee_boundary' => 'Parser acceptance, Faker construction and issuer assignment/status are distinct. No generated string is guaranteed issued, unissued, reserved, unique, fictional, associated with a real holder or currently registered. Each assignment boolean is a guarantee flag; false means no guarantee, not a negative status observation.',
            'rows' => $rows,
        ];
    }

    public function render(): string
    {
        return json_encode($this->build(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    public function renderGuide(): string
    {
        $rows = $this->build()['rows'];
        $count = count(array_filter($rows, static fn (array $row): bool => $row['fakeable']));
        $lines = [sprintf('%d registered identifiers: **%d Fakers**, **%d validator-only**. Levels describe construction; rule grades remain separate.', count($rows), $count, count($rows) - $count), '', '| Stable ID | Construction levels | Control scope | Subset / missing capability | Evidence |', '|---|---|---|---|---|'];
        foreach ($rows as $row) {
            $description = $row['fakeable'] ? $row['construction_subset'] : (string) $row['missing_generation_reason'];
            $levels = $row['quality_levels'] === [] ? '—' : implode(' + ', $row['quality_levels']);
            $lines[] = sprintf('| `%s` | %s | %s | %s | [Source](%s) |', $row['id'], $levels, $row['control_applicability'], str_replace('|', '\\|', $description), substr($row['source_reference'], strlen('docs/reference/')));
        }

        return implode("\n", $lines);
    }

    /** @param Policy $policy
     * @return list<string>
     */
    private function levels(array $policy): array
    {
        if ($policy['id'] === 'eu.vat') {
            return ['DELEGATED'];
        }
        $levels = [];
        foreach ($policy['formation_rules'] as $rule) {
            if ($rule['evidence_grade'] === 'SOURCED') {
                $levels[] = 'SOURCE_CONSTRAINED';
                break;
            }
        }
        if ($policy['control_rules'] !== []) {
            $levels[] = 'CONTROL_CONSTRAINED';
        }

        return $levels === [] ? ['LEXICAL_ONLY'] : $levels;
    }

    private function clockDetails(string $policy): string
    {
        return match ($policy) {
            'IGNORED' => 'Supplied or omitted now is ignored without inspecting it or reading a clock.',
            'CIVIL_DATE' => 'Written civil date is normalized to UTC midnight; nonfuture supported dates only. Omitted now uses current UTC day; explicit birthDate skips its draw.',
            'CIVIL_DATE_DRAW' => 'The written reference day bounds the generated date. Omitted now uses the current UTC day.',
            'AGE_WINDOW' => 'Written civil date/reference is normalized to UTC midnight. Explicit birthDate overrides validated age bounds; default age window 0..100. Omitted now uses current UTC day.',
            'REFERENCE_YEAR' => 'Reference civil year bounds registrationYear; omitted year defaults to reference year. The clock is inspected even with explicit registrationYear.',
            'REFERENCE_YEAR_UNLESS_EXPLICIT' => 'Omitted year defaults to reference civil year; explicit year 0000..9999 ignores now entirely.',
            'DELEGATED' => 'Seed/now forwarded unchanged to selected national Faker and parser; DE default ignores now, while date-bearing delegates can depend on it.',
            'NOT_APPLICABLE' => 'No Faker or generation clock contract.',
            default => throw new RuntimeException('Unknown Faker quality clock policy.'),
        };
    }

    /** @return list<Policy> */
    private function policies(): array
    {
        $bytes = @file_get_contents($this->sourcePath ?? __DIR__.'/../../resources/registry/faker-quality.json');
        if ($bytes === false) {
            throw new RuntimeException('Cannot read reviewed Faker quality policies.');
        }
        $data = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($data) || ($data['schema_version'] ?? null) !== 1 || ! is_array($data['rows'] ?? null) || ! array_is_list($data['rows']) || $data['rows'] === []) {
            throw new RuntimeException('Invalid Faker quality source schema or empty population.');
        }
        $policies = [];
        foreach ($data['rows'] as $row) {
            if (! is_array($row)) {
                throw new RuntimeException('Invalid Faker quality policy row.');
            }
            $formations = $this->rules($row['formation_rules'] ?? null);
            $controls = $this->rules($row['control_rules'] ?? null);
            if (! is_array($row['limitations'] ?? null) || ! array_is_list($row['limitations'])) {
                throw new RuntimeException('Invalid Faker quality limitations.');
            }
            $limitations = [];
            foreach ($row['limitations'] as $limitation) {
                if (! is_string($limitation)) {
                    throw new RuntimeException('Invalid Faker quality limitation.');
                }
                $limitations[] = $limitation;
            }
            if (! array_key_exists('missing_generation_reason', $row) || ($row['missing_generation_reason'] !== null && (! is_string($row['missing_generation_reason']) || $row['missing_generation_reason'] === ''))) {
                throw new RuntimeException('Invalid Faker quality availability reason.');
            }
            $controlApplicability = $this->text($row, 'control_applicability');
            if (! in_array($controlApplicability, ['ALL', 'CONDITIONAL', 'NONE', 'UNKNOWN', 'DELEGATED'], true)) {
                throw new RuntimeException('Invalid Faker quality control scope.');
            }
            $policies[] = ['id' => $this->text($row, 'id'), 'source_reference' => $this->text($row, 'source_reference'), 'lexical_contract' => $this->text($row, 'lexical_contract'), 'construction_subset' => $this->text($row, 'construction_subset'), 'formation_rules' => $formations, 'control_rules' => $controls, 'control_applicability' => $controlApplicability, 'clock_policy' => $this->text($row, 'clock_policy'), 'local_draws' => $this->text($row, 'local_draws'), 'limitations' => $limitations, 'missing_generation_reason' => $row['missing_generation_reason']];
        }

        return $policies;
    }

    /** @return list<Rule> */
    private function rules(mixed $rules): array
    {
        if (! is_array($rules) || ! array_is_list($rules)) {
            throw new RuntimeException('Invalid Faker quality rules.');
        }
        $result = [];
        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                throw new RuntimeException('Invalid Faker quality rule.');
            }
            $grade = $this->text($rule, 'evidence_grade');
            if (! in_array($grade, ['SOURCED', 'CORROBORATED', 'UNSOURCED'], true)) {
                throw new RuntimeException('Unknown Faker quality rule grade.');
            }
            $result[] = ['rule' => $this->text($rule, 'rule'), 'evidence_grade' => $grade, 'source' => $this->text($rule, 'source'), 'scope' => $this->text($rule, 'scope')];
        }

        return $result;
    }

    /** @param array<array-key, mixed> $row */
    private function text(array $row, string $field): string
    {
        $value = $row[$field] ?? null;
        if (! is_string($value) || $value === '') {
            throw new RuntimeException('Missing or invalid Faker quality field: '.$field);
        }

        return $value;
    }
}

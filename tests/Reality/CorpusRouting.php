<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Stdnum\BE\Vat;

/**
 * Where every reality corpus goes, and what the probes did with it during one run.
 *
 * The lists are written by hand. Lists derived from the files or from the approved selectors
 * would lose a misplaced file or a missing selector together with the expectation.
 *
 * `tests/Differential/corpora` is a different kind of folder. It holds constructed input for
 * `bin/differential`, which no authority can confirm.
 */
final class CorpusRouting
{
    /** Files that a live probe asks an authority about. */
    public const array PROBED = [
        'VIES' => [
            'at-vat-issued.json', 'be-vat-issued.json', 'bg-vat-issued.json',
            'cy-vat-issued.json', 'cz-vat-issued.json', 'de-vat-issued.json',
            'dk-vat-issued.json', 'dk-vat-se-numbers-issued.json', 'ee-vat-issued.json',
            'es-vat-issued.json', 'fi-vat-issued.json', 'fr-vat-issued.json',
            'gr-vat-issued.json', 'hr-vat-issued.json', 'hu-vat-issued.json',
            'ie-vat-issued.json', 'it-vat-issued.json', 'lt-vat-issued.json',
            'lu-vat-issued.json', 'lv-vat-issued.json', 'lv-vat-register-issued.json',
            'mt-vat-issued.json', 'nl-vat-issued.json', 'pl-vat-issued.json',
            'pt-vat-issued.json', 'ro-vat-issued.json', 'se-vat-issued.json',
            'si-vat-issued.json', 'sk-vat-issued.json',
        ],
        'KBO' => ['be-vat-structurally-invalid.json'],
    ];

    /** Files that are only replayed against the parser, by the reason why no probe asks about them. */
    public const array OFFLINE = [
        'VIES does not cover the country.' => [
            'ad-nrt-issued.json', 'ba-vat-issued.json', 'bh-vat-issued.json', 'ca-qst-issued.json',
            'eg-tn-issued.json', 'fo-vn-issued.json', 'gb-vat-issued.json', 'in-gstin-issued.json',
            'is-vsk-issued.json', 'jp-invoice-registration-number-issued.json', 'no-vat-issued.json',
            'om-vatin-issued.json', 'za-vat-issued.json',
        ],
        'The project has no probe for the register.' => [
            'ao-nif-issued.json', 'au-abn-issued.json', 'au-acn-issued.json', 'au-arbn-issued.json',
            'br-cnpj-issued.json', 'cz-ico-issued.json', 'ee-registrikood-issued.json', 'fi-ytunnus-issued.json',
            'fr-siren-issued.json', 'fr-siret-issued.json', 'gb-company-number-issued.json', 'global-isin-issued.json',
            'global-lei-issued.json', 'lu-legal-matricule-issued.json', 'no-organisasjonsnummer-issued.json',
            'pl-regon-issued.json', 'se-orgnr-issued.json', 'si-maticna-issued.json', 'us-ein-issued.json',
        ],
        'Official test numbers are never assigned.' => [
            'se-personnummer-issued.json', 'se-samordningsnummer-issued.json',
        ],
    ];

    /** @var array<string, int> Values that a probe asked about, by file. */
    private array $asked = [];

    /** @var array<string, int> Values that an authority answered for, by file. */
    private array $answered = [];

    /**
     * Every difference between the lists, the files and the selection of each probe.
     * A problem names files and counts, never a value.
     *
     * @return list<string>
     */
    public static function problems(?string $tests = null): array
    {
        $tests ??= dirname(__DIR__);
        $folder = $tests.'/Reality/corpora/';
        $problems = $found = [];
        /** @var SplFileInfo $entry */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tests, FilesystemIterator::SKIP_DOTS)) as $entry) {
            $path = $entry->getPathname();
            if (str_starts_with($path, $folder)) {
                $found[] = substr($path, strlen($folder));
            } elseif ($entry->getExtension() === 'json' && str_contains((string) file_get_contents($path), '"expectation"')) {
                $problems[] = substr($path, strlen($tests) + 1).' is a reality corpus outside Reality/corpora.';
            }
        }

        $declared = array_merge(...array_values(self::PROBED), ...array_values(self::OFFLINE));
        foreach (array_diff_key($declared, array_unique($declared)) as $file) {
            $problems[] = "{$file} is declared more than once.";
        }
        foreach (array_diff($declared, $found) as $file) {
            $problems[] = "{$file} is declared but missing.";
        }
        foreach (array_diff($found, $declared, ['README.md']) as $file) {
            $problems[] = "{$file} is not declared. List it with its probe or with the reason why none asks about it.";
        }

        $corpora = RealityCorpus::all($folder);
        $selected = [
            'VIES' => VatRealityRouting::partition($corpora)['vies'],
            'KBO' => array_filter($corpora, static fn (RealityCorpus $corpus): bool => $corpus->identifier === Vat::class
                && $corpus->expectation === RealityCorpus::EXPECT_STRUCTURALLY_INVALID),
        ];
        foreach ($selected as $probe => $selection) {
            $names = array_map(self::name(...), $selection);
            foreach (array_diff(array_intersect(self::PROBED[$probe], $found), $names) as $file) {
                $problems[] = "{$file} is declared for {$probe}, but the probe does not select it.";
            }
            foreach (array_diff($names, self::PROBED[$probe]) as $file) {
                $problems[] = "{$file} is selected for {$probe}, but not declared for it.";
            }
        }

        $owners = [];
        foreach ($corpora as $corpus) {
            $name = self::name($corpus);
            $repeated = [];
            foreach ($corpus->values as $value) {
                $owner = $owners[$corpus->identifier][$value] ?? null;
                if ($owner !== null) {
                    $repeated[$owner] = ($repeated[$owner] ?? 0) + 1;
                }
                $owners[$corpus->identifier][$value] ??= $name;
            }
            foreach ($repeated as $owner => $count) {
                $problems[] = "{$name} repeats values of {$owner}: {$count}.";
            }
        }

        return $problems;
    }

    /** Count a verdict as the probe returns it. A probe that exists but never ran stays at zero. */
    public function record(RealityCorpus $corpus, RealityVerdict $verdict): RealityVerdict
    {
        $file = self::name($corpus);
        $unanswered = $verdict === RealityVerdict::Indeterminate || $verdict === RealityVerdict::InvalidResponse;
        $this->asked[$file] = ($this->asked[$file] ?? 0) + 1;
        $this->answered[$file] = ($this->answered[$file] ?? 0) + ($unanswered ? 0 : 1);

        return $verdict;
    }

    /** @return list<string> The files with a probe, the files on which it ran and the files without one. */
    public function report(): array
    {
        $lines = [];
        foreach (self::PROBED as $probe => $files) {
            $asked = array_intersect_key($this->asked, array_flip($files));
            $answered = array_intersect_key($this->answered, $asked);
            $lines[] = sprintf(
                'Corpus routing: %s probe exists for files=%d ran-on=%d; values asked=%d answered=%d.',
                $probe,
                count($files),
                count($asked),
                array_sum($asked),
                array_sum($answered),
            );
        }
        foreach (self::OFFLINE as $reason => $files) {
            $lines[] = sprintf('Corpus routing: no probe for files=%d. %s', count($files), $reason);
        }

        return $lines;
    }

    private static function name(RealityCorpus $corpus): string
    {
        return basename((string) $corpus->file);
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Registry;
use Stdnum\Tests\Reality\CorpusRouting;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityVerdict;

/** Run a check against a private copy of the corpora, after damaging that copy. */
function withDamagedCorpora(Closure $damage, Closure $check): void
{
    $tests = sys_get_temp_dir().'/stdnum-corpora-'.bin2hex(random_bytes(6));
    $corpora = $tests.'/Reality/corpora';
    try {
        mkdir($corpora, 0o700, true);
        foreach (glob(__DIR__.'/corpora/*') ?: [] as $file) {
            copy($file, $corpora.'/'.basename($file));
        }
        expect(CorpusRouting::problems($tests))->toBe([]);
        $damage($corpora);
        $check($tests);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tests, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($tests);
    }
}

/** @param  Closure(array<string, mixed>): array<string, mixed>  $change */
function rewriteCorpus(string $file, Closure $change): void
{
    $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    file_put_contents($file, json_encode($change($data), JSON_THROW_ON_ERROR));
}

it('sends every corpus to a probe or gives the reason why none asks about it', function (): void {
    $problems = CorpusRouting::problems();
    expect($problems)->toBe([], implode(' ', $problems));
});

it('reports a corpus that would silently miss its probe', function (Closure $damage, array $problems): void {
    withDamagedCorpora($damage, static function (string $tests) use ($problems): void {
        expect(CorpusRouting::problems($tests))->toBe($problems);
    });
})->with([
    'removed' => [
        static function (string $corpora): void {
            unlink($corpora.'/cz-ico-issued.json');
        },
        ['cz-ico-issued.json is declared but missing.'],
    ],
    'moved to a subfolder' => [
        static function (string $corpora): void {
            mkdir($corpora.'/eu');
            rename($corpora.'/de-vat-issued.json', $corpora.'/eu/de-vat-issued.json');
        },
        [
            'de-vat-issued.json is declared but missing.',
            'eu/de-vat-issued.json is not declared. List it with its probe or with the reason why none asks about it.',
        ],
    ],
    'added outside the folder' => [
        static function (string $corpora): void {
            copy($corpora.'/cz-ico-issued.json', dirname($corpora).'/cz-ico-extra.json');
        },
        ['Reality/cz-ico-extra.json is a reality corpus outside Reality/corpora.'],
    ],
    'copied under another name' => [
        static function (string $corpora): void {
            copy($corpora.'/cz-ico-issued.json', $corpora.'/cz-ico-issued-2.json');
        },
        [
            'cz-ico-issued-2.json is not declared. List it with its probe or with the reason why none asks about it.',
            'cz-ico-issued.json repeats values of cz-ico-issued-2.json: 1.',
        ],
    ],
    'filled with the values of its sibling' => [
        static function (string $corpora): void {
            $sibling = json_decode((string) file_get_contents($corpora.'/lv-vat-issued.json'), true, 512, JSON_THROW_ON_ERROR);
            rewriteCorpus($corpora.'/lv-vat-register-issued.json', static fn (array $data): array => ['values' => $sibling['values']] + $data);
        },
        ['lv-vat-register-issued.json repeats values of lv-vat-issued.json: 2.'],
    ],
    'no longer marked as issued' => [
        static function (string $corpora): void {
            rewriteCorpus($corpora.'/hu-vat-issued.json', static fn (array $data): array => ['expectation' => RealityCorpus::EXPECT_WELL_FORMED] + $data);
        },
        ['hu-vat-issued.json is declared for VIES, but the probe does not select it.'],
    ],
    'marked as issued by mistake' => [
        static function (string $corpora): void {
            rewriteCorpus($corpora.'/be-vat-structurally-invalid.json', static fn (array $data): array => ['expectation' => RealityCorpus::EXPECT_ISSUED] + $data);
        },
        [
            'be-vat-structurally-invalid.json is selected for VIES, but not declared for it.',
            'be-vat-structurally-invalid.json is declared for KBO, but the probe does not select it.',
        ],
    ],
]);

it('refuses a corpus from an unknown country', function (): void {
    withDamagedCorpora(
        static fn (string $corpora) => rewriteCorpus($corpora.'/de-vat-issued.json', static fn (array $data): array => ['country' => 'XX'] + $data),
        static function (string $tests): void {
            expect(fn () => CorpusRouting::problems($tests))->toThrow(RuntimeException::class, 'declares country "XX", which is not an ISO 3166-1 country');
        },
    );
});

it('ends the command with 1 only when a corpus is missing or one of its numbers is refused', function (Closure $damage, int $exit, string $expected): void {
    withDamagedCorpora($damage, static function (string $tests) use ($exit, $expected): void {
        // Both classes look for the corpora beside their own file.
        $load = '<?php';
        foreach (['RealityCorpus', 'CorpusRouting'] as $class) {
            copy(__DIR__."/{$class}.php", "{$tests}/Reality/{$class}.php");
            $load .= " require __DIR__.'/Reality/{$class}.php';";
        }
        file_put_contents($tests.'/load.php', $load);
        // Without --live the command asks no authority.
        $command = [PHP_BINARY, '-d', 'auto_prepend_file='.$tests.'/load.php', dirname(__DIR__, 2).'/bin/reality-check'];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        expect(proc_close($process))->toBe($exit, $output)
            ->and($output)->toContain($expected);
    });
})->with([
    'complete corpora' => [
        static function (): void {
        },
        0,
        'the library agrees with all',
    ],
    'a refused number' => [
        static function (string $corpora): void {
            rewriteCorpus($corpora.'/de-vat-issued.json', static fn (array $data): array => ['values' => ['122265873']] + $data);
        },
        1,
        'Offline replay disagreement with committed authority evidence.',
    ],
    'a missing corpus' => [
        static function (string $corpora): void {
            unlink($corpora.'/cz-ico-issued.json');
        },
        1,
        'REALITY GATE FAILED — cz-ico-issued.json is declared but missing.',
    ],
]);

it('reports a VAT type that lost its approved selector', function (): void {
    $entries = Registry::all();
    foreach ($entries as $index => $entry) {
        if ($entry['id'] === 'de.vat') {
            $entries[$index]['id'] = 'de.other_vat';
        }
    }
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, $entries);

    expect(CorpusRouting::problems())->toBe(['de-vat-issued.json is declared for VIES, but the probe does not select it.']);
});

it('tells a probe that exists from a probe that ran', function (): void {
    $routing = new CorpusRouting();
    expect($routing->report())->toBe([
        'Corpus routing: VIES probe exists for files=29 ran-on=0; values asked=0 answered=0.',
        'Corpus routing: KBO probe exists for files=1 ran-on=0; values asked=0 answered=0.',
        'Corpus routing: no probe for files=13. VIES does not cover the country.',
        'Corpus routing: no probe for files=19. The project has no probe for the register.',
        'Corpus routing: no probe for files=2. Official test numbers are never assigned.',
    ]);

    [$german] = RealityCorpus::forIdentifier(Stdnum\DE\Vat::class);
    [$french] = RealityCorpus::forIdentifier(Stdnum\FR\Vat::class);
    expect($routing->record($german, RealityVerdict::Valid))->toBe(RealityVerdict::Valid);
    $routing->record($german, RealityVerdict::Unassigned);
    $routing->record($german, RealityVerdict::Indeterminate);
    $routing->record($french, RealityVerdict::InvalidResponse);

    expect($routing->report()[0])->toBe('Corpus routing: VIES probe exists for files=29 ran-on=2; values asked=4 answered=2.')
        ->and($routing->report()[1])->toBe('Corpus routing: KBO probe exists for files=1 ran-on=0; values asked=0 answered=0.');
});

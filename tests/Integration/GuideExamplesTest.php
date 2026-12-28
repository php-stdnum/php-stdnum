<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/** @return list<string> The README and the guides, relative to the root of the repository. */
function guidePages(): array
{
    $root = dirname(__DIR__, 2);
    $paths = [$root.'/README.md', ...glob($root.'/docs/guide/*.md'), ...glob($root.'/docs/integrations/*.md'), ...glob($root.'/docs/reference/*.md')];

    return array_map(static fn (string $path): string => substr($path, strlen($root) + 1), $paths);
}

/** @return array<int, string> The complete programs of a page that run in a development checkout, by line number. */
function guidePrograms(string $page): array
{
    $text = (string) file_get_contents(dirname(__DIR__, 2).'/'.$page);
    preg_match_all('/^```php\n(<\?php\n.*?)^```/ms', $text, $blocks, PREG_OFFSET_CAPTURE);
    $missing = ['Doctrine\\ORM\\', 'Faker\\', 'Stdnum\\Online\\', "'titles.csv'", "'vendor/php-stdnum/"];
    $programs = [];
    foreach ($blocks[1] as [$code, $offset]) {
        if (str_contains($code, "__DIR__.'/vendor/autoload.php'") && str_replace($missing, '', $code) === $code) {
            $programs[substr_count($text, "\n", 0, $offset) + 1] = $code;
        }
    }

    return $programs;
}

// Readers paste the examples into their own files. Below a namespace PHP finds a class only through an import or a
// leading backslash. The test reports errors, warnings and deprecations. It does not compare the output.
it('runs the examples of a page below a namespace', function (string $page): void {
    $command = [PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-d', 'log_errors=0'];
    foreach (guidePrograms($page) as $line => $code) {
        $process = proc_open($command, [['pipe', 'r'], ['null'], ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        // The empty lines give PHP the line numbers of the page.
        fwrite($pipes[0], '<?php'.str_repeat("\n", $line - 1).'namespace App;'.substr($code, strlen('<?php')));
        fclose($pipes[0]);
        $messages = stream_get_contents($pipes[2]);

        expect([proc_close($process), $messages])->toBe([0, ''], "$page:$line");
    }
})->with(fn (): array => array_values(array_filter(guidePages(), static fn (string $page): bool => guidePrograms($page) !== [])));

// Every program loads the autoloader once. A new number means that a new example needs another package, or that
// guidePrograms() no longer recognizes a program, for example because of a space after the opening fence.
it('leaves out only the programs that need another package or file', function (): void {
    $left = [];
    foreach (guidePages() as $page) {
        $text = (string) file_get_contents(dirname(__DIR__, 2).'/'.$page);
        $left[$page] = preg_match_all('/require.*autoload\.php/', $text) - count(guidePrograms($page));
    }

    expect(array_filter($left))->toBe([
        'README.md' => 1,
        'docs/guide/online-verification.md' => 1,
        'docs/guide/usage.md' => 1,
        'docs/integrations/doctrine.md' => 1,
        'docs/integrations/fakerphp.md' => 3,
        'docs/integrations/symfony.md' => 1,
    ]);
});

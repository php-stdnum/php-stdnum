<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/** @return array{int, string} The exit status and output of the command that the release workflow runs. */
function releaseNotes(string $version, string $changelog): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'changelog');
    file_put_contents($file, $changelog);
    $command = [PHP_BINARY, dirname(__DIR__, 2).'/bin/release-notes.php', $version, $file];
    exec(implode(' ', array_map(escapeshellarg(...), $command)).' 2>&1', $output, $status);
    unlink($file);

    return [$status, implode("\n", $output)];
}

it('has publishable notes for every dated version', function (): void {
    $changelog = (string) file_get_contents(dirname(__DIR__, 2).'/CHANGELOG.md');
    expect(preg_match_all('/^## \[(?!Unreleased\])([^\]]+)\]/m', $changelog, $versions))->toBeGreaterThan(0);
    foreach ($versions[1] as $version) {
        [$status, $notes] = releaseNotes($version, $changelog);
        expect($status)->toBe(0, $notes)
            ->and($notes)->toStartWith('## ['.$version.'] - ');
    }
});

it('prints exactly the section for the requested version', function (string $notes, string $mark = ''): void {
    $section = "## [1.2.0] - 2028-02-29".$mark."\n\n".$notes;
    $changelog = "# Changelog\n\n## [Unreleased]\n\n- Later.\n\n".$section."\n\n## [1.1.0] - 2027-01-01\n\n- Earlier.\n";

    expect(releaseNotes('1.2.0', $changelog))->toBe([0, $section."\n"])
        ->and(releaseNotes('1.2.0', str_replace("\n", "\r\n", $changelog)))->toBe([0, $section."\n"]);
})->with([
    'list' => ["### Added\n\n- A new type."],
    'paragraph' => ['This release changes documentation only.'],
    'yanked' => ["### Fixed\n\n- A correction.", ' [YANKED]'],
]);

it('refuses a section that is not ready to publish', function (string $section, string $reason): void {
    $changelog = "# Changelog\n\n## [Unreleased]\n\n- Later.\n\n".$section."\n## [1.1.0] - 2027-01-01\n\n- Earlier.\n\n[1.2.0]: https://example.org\n";
    [$status, $output] = releaseNotes('1.2.0', $changelog);

    expect($status)->toBe(1)
        ->and($output)->toContain($reason)
        ->and($output)->not->toContain('- Earlier.');
})->with([
    'missing' => ['', 'no dated section'],
    'without a date' => ["## [1.2.0]\n\n- Note.\n", 'no dated section'],
    'another version' => ["## [1.2.0-rc.1] - 2028-02-29\n\n- Note.\n", 'no dated section'],
    'date placeholder' => ["## [1.2.0] - YYYY-MM-DD\n\n- Note.\n", 'real release date'],
    'impossible date' => ["## [1.2.0] - 2027-02-29\n\n- Note.\n", 'real release date'],
    'day before the year' => ["## [1.2.0] - 01-02-2028\n\n- Note.\n", 'real release date'],
    'empty' => ["## [1.2.0] - 2028-02-29\n", 'has no notes'],
    'only headings and links' => ["## [1.2.0] - 2028-02-29\n\n### Added\n\n[docs]: https://example.org\n", 'has no notes'],
    'only a comment and an empty bullet' => ["## [1.2.0] - 2028-02-29\n\n<!-- Write\nthe notes. -->\n\n- \n", 'has no notes'],
]);

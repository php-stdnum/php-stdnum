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
    $changelog = "# Changelog\n\n## [Unreleased]\n\n- Later.\n\n".$section."\n\n## [1.1.0] - 2027-01-01\n\n- Earlier.\n\n```\ncomposer update\n```\n";

    expect(releaseNotes('1.2.0', $changelog))->toBe([0, $section."\n"])
        ->and(releaseNotes('1.2.0', str_replace("\n", "\r\n", $changelog)))->toBe([0, $section."\n"]);
})->with([
    'comment containing a heading' => ["- Start.\n<!--\n## [Demo]\n-->\n- End."],
    'comment containing a duplicate' => ["<!--\n## [1.2.0] - 2027-01-01\n-->\n- End."],
    'comment markers in code' => ["```html\n<!--\n```\n- End."],
    'fence in a comment' => ["<!--\n```\n-->\n- End."],
    'list' => ["### Added\n\n- A new type."],
    'paragraph' => ['This release changes documentation only.'],
    'yanked' => ["### Fixed\n\n- A correction.", ' [YANKED]'],
    'version heading in a code block' => ["- A sample.\n\n```md\n## [1.1.0] - 2027-01-01\n```\n\n- A note after it."],
    'code block inside a longer one' => ["~~~~\n~~~\n## [1.2.0] - 2028-02-29\n~~~\n~~~~\n\n- A note after it."],
    'code block that starts a list item' => ["- ```sh\n  composer update\n  ```\n- A note after it."],
    'code block that starts a numbered item' => ["1. ```sh\n   composer update\n   ```\n2. A note after it."],
    'inline code at the start of a line' => ["```composer update``` installs it."],
    'text about a placeholder' => ["- Todo lists no longer count.\n- Remove the TODO.\n\n```php\n// TODO\n```"],
]);

it('refuses a section that is not ready to publish', function (string $section, string $reason): void {
    $changelog = "# Changelog\n\n## [Unreleased]\n\n- Later.\n\n".$section."\n## [1.1.0] - 2027-01-01\n\n- Earlier.\n\n[1.2.0]: https://example.org\n";
    [$status, $output] = releaseNotes('1.2.0', $changelog);

    expect($status)->toBe(1)
        ->and($output)->toContain($reason)
        ->and($output)->not->toContain('- Earlier.');
})->with([
    'ambiguous boundary' => ["## [1.2.0] - 2028-02-29\n- A note.\n## [Demo]\n- End.", 'Unexpected section'],
    'markup without text' => ["## [1.2.0] - 2028-02-29\n<br>\n", 'has no notes'],
    'duplicate' => ["## [1.2.0] - 2028-02-29\n- A note.\n## [1.2.0] - 2028-02-28\n- Another note.", 'more than one section'],
    'unclosed comment' => ["## [1.2.0] - 2028-02-29\n- A note.\n<!--", 'Unclosed'],
    'unclosed fence' => ["## [1.2.0] - 2028-02-29\n- A note.\n```md", 'Unclosed'],
    'only an indented heading' => ["## [1.2.0] - 2028-02-29\n  ### Added", 'has no notes'],
    'only a list marker' => ["## [1.2.0] - 2028-02-29\n1. <!-- Empty -->", 'has no notes'],
    'only formatting' => ["## [1.2.0] - 2028-02-29\n> ### Added\n- ** **\n---", 'has no notes'],
    'missing' => ['', 'no dated section'],
    'without a date' => ["## [1.2.0]\n\n- Note.\n", 'no dated section'],
    'another version' => ["## [1.2.0-rc.1] - 2028-02-29\n\n- Note.\n", 'no dated section'],
    'date placeholder' => ["## [1.2.0] - YYYY-MM-DD\n\n- Note.\n", 'real release date'],
    'impossible date' => ["## [1.2.0] - 2027-02-29\n\n- Note.\n", 'real release date'],
    'day before the year' => ["## [1.2.0] - 01-02-2028\n\n- Note.\n", 'real release date'],
    'empty' => ["## [1.2.0] - 2028-02-29\n", 'has no notes'],
    'only headings and links' => ["## [1.2.0] - 2028-02-29\n\n### Added\n\n[docs]: https://example.org\n", 'has no notes'],
    'only a comment and an empty bullet' => ["## [1.2.0] - 2028-02-29\n\n<!-- Write\nthe notes. -->\n\n- \n", 'has no notes'],
    'only a placeholder' => ["## [1.2.0] - 2028-02-29\n\n### Added\n\n- TODO\n", 'placeholder line'],
    'a placeholder after a note' => ["## [1.2.0] - 2028-02-29\n\n- Note.\n- **tbd**.\n", 'placeholder line'],
    'a numbered placeholder' => ["## [1.2.0] - 2028-02-29\n\n1. Note.\n2. TODO\n", 'placeholder line'],
]);

it('never selects Unreleased as a version', function (): void {
    [$status] = releaseNotes('Unreleased', "## [Unreleased] - 2028-02-29\n- Not published.\n");

    expect($status)->toBe(1);
});

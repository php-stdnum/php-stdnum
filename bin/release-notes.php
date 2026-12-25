<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Print the changelog section that the release workflow publishes, for example: php bin/release-notes.php 0.5.1
// Run it before tagging. Packagist publishes a pushed tag even if the workflow then fails.
$version = $argv[1] ?? '';
$changelog = str_replace("\r\n", "\n", (string) file_get_contents($argv[2] ?? __DIR__.'/../CHANGELOG.md'));
$refuse = static function (string $reason): never {
    fwrite(STDERR, $reason."\n");
    exit(1);
};

$heading = '## ['.$version.'] - ';
// A code block can show a version heading or a TODO comment. Skip it from its opening fence to its closing one.
$outsideCode = '(?s:^(?:[-*+\h]|\d+[.)])*(`{3,}|~{3,})[^`\n]*$.*?^\h*\1[`~]*\h*$)(*SKIP)(*F)|';
$sections = preg_split('/'.$outsideCode.'^(?=## \[)/m', $changelog) ?: [];
$section = current(array_filter($sections, static fn (string $text): bool => str_starts_with($text, $heading)));
if ($section === false) {
    $refuse('CHANGELOG.md has no dated section for version "'.$version.'".');
}

[$title, $notes] = explode("\n", $section."\n", 2);
$date = (string) preg_replace('/ \[YANKED\]\z/', '', substr($title, strlen($heading)));
$day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
if ($day === false || $day->format('Y-m-d') !== $date) {
    $refuse('The section for '.$version.' needs a real release date, not "'.$date.'".');
}

// Comments, subheadings, link targets and empty bullets alone are not notes.
$text = preg_replace(['/<!--.*?-->/s', '/^(?:#+ .*|\[[^\]]+\]: .*)$/m'], '', $notes);
if (preg_match('/[\p{L}\p{N}]/u', (string) $text) !== 1) {
    $refuse('The section for '.$version.' has no notes.');
}
if (preg_match('/'.$outsideCode.'^(?:\h*\d+[.)])?[^\p{L}\p{N}\n]*(?:TODO|TBD)[^\p{L}\p{N}\n]*$/miu', (string) $text) === 1) {
    $refuse('The section for '.$version.' still has a placeholder line.');
}

echo $section;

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

$versionPattern = '/^\d+\.\d+\.\d+(?:-[\w.-]+)?(?:\+[\w.-]+)?$/D';
if (! preg_match($versionPattern, $version)) {
    $refuse('Expected a release version.');
}

// Read headings outside comments and fenced examples. Keep the original lines for publication.
$section = '';
$prose = '';
$selected = false;
$fence = '';
$comment = false;
foreach (preg_split('/(?<=\n)/', $changelog) as $line) {
    $text = rtrim($line, "\n");
    if ($fence !== '') {
        if (preg_match('/^\h*'.$fence.$fence[0].'*\h*$/D', $text)) {
            $fence = '';
        }
        $text = '';
    } elseif (! $comment && preg_match('/^(?:[-*+\h]|\d+[.)])*(`{3,}|~{3,})[^`]*$/D', $text, $match)) {
        $fence = $match[1];
        $text = '';
    } elseif (! $comment && preg_match('/^## \[([^\]]+)\](.*)$/D', $text, $match)) {
        if ($match[1] !== 'Unreleased' && ! preg_match($versionPattern, $match[1])) {
            $refuse('Unexpected section heading in CHANGELOG.md.');
        }
        $selected = $match[1] === $version;
        if (! $selected) {
            continue;
        }
        if ($section !== '') {
            $refuse('CHANGELOG.md contains more than one section for '.$version.'.');
        }
        if (! str_starts_with($match[2], ' - ')) {
            $refuse('CHANGELOG.md has no dated section for '.$version.'.');
        }
        $date = (string) preg_replace('/ \[YANKED\]\z/', '', substr($match[2], 3));
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $refuse('The section for '.$version.' needs a real release date.');
        }
        $section = $line;

        continue;
    } else {
        $visible = '';
        while (($position = strpos($text, $comment ? '-->' : '<!--')) !== false) {
            if (! $comment) {
                $visible .= substr($text, 0, $position);
            }
            $text = substr($text, $position + ($comment ? 3 : 4));
            $comment = ! $comment;
        }
        $text = $visible.($comment ? '' : $text);
    }

    if ($selected) {
        $section .= $line;
        // A subheading, link target or empty list marker is not a release note.
        $text = preg_replace('/^(?:[>\h*+-]|\d+[.)]\h+)*(?:#+\h.*|\[[^\]]+\]:.*)?$/', '', strip_tags($text));
        $prose .= $text."\n";
    }
}

if ($comment || $fence !== '') {
    $refuse('Unclosed comment or code block in CHANGELOG.md.');
}
if ($section === '') {
    $refuse('CHANGELOG.md has no dated section for '.$version.'.');
}
if (preg_match('/[\p{L}\p{N}]/u', $prose) !== 1) {
    $refuse('The section for '.$version.' has no notes.');
}
if (preg_match('/^(?:\h*\d+[.)])?[^\p{L}\p{N}\n]*(?:TODO|TBD)[^\p{L}\p{N}\n]*$/miu', $prose) === 1) {
    $refuse('The section for '.$version.' still has a placeholder line.');
}

echo $section;

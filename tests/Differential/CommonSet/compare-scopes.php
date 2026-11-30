<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Physical paired regional/customs and global/banking observations. All scopes
// exist in both actual complete Registries; original payloads are retained.
$root = realpath($argv[1] ?? '');
$input = $argv[2] ?? '';
$output = $argv[3] ?? '';
$role = $argv[4] ?? '';
if ($root === false || ! is_file($input) || $output === '' || ! in_array($role, ['base', 'head'], true)) {
    throw new RuntimeException('Provide physical source, complete corpus, gzip output, and arm role.');
}
require $root.'/vendor/autoload.php';
$corpus = json_decode(file_get_contents($input), true, flags: JSON_THROW_ON_ERROR);
if (! is_array($corpus) || ! array_is_list($corpus) || $corpus === []
    || count(array_filter($corpus, 'is_string')) !== count($corpus)
    || count(array_unique($corpus, SORT_STRING)) !== count($corpus)) {
    throw new RuntimeException('The scoped input population is absent or incomplete.');
}
$entries = Stdnum\Registry\Registry::all();
$classes = array_column($entries, 'class');
if ($classes === [] || count(array_unique($classes)) !== count($classes)) {
    throw new RuntimeException('The scoped registry is empty or contains duplicate classes.');
}
$paths = [];
foreach ($entries as $entry) {
    $path = realpath((new ReflectionClass($entry['class']))->getFileName());
    if ($path === false || ! str_starts_with($path, $root.'/src/')) {
        throw new RuntimeException('A scoped identifier resolves outside its own source.');
    }
    $paths[$entry['class']] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
}
$scopes = [
    'country:EU' => Stdnum\Detection\Scope::country(Stdnum\Iso::EU),
    'country:GB' => Stdnum\Detection\Scope::country(Stdnum\Iso::GB),
    'country:RO' => Stdnum\Detection\Scope::country(Stdnum\Iso::RO),
    'region:eu' => Stdnum\Detection\Scope::region(Stdnum\Region::EU),
    'region:eea' => Stdnum\Detection\Scope::region(Stdnum\Region::EEA),
    'region:schengen' => Stdnum\Detection\Scope::region(Stdnum\Region::Schengen),
];
$customs = Stdnum\Kind::tryFrom('customs');
$scopes['kind:customs'] = $customs === null ? null : Stdnum\Detection\Scope::kind($customs);
$scopes['of:customs:eu'] = $customs === null ? null : Stdnum\Detection\Scope::of($customs, Stdnum\Region::EU);
$scopes['global'] = Stdnum\Detection\Scope::global();
$scopes['kind:bank'] = Stdnum\Detection\Scope::kind(Stdnum\Kind::Bank);
$stream = gzopen($output, 'wb6');
if ($stream === false) {
    throw new RuntimeException('Cannot open scoped capture.');
}
$write = static function (array $row) use ($stream): void {
    $bytes = json_encode($row, JSON_THROW_ON_ERROR)."\n";
    if (gzwrite($stream, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('A scoped capture write was incomplete.');
    }
};
$detector = new Stdnum\Detection\Detector();
$now = new DateTimeImmutable('2026-06-15 12:00:00 UTC');
$count = 0;
foreach ($scopes as $label => $scope) {
    $write(['resolve', $label, $scope === null ? null : array_column($scope->resolve(), 'class')]);
    $count++;
    foreach ($corpus as $value) {
        if ($scope === null) {
            $write(['value', $label, $value, null]);
            $count++;

            continue;
        }
        $list = $detector->detect($value, $scope, $now);
        $candidates = [];
        foreach ($list as $candidate) {
            $candidates[] = [
                'id' => $candidate->id, 'name' => $candidate->name,
                'iso' => $candidate->iso?->value, 'scheme' => $candidate->scheme()?->value,
                'kind' => $candidate->kind->value,
                'kinds' => array_map(static fn (Stdnum\Kind $kind): string => $kind->value, $candidate->kinds),
                'matchedFacet' => $candidate->matchedFacet?->value,
                'corroborations' => array_map(static fn (Stdnum\Contract\Corroboration $evidence): array => [$evidence::class, $evidence->name, $evidence->value], $candidate->corroborations),
                'confidence' => $candidate->confidence(), 'broadScan' => $candidate->broadScan,
                'parsed' => $candidate->parsed === null ? null : [$candidate->parsed::class, $candidate->parsed->compact()],
            ];
        }
        $write(['value', $label, $value, [
            'candidates' => $candidates, 'best' => $list->best()?->id,
            'top' => array_column($list->top(), 'id'), 'ambiguous' => $list->isAmbiguous(),
        ]]);
        $count++;
    }
}
if (! gzclose($stream) || $count !== count($scopes) * (count($corpus) + 1)) {
    throw new RuntimeException('The complete scoped producer did not finish.');
}
echo json_encode(['role' => $role, 'observations' => $count, 'inputs' => count($corpus),
    'registry_count' => count($entries), 'native_source_paths' => $paths,
    'scopes' => array_keys($scopes), 'capture_sha256' => hash_file('sha256', $output)], JSON_THROW_ON_ERROR), "\n";

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Source-only execution: frozen independent numeric vectors, no Composer/vendor.
use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Isan;
use Stdnum\Global\IsanFormat;
use Stdnum\Global\Visan;
use Stdnum\Global\VisanFormat;
use Stdnum\Global\VisanVersionKind;
use Stdnum\InputRejection;
use Stdnum\Kind;
use Stdnum\Registry\Registry;

$root = realpath($argv[1] ?? dirname(__DIR__, 3));
if ($root === false) {
    throw new RuntimeException('Missing native source tree.');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        require $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    }
});
$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException('ISAN independent native check failed: '.$label);
    }
};
$paths = [];
foreach ([Isan::class, Visan::class, Stdnum\Global\Internal\IsanChecksum::class, Stdnum\Global\Internal\IsanStructure::class, Registry::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $assert(is_string($path) && str_starts_with(realpath($path), $root.'/src/'), 'actual own source');
    $paths[$class] = $path;
}
$data = json_decode(file_get_contents($root.'/tests/Global/Isan/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$assert(interface_exists(Stdnum\Verification\ExistenceVerifiable::class), 'actual existence capability target');
$assert($data['schema_version'] === 1 && $data['identities'] === ['global.isan', 'global.visan'], 'numeric fixture identity');
$assert(count($data['official_examples']) === 5 && count($data['source_discrepancies']) === 4, 'source specimen populations');
$assert(array_map(count(...), $data['controls']) === ['isan' => 36, 'visan' => 36] && array_map(count(...), $data['positional']) === ['isan' => 256, 'visan' => 384], 'complete control and position populations');
$values = 0;
$forms = 0;
foreach (['isan' => Isan::class, 'visan' => Visan::class] as $key => $class) {
    $format = $key === 'isan' ? IsanFormat::class : VisanFormat::class;
    $official = array_column(array_values(array_filter($data['official_examples'], static fn (array $row): bool => $row['type'] === $key)), 'value');
    $valid = array_merge($official, array_column($data['controls'][$key], 'value'), $data['positional'][$key], $data['body_endpoints'][$key], $key === 'visan' ? array_column($data['version_boundaries'], 'value') : []);
    foreach ($valid as $raw) {
        $grouped = implode('-', str_split(substr($raw, 0, 16), 4)).'-'.$raw[16].($key === 'visan' ? '-'.substr($raw, 17, 4).'-'.substr($raw, 21, 4).'-'.$raw[25] : '');
        foreach ([$raw, strtolower($raw), $grouped, 'ISAN '.$grouped, 'isan '.strtolower($grouped), str_replace('-', ' ', $grouped), " \t\r\n\v\f".$raw."\f\v\n\r\t "] as $input) {
            $error = null;
            try {
                $number = $class::parse($input);
            } catch (Stdnum\InvalidNumberException $caught) {
                $error = $caught;
            }
            $assert($error === null, 'source-qualified checked text parses');
            $assert($number->value === $raw && $number->value() === $raw && $number->compact() === $raw, 'canonical bytes retained');
            $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'raw scalar contract');
            $assert($number->getRoot() === substr($raw, 0, 12) && $number->getEpisode() === substr($raw, 12, 4), 'opaque root and episode');
            $assert($number->format($format::Separated) === $grouped && $number->format($format::Printed) === 'ISAN '.$grouped, 'native display formats');
            $assert($number->format($format::Masked) === $raw[0].str_repeat('*', strlen($raw) - 2).$raw[-1], 'mask output');
            $assert($class::tryParse($input)?->compact() === $raw && $class::isValid($input) && $class::check($input) === null, 'nonthrowing surfaces');
            $forms++;
        }
        $values++;
    }
    foreach ($data['controls'][$key] as $row) {
        foreach (str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $control) {
            $assert($class::check(substr($row['value'], 0, -1).$control) === ($row['control'] === $control ? null : GenericInvalidReason::InvalidChecksum), 'all36 terminal controls');
            if ($key === 'visan') {
                $assert($class::check(substr_replace($row['value'], $control, 16, 1)) === ($row['value'][16] === $control ? null : GenericInvalidReason::InvalidChecksum), 'first control remains mandatory');
            }
        }
    }
    $raw = $valid[0];
    foreach (['URN:ISAN:'.$grouped, 'V-ISAN '.$grouped, 'ISAN  '.$grouped, "\0".$raw, "\u{00A0}".$raw, 'G'.substr($raw, 1), substr($raw, 0, -1).'*', str_replace('-', '--', $grouped)] as $bad) {
        $assert($class::check($bad) === GenericInvalidReason::InvalidFormat, 'strict ASCII and separator envelope');
    }
    foreach (['0', substr($raw, 0, -1), $raw.'0'] as $bad) {
        $assert($class::check($bad) === GenericInvalidReason::InvalidLength, 'checked compact exact width');
    }
    $assert($class::parse(str_repeat(' ', 128 - strlen($raw)).$raw)->compact() === $raw, 'original128 bytes accepted');
    $assert($class::check(str_repeat(' ', 129 - strlen($raw)).$raw) === InputRejection::TooLarge, 'original129 bytes refused');
    $assert($class::corroboration() === [Corroboration::Checksum], 'arithmetic corroboration only');
    $assert(! is_subclass_of($class, Stdnum\Verification\ExistenceVerifiable::class), 'no existence capability');
    foreach (['exists', 'isRegistered', 'isAssigned', 'isUnique', 'getTitle', 'getCreator', 'getCopyrightOwner', 'getStatus'] as $method) {
        $assert(! method_exists($class, $method), 'no unsupported assignment or rights claim');
    }
    $detected = (new Detector())->detect($raw, Scope::kind(Kind::AudiovisualWork));
    $assert(array_column($detected->all(), 'id') === [$class], 'typed detection keeps text widths distinct');
    $entry = Registry::resolve('global.'.$key);
    $assert($entry['class'] === $class && $entry['scheme'] === 'global' && $entry['iso'] === null && Registry::kindsOf($entry) === ['audiovisual_work'], 'global discovery identity');
}
$assert($values === 728 && $forms === 5096, 'complete numeric and form coverage');
foreach ($data['version_boundaries'] as $row) {
    $number = Visan::parse($row['value']);
    $assert($number->getVersion() === $row['version'] && $number->getVersionKind() === constant(VisanVersionKind::class.'::'.$row['kind']), 'precise version classification');
    $assert($number->getIsan()->compact() === substr($row['value'], 0, 17) && $number->compact() === $row['value'], 'retain private/zero fields and expose embedded work');
}
foreach ($data['source_discrepancies'] as $row) {
    $class = $row['type'] === 'isan' ? Isan::class : Visan::class;
    $assert($class::check($row['printed']) === GenericInvalidReason::InvalidChecksum && $class::isValid($row['computed']), 'literal source illustration adjudication');
}
foreach ([Isan::class => 'B159D8FA01240000K', Visan::class => '000000003A8D0000Z000000006'] as $class => $raw) {
    foreach (str_split($raw) as $position => $original) {
        if (in_array($position, [16, 25], true)) {
            continue;
        }
        foreach (str_split('0123456789ABCDEF') as $digit) {
            if ($digit !== $original) {
                $assert($class::check(substr_replace($raw, $digit, $position, 1)) === GenericInvalidReason::InvalidChecksum, 'all single body substitutions');
            }
        }
    }
}
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'checks' => $checks, 'structural_values' => $values, 'forms' => $forms, 'own_paths' => $paths], JSON_THROW_ON_ERROR)."\n";

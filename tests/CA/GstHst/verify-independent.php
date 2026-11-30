<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Own-source observer; expectations arrive from the independent lexical builder.
// Composer, production test vectors and the new parser generate no expected row.
$root = dirname(__DIR__, 3);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        $file = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Stdnum\CA\BusinessNumber;
use Stdnum\CA\GstHst;
use Stdnum\CA\GstHstFormat;
use Stdnum\CA\InvalidGstHstException;
use Stdnum\Contract\Fakeable;
use Stdnum\InvalidNumberException;
use Stdnum\Support\Redact;

$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException('Independent GST/HST assertion failed: '.$label);
    }
};
$payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$assert(is_array($payload) && count($payload) > 0, 'nonempty expected population');
$classes = [GstHst::class, GstHstFormat::class, InvalidGstHstException::class, BusinessNumber::class];
$paths = [];
foreach ($classes as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $expected = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    $assert($path === $expected && realpath($path) === $path, 'own physical source '.$class);
    $paths[$class] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
}
$assert(is_a(GstHst::class, Fakeable::class, true) && method_exists(GstHst::class, 'fake'), 'lexical Faker capability');
$assert(GstHst::corroboration() === [], 'no arithmetic corroboration');
$valid = 0;
foreach ($payload as $index => $row) {
    $input = $row['input'];
    $expected = $row['reason'];
    $reason = GstHst::check($input);
    $assert($reason?->value === $expected, 'reason row '.$index);
    $assert(GstHst::isValid($input) === ($expected === null), 'boolean row '.$index);
    $tried = GstHst::tryParse($input);
    $assert(($tried !== null) === ($expected === null), 'nullable row '.$index);
    if ($expected === null) {
        $valid++;
        $value = GstHst::parse($input);
        $assert($value->compact() === $row['canonical'] && strlen($value->compact()) === 15, 'complete text row '.$index);
        $assert($value->format(GstHstFormat::Raw) === $row['canonical'], 'raw row '.$index);
        $assert($value->format(GstHstFormat::Separated) === $row['separated'], 'separated row '.$index);
        $assert($value->format(GstHstFormat::Masked) === $row['masked'], 'masked row '.$index);
        $assert(json_encode($value, JSON_THROW_ON_ERROR) === json_encode($row['canonical'], JSON_THROW_ON_ERROR), 'JSON row '.$index);
        $assert((string) $value === $row['canonical'], 'Stringable row '.$index);
        $assert(GstHst::parse($value->format(GstHstFormat::Separated))->compact() === $row['canonical'], 'printed roundtrip row '.$index);
        $assert(! BusinessNumber::isValid($value->compact()), 'BN/full account distinction row '.$index);
    } else {
        try {
            GstHst::parse($input);
            $assert(false, 'missing exception row '.$index);
        } catch (InvalidNumberException $error) {
            $assert($error::class === InvalidGstHstException::class && $error->reason->value === $expected, 'typed exception row '.$index);
            $assert($error->value === Redact::label($input), 'bounded original input row '.$index);
            $assert(! str_contains($error->getMessage(), '012345678RT0001-private'), 'safe fixed message row '.$index);
        }
    }
}
mt_srand(2121);
$baseline = mt_rand();
mt_srand(2121);
GstHst::parse('012345678RT0001');
$assert(mt_rand() === $baseline, 'no global RNG side effect');
echo json_encode(['php' => PHP_VERSION, 'rows' => count($payload), 'valid' => $valid,
    'invalid' => count($payload) - $valid, 'checks' => $checks, 'own_sources' => $paths], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/** Independent complete Graphic bitmap, UTF8/URI and sampler verification. */

use Stdnum\Global\Doi;
use Stdnum\Global\DoiFormat;
use Stdnum\Global\Internal\DoiFaker;
use Stdnum\Support\Random;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$checks = 0;
$verify = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException('DOI independent failure: '.$label);
    }
};
$encode = static function (int $point): string {
    if ($point < 128) {
        return chr($point);
    }
    $bits = decbin($point);
    $width = $point < 0x800 ? 2 : ($point < 0x10000 ? 3 : 4);
    $bits = str_pad($bits, [2 => 11, 3 => 16, 4 => 21][$width], '0', STR_PAD_LEFT);
    $firstBits = substr($bits, 0, strlen($bits) - 6 * ($width - 1));
    $out = chr([2 => 0xC0, 3 => 0xE0, 4 => 0xF0][$width] | bindec($firstBits));
    foreach (str_split(substr($bits, strlen($firstBits)), 6) as $part) {
        $out .= chr(0x80 | bindec($part));
    }

    return $out;
};
$fixture = json_decode(file_get_contents(__DIR__.'/unicode.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$bitmap = base64_decode($fixture['graphic_bitmap_lsb_base64'], strict: true);
$verify($bitmap !== false && strlen($bitmap) === 139264, 'full bitmap size');
$graphic = 0;
for ($point = 0; $point < 1114112; $point++) {
    $expected = (ord($bitmap[intdiv($point, 8)]) & (1 << ($point % 8))) !== 0;
    $graphic += (int) $expected;
    $value = '10.1/'.$encode($point);
    $verify(Doi::isValid($value) === $expected, 'Graphic U+'.strtoupper(dechex($point)));
}
$verify($graphic === 159629, 'complete Graphic population');
$native = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($native['rows'] as $row) {
    $number = new Doi($row['input']);
    $verify($number->compact() === $row['canonical'], 'native canonical');
    $verify($number->format(DoiFormat::Uri) === $row['uri'], 'URI encode');
    $verify(Doi::parse($row['uri'])->compact() === $row['canonical'], 'URI decode');
}
$faker = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($faker['rows'] as $row) {
    $number = Doi::fake(seed: $row['seed']);
    $verify($number->compact() === $row['doi'], 'seed '.$row['seed']);
    $verify($number->format(DoiFormat::Uri) === 'https://doi.org/'.$row['doi'], 'seed URI');
    $random = new Random($row['seed']);
    $verify(DoiFaker::build($random) === $row['doi'], 'helper seed');
    $reference = new Random($row['seed']);
    foreach ($row['draws_u32'] as $word) {
        $verify($reference->nextFloat() === $word / 4294967296, 'word');
    }
    $verify($random->nextFloat() === $reference->nextFloat(), 'draw count');
}
echo json_encode(['php' => PHP_VERSION, 'checks' => $checks, 'codepoints' => 1114112, 'graphic' => $graphic, 'native_rows' => count($native['rows']), 'seed_rows' => count($faker['rows']), 'status' => 'PASS'], JSON_THROW_ON_ERROR)."\n";

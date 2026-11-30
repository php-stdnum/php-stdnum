<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Doi;

function doiIndependentUtf8(int $point): string
{
    if ($point < 0x80) {
        return chr($point);
    }
    if ($point < 0x800) {
        return chr(0xC0 | ($point >> 6)).chr(0x80 | ($point & 0x3F));
    }
    if ($point < 0x10000) {
        return chr(0xE0 | ($point >> 12)).chr(0x80 | (($point >> 6) & 0x3F)).chr(0x80 | ($point & 0x3F));
    }

    return chr(0xF0 | ($point >> 18)).chr(0x80 | (($point >> 12) & 0x3F)).chr(0x80 | (($point >> 6) & 0x3F)).chr(0x80 | ($point & 0x3F));
}

it('uses Unicode17 Graphic rather than the host PCRE Unicode version or all separators', function (): void {
    expect(class_exists(Doi::class))->toBeTrue();
    $fixture = json_decode(file_get_contents(__DIR__.'/unicode.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['codepoints'])->toBe(1114112)->and($fixture['graphic_count'])->toBe(159629)->and($fixture['samples'])->toHaveCount(6154);
    foreach ($fixture['samples'] as [$point, $graphic]) {
        expect(Doi::check('10.1/'.doiIndependentUtf8($point)))->toBe($graphic ? null : GenericInvalidReason::InvalidFormat, 'U+'.strtoupper(dechex($point)));
    }
    foreach ([0x1C89, 0x1C8A, 0x11B60, 0x1F6D8] as $point) {
        expect(Doi::check('10.1/'.doiIndependentUtf8($point)))->toBeNull();
    }
});

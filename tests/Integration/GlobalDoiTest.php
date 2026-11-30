<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Doi;
use Stdnum\Global\DoiFormat;
use Stdnum\Global\Isbn13;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;

it('retains Unicode significant suffix content through the generic DOI codec and explicit disclosure', function (): void {
    $codec = new IdentifierCodec('global.doi');
    $presenter = new IdentifierPresenter();
    $raw = '10.1000/Ä/0000';
    $number = $codec->parse('https://doi.org/10.1000/%C3%84%2F0000');
    expect($number)->toBeInstanceOf(Doi::class)->and($number->compact())->toBe($raw)
        ->and($codec->parse($number)->compact())->toBe($raw)
        ->and($presenter->present($number, 'masked'))->toBe(str_repeat('*', strlen($raw)))
        ->and($presenter->present($number, 'canonical'))->toBe($raw)
        ->and($presenter->present($number, DoiFormat::Uri))->toBe('https://doi.org/10.1000/%C3%84%2F0000')
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'global.doi', 'iso' => null, 'scheme' => 'global', 'kinds' => ['object'],
        ]);
    expect(fn () => $codec->parse(123456))->toThrow(InputTypeException::class)
        ->and(fn () => $codec->parse(Isbn13::parse('9780000000002')))->toThrow(InputTypeException::class);
});

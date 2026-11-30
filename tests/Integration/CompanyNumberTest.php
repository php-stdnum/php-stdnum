<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\CompanyNumber;
use Stdnum\GB\Nino;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Registry\Registry;

it('keeps structural Companies House and NINO objects distinct in both selected codecs', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.company_number');
    $company = new CompanyNumber('00013579');
    $nino = new Nino('AB123456A');
    $companyCodec = new IdentifierCodec('gb.company_number');
    $ninoCodec = new IdentifierCodec('gb.nino');

    expect(fn () => $companyCodec->parse($nino))->toThrow(InputTypeException::class)
        ->and(fn () => $ninoCodec->parse($company))->toThrow(InputTypeException::class)
        ->and($companyCodec->parse($company)->compact())->toBe('00013579')
        ->and($ninoCodec->parse($nino)->compact())->toBe('AB123456A')
        ->and(Registry::resolve('GB.COMPANY_NUMBER')['class'])->toBe(CompanyNumber::class);
});

it('preserves numeric Companies House padding zeros and explicit HTTP disclosure', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.company_number');
    // Constructed from the published numeric grammar, not an issued-record fixture.
    $object = (new IdentifierCodec('gb.company_number'))->parse("\t13579\r");
    $presenter = new IdentifierPresenter();

    expect($object::class)->toBe(CompanyNumber::class)
        ->and($object->compact())->toBe('00013579')
        ->and($presenter->present($object, 'masked'))->toBe('0******9')
        ->and($presenter->present($object, 'canonical'))->toBe('00013579')
        ->and($presenter->present($object, 'raw'))->toBe('00013579')
        ->and($presenter->metadata($object, ['type', 'iso', 'kinds']))->toBe([
            'type' => 'gb.company_number', 'iso' => 'GB', 'kinds' => ['company'],
        ])
        ->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('"00013579"')
        ->and($presenter->nullable(null))->toBeNull();
});

it('retains Companies House prefix and suffix characters across shared presentations', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.company_number');
    $codec = new IdentifierCodec('gb.company_number');
    $presenter = new IdentifierPresenter();
    // All bodies are constructed; named categories are examples rather than a whitelist.
    foreach (['SC013579', 'NI013579', 'OC013579', 'SO013579', 'NC013579', 'LP013579', 'FC013579', 'R0013579', 'IP01357R', 'RS01357R', 'NILLP357'] as $canonical) {
        $object = $codec->parse(strtolower($canonical));
        expect($object->compact())->toBe($canonical)
            ->and($presenter->present($object, 'canonical'))->toBe($canonical)
            ->and($presenter->present($object, 'masked'))->toBe($canonical[0].'******'.$canonical[7])
            ->and($codec->parse($presenter->present($object, 'raw'))->compact())->toBe($canonical);
    }
});

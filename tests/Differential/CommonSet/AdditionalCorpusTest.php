<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Differential\CommonSet\AdditionalCorpus;

it('retains every preceding PAN input while adding the independent RF reference vectors', function (): void {
    expect(is_file(__DIR__.'/rf-creditor-reference-inputs.generated.json'))->toBeTrue();
    $previous = json_decode(file_get_contents(__DIR__.'/payment-card-pan-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $current = json_decode(file_get_contents(__DIR__.'/rf-creditor-reference-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($current['schema'])->toBe(1)->and($current['historical_count'])->toBe(14705)
        ->and($current['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($current['inputs'])->toHaveCount(191115)
        ->and($current['merged_count'])->toBe(205729)
        ->and($current['merged_sha256'])->toBe('9f5320cecbf71f5479eb218fa6577889804a098ac4addff21ed170a80a8cf0cc')
        ->and(array_values(array_intersect($current['inputs'], $previous['inputs'])))->toBe($previous['inputs'])
        ->and($current['sources'])->toHaveCount(4);
    foreach ($current['sources'] as $path => $digest) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$path))->toBe($digest);
    }
    expect(hash('sha256', json_encode($current['inputs'], JSON_THROW_ON_ERROR)))->toBe($current['inputs_sha256'])
        ->and($current['inputs'])->toContain('RF712348231', 'RF71 2348 231', 'RF68539007547034', 'RF040', 'RF9936');
});

it('retains every previous input with the independently authored ISO 6346 fixtures', function (): void {
    $previous = json_decode(file_get_contents(__DIR__.'/imei-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $current = json_decode(file_get_contents(__DIR__.'/iso6346-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($current['schema'])->toBe(1)->and($current['historical_count'])->toBe(14705)
        ->and($current['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($current['inputs'])->toHaveCount(164233)
        ->and($current['merged_count'])->toBe(178852)
        ->and($current['merged_sha256'])->toBe('6cd69f9047f5fce29fbcf4680f02e12d2eb84d2e9457503400d87480d61ef0ec')
        ->and(array_values(array_diff($previous['inputs'], $current['inputs'])))->toBe([])
        ->and($current['sources'])->toHaveCount(4);
    foreach ($current['sources'] as $path => $digest) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$path))->toBe($digest);
    }
    expect(hash('sha256', json_encode($current['inputs'], JSON_THROW_ON_ERROR)))->toBe($current['inputs_sha256']);
});

it('retains every preceding input while adding independently authored payment-card PAN vectors', function (): void {
    expect(is_file(__DIR__.'/payment-card-pan-inputs.generated.json'))->toBeTrue();
    $previous = json_decode(file_get_contents(__DIR__.'/iso6346-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $current = json_decode(file_get_contents(__DIR__.'/payment-card-pan-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($current['schema'])->toBe(1)->and($current['historical_count'])->toBe(14705)
        ->and($current['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($current['inputs'])->toHaveCount(165171)
        ->and($current['merged_count'])->toBe(179785)
        ->and($current['merged_sha256'])->toBe('0adcae2e0a71e61494dcd773b6cb6d5003e349af4f37d6b627e305222758e736')
        ->and(array_values(array_diff($previous['inputs'], $current['inputs'])))->toBe([])
        ->and($current['sources'])->toHaveCount(4);
    foreach ($current['sources'] as $path => $digest) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$path))->toBe($digest);
    }
    expect(hash('sha256', json_encode($current['inputs'], JSON_THROW_ON_ERROR)))->toBe($current['inputs_sha256']);
});

/** Independent lexical fixtures; neither native validator chooses membership. */
function additionalCorpusFixture(Closure $run): void
{
    $root = sys_get_temp_dir().'/stdnum-additional-corpus-'.bin2hex(random_bytes(8));
    mkdir($root);
    file_put_contents($root.'/spec.txt', 'independent format facts');
    $historical = ['a', 'b'];
    $document = [
        'schema' => 1,
        'historical_count' => 2,
        'historical_sha256' => hash('sha256', '["a","b"]'),
        'sources' => ['spec.txt' => hash('sha256', 'independent format facts')],
        'inputs' => ['b', 'c'],
        'inputs_sha256' => hash('sha256', '["b","c"]'),
        'merged_count' => 3,
        'merged_sha256' => hash('sha256', '["a","b","c"]'),
    ];
    $path = $root.'/additional.json';
    file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
    try {
        $run($root, $path, $historical, $document);
    } finally {
        foreach (glob($root.'/*') as $file) {
            unlink($file);
        }
        rmdir($root);
    }
}

it('merges a qualified additional corpus without changing its original input membership', function (): void {
    expect(class_exists(AdditionalCorpus::class))->toBeTrue();
    additionalCorpusFixture(function (string $root, string $path, array $historical, array $document): void {
        $result = AdditionalCorpus::merge($historical, $path, $root);
        expect($result['inputs'])->toBe(['a', 'b', 'c'])
            ->and($historical)->toBe(['a', 'b'])
            ->and($result['metadata'])->toBe([
                'additional_inputs' => 2,
                'additional_input_sources' => $document['sources'],
                'additional_input_artifact_sha256' => hash_file('sha256', $path),
            ]);
    });
});

it('rejects corrupt or stale additional inputs before an observation child runs', function (string $fault): void {
    expect(class_exists(AdditionalCorpus::class))->toBeTrue();
    additionalCorpusFixture(function (string $root, string $path, array $historical, array $document) use ($fault): void {
        switch ($fault) {
            case 'missing schema': unset($document['schema']);
                break;
            case 'wrong schema': $document['schema'] = 2;
                break;
            case 'non-list inputs': $document['inputs'] = ['key' => 'b'];
                break;
            case 'non-string input': $document['inputs'] = ['b', 1];
                break;
            case 'duplicate input': $document['inputs'] = ['b', 'b', 'c'];
                break;
            case 'unsorted input': $document['inputs'] = ['c', 'b'];
                break;
            case 'wrong input digest': $document['inputs_sha256'] = str_repeat('0', 64);
                break;
            case 'wrong historical count': $document['historical_count'] = 1;
                break;
            case 'wrong historical digest': $document['historical_sha256'] = str_repeat('0', 64);
                break;
            case 'wrong merged count': $document['merged_count'] = 2;
                break;
            case 'wrong merged digest': $document['merged_sha256'] = str_repeat('0', 64);
                break;
            case 'unknown field': $document['unexpected'] = true;
                break;
            case 'source traversal': $document['sources'] = ['../spec.txt' => hash('sha256', 'independent format facts')];
                break;
            case 'source absolute path': $document['sources'] = [$root.'/spec.txt' => hash('sha256', 'independent format facts')];
                break;
            case 'source digest mismatch': $document['sources']['spec.txt'] = str_repeat('0', 64);
                break;
            case 'source file changed': file_put_contents($root.'/spec.txt', 'changed facts');
                break;
            case 'source missing': $document['sources'] = ['missing.txt' => hash('sha256', 'independent format facts')];
                break;
            case 'sources empty': $document['sources'] = [];
                break;
            case 'missing artifact': unlink($path);
                break;
            case 'invalid JSON': file_put_contents($path, '{"schema":');
                break;
        }
        if (! in_array($fault, ['missing artifact', 'invalid JSON'], true)) {
            if (in_array($fault, ['duplicate input', 'unsorted input'], true)) {
                // Rehash the altered list so its own lexical guard must reject it.
                $document['inputs_sha256'] = hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR));
            }
            file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
        }
        expect(fn () => AdditionalCorpus::merge($historical, $path, $root))->toThrow(RuntimeException::class);
    });
})->with([
    'missing schema', 'wrong schema', 'non-list inputs', 'non-string input', 'duplicate input',
    'unsorted input', 'wrong input digest', 'wrong historical count', 'wrong historical digest',
    'wrong merged count', 'wrong merged digest', 'unknown field', 'source traversal',
    'source absolute path', 'source digest mismatch', 'source file changed', 'source missing',
    'sources empty', 'missing artifact', 'invalid JSON',
]);

it('refuses malformed historical inputs rather than silently repairing their population', function (array $historical): void {
    expect(class_exists(AdditionalCorpus::class))->toBeTrue();
    additionalCorpusFixture(function (string $root, string $path) use ($historical): void {
        expect(fn () => AdditionalCorpus::merge($historical, $path, $root))->toThrow(RuntimeException::class);
    });
})->with([
    'duplicate historical value' => [['a', 'a']],
    'non-string historical value' => [['a', 1]],
    'unsorted historical values' => [['b', 'a']],
]);

it('pins the independently authored full banking addition and its extended comparison size', function (): void {
    $path = __DIR__.'/bank-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($document['inputs'])->toHaveCount(1171)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('3213ac68a7431ddfe8ce55e345a46f4c16dbc90bf1ee557ddfdc25bb1d89f9ee')
        ->and($document['merged_count'])->toBe(15876)
        ->and($document['merged_sha256'])->toBe('daf21bbb9cdc117c0de7065c3791ae85b04484bc375d1ba22713dee460339d27');
});


it('pins the independent LEI and original banking expansion before preservation observations run', function (): void {
    $document = json_decode(file_get_contents(__DIR__.'/lei-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($document['inputs'])->toHaveCount(2273)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('f08786eaa1d7d6cc0160e4f5672bd1d3adef5e7e5d28a509cbfe8d621792d287')
        ->and($document['merged_count'])->toBe(16975)
        ->and($document['merged_sha256'])->toBe('ff3072944093106b9c849abc7b72a3d1f1bdf13e741a590c511c8b011e77563e');
});

it('pins the independent ISIN expansion while retaining the original banking and LEI inputs', function (): void {
    $path = __DIR__.'/isin-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($document['inputs'])->toHaveCount(4296)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('2aa59017998f7a42b724e51123125629602a3e91a85d4459c5d05e960ec8aacf')
        ->and($document['merged_count'])->toBe(18998)
        ->and($document['merged_sha256'])->toBe('8de622c7806d6e06de711635174c72c839a6a58d237106dcb336d1c8bc3ffe78');
    $previous = json_decode(file_get_contents(__DIR__.'/lei-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([]);
});


it('pins every prior input and the independently authored four-width GS1 expansion', function (): void {
    $document = json_decode(file_get_contents(__DIR__.'/gtin-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/fr-sirene-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($document['inputs'])->toHaveCount(6228)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('55ff3739a59bfc8627577ecb7b6007a9d6b69c59b8cdb1222eb5418a1f2ab2b7')
        ->and($document['merged_count'])->toBe(20907)
        ->and($document['merged_sha256'])->toBe('8eb6f6f5af75e3209f993214c990b64d9863521bcd48bc205eec3303e7e38786')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['sources'])->toHaveCount(5);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});


it('pins the ISBN expansion and every prior GTIN input before original behavior comparisons run', function (): void {
    $document = json_decode(file_get_contents(__DIR__.'/isbn-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/gtin-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and($document['inputs'])->toHaveCount(11011)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('4d447cb9be01399d083b89459a3241a435c63117b7df681c0b296e680e3afa6c')
        ->and($document['merged_count'])->toBe(25678)
        ->and($document['merged_sha256'])->toBe('e9e7fe6c0ade679b444e4951df4fea14a0e9883b7c16eaf997e3124df966c155')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['sources'])->toHaveCount(4);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});

it('retains every prior ISBN input in the independent ISSN comparison expansion', function (): void {
    $path = __DIR__.'/issn-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/isbn-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['inputs'])->toHaveCount(16148)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('93fe95fb1bc621f3f8880641042cb8889c1196bd125a21c4f63225876c1071aa')
        ->and($document['merged_count'])->toBe(30797)
        ->and($document['merged_sha256'])->toBe('e3667e929aed6720229640c6b4d0c7d4619e74fa3853e3e7c7a330b8e6013252')
        ->and($document['sources'])->toHaveCount(4)
        ->and(array_values(array_intersect(['03178471', '1050124X', '0174736X', '01747363', '9770174736005'], $document['inputs'])))->toHaveCount(5);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});

it('retains the complete ISSN population in the independently authored ISMN expansion', function (): void {
    $path = __DIR__.'/ismn-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/issn-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['inputs'])->toHaveCount(23143)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('77aa2ccc280f25fac6263f3b53da6d7350c600cc4edab582935da99487800985')
        ->and($document['merged_count'])->toBe(37790)
        ->and($document['merged_sha256'])->toBe('cf06c94bdc15c81e3c4321d54097539f879ef4d8d130dec7a1f9936209c74aec')
        ->and($document['sources'])->toHaveCount(4)
        ->and(array_values(array_intersect(['9790230671187', 'M-2306-7118-7', '9790000000001', 'M000000001'], $document['inputs'])))->toHaveCount(4);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});

it('retains every previous input and pins independent ISRC agency year and seed probes', function (): void {
    $path = __DIR__.'/isrc-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/ismn-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['inputs'])->toHaveCount(34704)
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe('6e0d6147c2b5c90b09ae2b2a9d44c6b41755719dd218a9c88492b40f4333660a')
        ->and($document['merged_count'])->toBe(49348)
        ->and($document['merged_sha256'])->toBe('2bf2695db5b7962c54b3587440fa799c8fa9eb1a423668609237b214d8d1dc7d')
        ->and($document['sources'])->toHaveCount(4)
        ->and(array_values(array_intersect(['TCX0A2500000', 'TCX0A2600000', 'QTX0A9900000', 'USAAA2000000', 'USAAA2099999', 'AA6QZ2000047'], $document['inputs'])))->toHaveCount(6);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});

it('retains every original input and qualifies the independent ISWC work and control probes', function (): void {
    $path = __DIR__.'/iswc-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/isrc-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['inputs'])->toHaveCount(43123)
        ->and($document['merged_count'])->toBe(57762)
        ->and($document['merged_sha256'])->toBe('741ffbdbff72dbbfb7838456a5c07933c68aab762751f592c144a22b563c2742')
        ->and($document['sources'])->toHaveCount(4)
        ->and(array_values(array_intersect(['T0345246801', 'ISWC T-034.524.680-1', 'T0000000009', 'T0000000010', 'T9999999994', 'A0345246801', 'T3452468001', 'T3452468003'], $document['inputs'])))->toHaveCount(8);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});

it('retains every prior input and qualifies independent ISNI controls and public identity spellings', function (): void {
    $path = __DIR__.'/isni-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/iswc-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['inputs'])->toHaveCount(51569)
        ->and($document['merged_count'])->toBe(66206)
        ->and($document['merged_sha256'])->toBe('50bbc43e63d6787a02659aaa9004864b6dfa8024df411dddd5565533fbc444ee')
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe($document['inputs_sha256'])
        ->and($document['sources'])->toHaveCount(5)
        ->and(array_values(array_intersect([
            '1422458635730476', 'ISNI 1422 4586 3573 0476', '0000000000000001',
            '000000000000001X', '1422-4586-3573-0476', 'https://orcid.org/1422458635730476',
        ], $document['inputs'])))->toHaveCount(6);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});

it('retains all prior input spellings and measures ORCID URI and ISNI numeric ambiguity', function (): void {
    $path = __DIR__.'/orcid-inputs.generated.json';
    expect(is_file($path))->toBeTrue();
    $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/isni-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['inputs'])->toHaveCount(59571)
        ->and($document['merged_count'])->toBe(74207)
        ->and($document['merged_sha256'])->toBe('4d24fd837f444b427367a473af1a17613dc7832f7c8c56e9be618ee52d4a6569')
        ->and(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe($document['inputs_sha256'])
        ->and($document['sources'])->toHaveCount(4)
        ->and(array_values(array_intersect([
            '0000000218250097', '0000-0002-1825-0097', 'https://orcid.org/0000-0002-1825-0097',
            'https://sandbox.orcid.org/0000-0002-1825-0097', 'https://other.example/0000-0002-1825-0097',
            '000000021694233X', '0000000000000001', '9999999999999995',
        ], $document['inputs'])))->toHaveCount(8);
    foreach ($document['sources'] as $name => $hash) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$name))->toBe($hash);
    }
});

it('retains the entire ISAN preservation corpus and independent DOI Unicode URI and Faker spellings', function (): void {
    $document = json_decode(file_get_contents(__DIR__.'/doi-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/isan-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)
        ->and($document['historical_count'])->toBe(14705)
        ->and($document['historical_sha256'])->toBe('d0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb')
        ->and(array_values(array_intersect($previous['inputs'], $document['inputs'])))->toBe($previous['inputs'])
        ->and(array_values(array_intersect(['10.1000/182', '10.123.004/a//b', 'https://doi.org/10.1/a%00z', '10.1/a b'], $document['inputs'])))->toHaveCount(4);
    foreach ($document['sources'] as $source => $sha256) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$source))->toBe($sha256);
    }
});

it('retains the entire DOI preservation corpus and independent GLN SSCC vectors and representations', function (): void {
    $document = json_decode(file_get_contents(__DIR__.'/gs1-key-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/doi-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)->and($document['historical_count'])->toBe(14705)
        ->and($document['inputs'])->toHaveCount(130829)
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['merged_count'])->toBe(145464)
        ->and($document['merged_sha256'])->toBe('93a2c42a7afc36fab595da38f097e20422fb349f05832947e3e24040d6c67ae7')
        ->and(array_values(array_intersect([
            '9521234500018', '357123450000000015', '0123456789012', '012345678901234560',
            '(414)9521234500018', '(00)357123450000000015', 'https://id.gs1.org/414/9521234500018',
        ], $document['inputs'])))->toHaveCount(7);
    expect(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe($document['inputs_sha256']);
    foreach ($document['sources'] as $relative => $sha256) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$relative))->toBe($sha256);
    }
});

it('retains the full EORI population and independent IMEI IMEISV control version and representation boundaries', function (): void {
    $document = json_decode(file_get_contents(__DIR__.'/imei-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $previous = json_decode(file_get_contents(__DIR__.'/eori-inputs.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($document['schema'])->toBe(1)->and($document['historical_count'])->toBe(14705)
        ->and($document['inputs'])->toHaveCount(161297)
        ->and(array_values(array_diff($previous['inputs'], $document['inputs'])))->toBe([])
        ->and($document['merged_count'])->toBe(175916)
        ->and($document['merged_sha256'])->toBe('d004252e77e0d26d3e18679c2cc816606d66a7ca82f840f6675592c74c9b5405')
        ->and(array_values(array_intersect([
            '260531793113837', '260531793113830', '9042015602576342',
            '000000000000000', '0000000000000000', '0000000000000099',
            'urn:gsma:imei:26053179-311383-7', '26053179-311383-7',
        ], $document['inputs'])))->toHaveCount(8);
    expect(hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)))->toBe($document['inputs_sha256']);
    foreach ($document['sources'] as $relative => $sha256) {
        expect(hash_file('sha256', dirname(__DIR__, 3).'/'.$relative))->toBe($sha256);
    }
});

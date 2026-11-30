<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Symfony\DependencyInjection\StdnumExtension;
use Stdnum\Symfony\Serializer\IdentifierNormalizer;
use Symfony\Component\DependencyInjection\ContainerBuilder;

it('keeps Serializer disabled by default even when installed', function (): void {
    $container = new ContainerBuilder();
    (new StdnumExtension())->load([['validation' => false, 'forms' => false]], $container);
    expect($container->findTaggedServiceIds('serializer.normalizer'))->toBe([])
        ->and($container->hasDefinition(IdentifierNormalizer::class))->toBeFalse();
});

it('registers only the opt-in Serializer service independently of validation and forms', function (): void {
    $container = new ContainerBuilder();
    (new StdnumExtension())->load([[
        'validation' => false,
        'forms' => false,
        'serializer' => ['enabled' => true],
    ]], $container);
    $definitions = $container->getDefinitions();
    expect(array_keys($definitions))->toBe(['service_container', IdentifierNormalizer::class]);
    $normalizer = $container->getDefinition(IdentifierNormalizer::class);
    expect($normalizer->getTag('serializer.normalizer'))->toBe([['priority' => 1000]])
        ->and($normalizer->getArgument(2))->toBe('canonical');
});

it('permits an explicit canonical Bundle default and rejects unknown defaults', function (): void {
    $container = new ContainerBuilder();
    (new StdnumExtension())->load([['serializer' => ['enabled' => true, 'representation' => 'canonical']]], $container);
    expect($container->getDefinition(IdentifierNormalizer::class)->getArgument(2))->toBe('canonical');
    expect(fn () => (new StdnumExtension())->load([['serializer' => ['representation' => 'accidental']]], new ContainerBuilder()))
        ->toThrow(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);
});

it('rejects malformed Serializer configuration without echoing values or retaining native causes', function (): void {
    $raw = '1850327414660';
    $ignore = ini_set('zend.exception_ignore_args', '0');
    $length = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        foreach ([['representation' => $raw], ['enabled' => $raw], [$raw => true], $raw] as $settings) {
            try {
                (new StdnumExtension())->load([['serializer' => $settings]], new ContainerBuilder());
                test()->fail('Invalid Serializer configuration must be refused.');
            } catch (\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException $exception) {
                expect($exception->getMessage())->not->toContain($raw)
                    ->and($exception->getPrevious())->toBeNull()
                    ->and($exception->getTraceAsString())->not->toContain($raw);
                foreach ($exception->getTrace() as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'Stdnum\\')) {
                        expect(print_r($frame['args'] ?? [], true))->not->toContain($raw);
                    }
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $ignore);
        ini_set('zend.exception_string_param_max_len', $length);
    }
});

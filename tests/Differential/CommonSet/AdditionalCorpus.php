<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential\CommonSet;

use JsonException;
use RuntimeException;

/** Explicit input expansion; neither Registry nor expected verdicts are changed. */
final class AdditionalCorpus
{
    /**
     * @param list<string> $historical
     * @return array{inputs:list<string>,metadata:array{additional_inputs:int,additional_input_sources:array<string,string>,additional_input_artifact_sha256:string}}
     */
    public static function merge(array $historical, string $path, string $sourceRoot): array
    {
        if (! self::strings($historical) || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The comparison input artifact is absent or malformed.');
        }
        try {
            $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('The comparison input artifact is not complete JSON.');
        }
        $keys = ['schema', 'historical_count', 'historical_sha256', 'sources', 'inputs', 'inputs_sha256', 'merged_count', 'merged_sha256'];
        sort($keys);
        $actualKeys = is_array($document) ? array_keys($document) : [];
        sort($actualKeys);
        if (! is_array($document) || $actualKeys !== $keys || $document['schema'] !== 1
            || ! is_array($document['inputs']) || ! self::strings($document['inputs'])
            || ! is_int($document['historical_count']) || ! is_int($document['merged_count'])
            || ! is_array($document['sources']) || $document['sources'] === [] || array_is_list($document['sources'])) {
            throw new RuntimeException('The comparison input artifact has an unsupported schema or population.');
        }
        foreach (['historical_sha256', 'inputs_sha256', 'merged_sha256'] as $key) {
            if (! is_string($document[$key]) || preg_match('/\A[a-f0-9]{64}\z/D', $document[$key]) !== 1) {
                throw new RuntimeException('The comparison input artifact has an invalid digest.');
            }
        }
        if (count($historical) !== $document['historical_count']
            || hash('sha256', json_encode($historical, JSON_THROW_ON_ERROR)) !== $document['historical_sha256']
            || hash('sha256', json_encode($document['inputs'], JSON_THROW_ON_ERROR)) !== $document['inputs_sha256']) {
            throw new RuntimeException('The original or additional comparison input population changed.');
        }
        $root = realpath($sourceRoot);
        if ($root === false) {
            throw new RuntimeException('The comparison input source tree is absent.');
        }
        foreach ($document['sources'] as $relative => $expected) {
            if (! is_string($relative) || preg_match('/\A[A-Za-z0-9_.\/-]+\z/D', $relative) !== 1
                || str_starts_with($relative, '/') || in_array('..', explode('/', $relative), true)
                || ! is_string($expected) || preg_match('/\A[a-f0-9]{64}\z/D', $expected) !== 1) {
                throw new RuntimeException('The comparison input source identity is malformed.');
            }
            $source = realpath($root.'/'.$relative);
            if ($source === false || ! str_starts_with($source, $root.'/') || ! is_file($source)
                || hash_file('sha256', $source) !== $expected) {
                throw new RuntimeException('The comparison input source identity changed.');
            }
        }
        $merged = array_values(array_unique(array_merge($historical, $document['inputs']), SORT_STRING));
        sort($merged, SORT_STRING);
        if (count($merged) !== $document['merged_count']
            || hash('sha256', json_encode($merged, JSON_THROW_ON_ERROR)) !== $document['merged_sha256']) {
            throw new RuntimeException('The merged comparison input population changed.');
        }

        return ['inputs' => $merged, 'metadata' => [
            'additional_inputs' => count($document['inputs']),
            'additional_input_sources' => $document['sources'],
            'additional_input_artifact_sha256' => hash_file('sha256', $path),
        ]];
    }

    private static function strings(array $inputs): bool
    {
        if ($inputs === [] || ! array_is_list($inputs) || count(array_filter($inputs, 'is_string')) !== count($inputs)
            || count(array_unique($inputs, SORT_STRING)) !== count($inputs)) {
            return false;
        }
        $sorted = $inputs;
        sort($sorted, SORT_STRING);

        return $inputs === $sorted;
    }
}

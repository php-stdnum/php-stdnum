<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential;

use RuntimeException;

/** Bound the verdict and format observations, keeping all baseline classes in every arm. */
final class IncrementPartition
{
    private const MAX_INPUTS = 1024;

    // Bound the product of registered baseline classes and inputs per stripe.
    private const MAX_OBSERVATIONS = 524288;

    /**
     * @param  list<string>  $corpus  complete, sorted corpus
     * @return array{list<string>, int} selected inputs and guard input limit
     */
    public static function select(array $corpus, int $baselineTypes, string|false $partition): array
    {
        $count = count($corpus);
        if ($baselineTypes < 1 || $count < 1) {
            throw new RuntimeException('Empty increment comparison population.');
        }
        $limit = min(self::MAX_INPUTS, intdiv(self::MAX_OBSERVATIONS, $baselineTypes));
        if ($limit === 0) {
            throw new RuntimeException('Comparing a single input exceeds the increment observation budget.');
        }
        $part = $parts = 1;
        if ($partition !== false) {
            if (! preg_match('/^([1-9][0-9]*)\/([1-9][0-9]*)$/D', $partition, $matches)) {
                throw new RuntimeException('Expected an increment input partition of the form i/N.');
            }
            $part = (int) $matches[1];
            $parts = (int) $matches[2];
            if ($parts > $count || $part > $parts) {
                throw new RuntimeException('The requested increment partition is outside the corpus.');
            }
        }
        $minimum = intdiv($count - 1, $limit) + 1;
        if ($parts < $minimum) {
            throw new RuntimeException("Increment budget requires at least {$minimum} partitions. Run every STDNUM_INCREMENT_PARTITION=i/N.");
        }

        $selected = [];
        for ($i = $part - 1; $i < $count; $i += $parts) {
            $selected[] = $corpus[$i];
        }

        return [$selected, $limit];
    }
}

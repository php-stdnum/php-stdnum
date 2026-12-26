<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FakerPHP;

use DateTimeImmutable;
use InvalidArgumentException;
use Stdnum\Contract\Fakeable;
use Stdnum\Registry\Registry;

/** Register an instance with FakerPHP's Generator::addProvider(). */
final class IdentifierProvider
{
    /**
     * Generate the native object for an exact canonical Registry ID.
     * The selector must already be a string. FakerPHP invokes formatters from
     * a coercive caller, so a string type declaration would convert objects.
     *
     * @throws InvalidArgumentException for invalid selectors or native generation refusals
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function stdnumIdentifier(#[\SensitiveParameter] mixed $selector, ?int $seed = null, ?DateTimeImmutable $now = null): Fakeable
    {
        if (is_string($selector)) {
            try {
                $entry = Registry::resolve($selector);
            } catch (InvalidArgumentException) {
                // Keep the rejected selector out of the public exception chain.
                $entry = null;
            }
            if ($entry !== null && $entry['id'] === $selector && is_subclass_of($entry['class'], Fakeable::class)) {
                // The native contract fixes these names across differing parameter positions.
                /** @var \Closure(?int $seed, ?DateTimeImmutable $now): Fakeable $generate */
                $generate = $entry['class']::fake(...);

                return $generate(seed: $seed, now: $now);
            }
        }

        throw new InvalidArgumentException('A canonical selector with native generation support is required.');
    }
}

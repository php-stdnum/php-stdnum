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
     * @throws InvalidArgumentException for an unknown selector, a type without a generator or a native generation refusal
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function stdnumIdentifier(#[\SensitiveParameter] mixed $selector, ?int $seed = null, ?DateTimeImmutable $now = null): Fakeable
    {
        $entry = null;
        if (is_string($selector)) {
            try {
                $entry = Registry::resolve($selector);
            } catch (InvalidArgumentException) {
                // Keep the rejected selector out of the public exception chain.
            }
        }
        if ($entry === null || $entry['id'] !== $selector) {
            throw new InvalidArgumentException('Unknown identifier selector. Use an exact canonical ID string such as "ro.cnp".');
        }
        if (! is_subclass_of($entry['class'], Fakeable::class)) {
            throw new InvalidArgumentException(sprintf('The identifier type "%s" has no generator.', $entry['id']));
        }

        // The native contract fixes these names across differing parameter positions.
        /** @var \Closure(?int $seed, ?DateTimeImmutable $now): Fakeable $generate */
        $generate = $entry['class']::fake(...);

        return $generate(seed: $seed, now: $now);
    }
}

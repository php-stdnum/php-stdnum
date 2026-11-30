<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stringable;

/** @see docs/reference/ca.md#ca-postal-code-provenance */
#[NumberType(iso: Iso::CA, kind: Kind::PostalRouting, name: 'Canadian postal code', localName: 'Postal code / Code postal')]
final readonly class PostalCode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const FIRST = 'ABCEGHJKLMNPRSTVXY';

    private const LETTER = 'ABCEGHJKLMNPRSTVWXYZ';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostalCodeException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        $pattern = sprintf('/\A[%1$s][0-9][%2$s] ?[0-9][%2$s][0-9]\z/D', self::FIRST, self::LETTER);
        if (preg_match($pattern, $upper) !== 1) {
            $width = strlen($upper);
            if ($width > 0 && $width !== 6 && strspn($upper, self::LETTER.'0123456789') === $width) {
                throw new InvalidPostalCodeException($value, GenericInvalidReason::InvalidLength, 'A compact Canadian postal code has six characters.');
            }

            throw new InvalidPostalCodeException($value, GenericInvalidReason::InvalidFormat, 'A Canadian postal code uses the permitted letters and digits in ANA NAN order.');
        }
        $this->value = str_replace(' ', '', $upper);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $value = self::FIRST[$rng->nextInt(0, strlen(self::FIRST) - 1)].$rng->nextInt(0, 9);
        for ($i = 0; $i < 2; $i++) {
            $value .= self::LETTER[$rng->nextInt(0, strlen(self::LETTER) - 1)].$rng->nextInt(0, 9);
        }

        return new static($value);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return match ($format) {
            PostalFormat::Raw => $this->value,
            PostalFormat::Masked => Mask::window($this->value),
            PostalFormat::Separated => substr($this->value, 0, 3).' '.substr($this->value, 3),
        };
    }
}

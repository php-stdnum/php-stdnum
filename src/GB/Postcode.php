<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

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

/** @see docs/reference/gb.md#gb-postcode-provenance */
#[NumberType(iso: Iso::GB, kind: Kind::PostalRouting, name: 'United Kingdom postcode', localName: 'Postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const INWARD_LETTERS = 'ABDEFGHJLNPQRSTUWXYZ';

    // AN, ANN, ANA, AAN, AANN and AANA, plus four retired London districts.
    private const OUTWARD = '(?:[A-PR-UWYZ](?:[0-9][0-9A-HJKPSTUVWX]?|[A-HJ-Y][0-9][0-9ABEHMNPRVWXY]?)|W1[MNRY])';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        $pattern = sprintf('/\A(?:GIR ?0AA|XM4 ?5HQ|%s ?[0-9][%s]{2})\z/D', self::OUTWARD, self::INWARD_LETTERS);
        if (preg_match($pattern, $upper) !== 1) {
            $width = strlen($upper);
            if (($width < 5 || $width > 7) && preg_match('/\A[A-Z0-9]+\z/D', $upper) === 1) {
                throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'A compact UK postcode has five to seven characters.');
            }

            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'The postcode must fit a supported UK outward and inward code or a documented special code.');
        }
        $this->value = str_replace(' ', '', $upper);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $district = $rng->nextInt(0, 9);
        $sector = $rng->nextInt(0, 9);
        $value = 'M'.$district.$sector;
        for ($i = 0; $i < 2; $i++) {
            $value .= self::INWARD_LETTERS[$rng->nextInt(0, strlen(self::INWARD_LETTERS) - 1)];
        }

        return new static($value);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return match ($format) {
            PostalFormat::Raw => $this->value,
            PostalFormat::Masked => Mask::window($this->value),
            PostalFormat::Separated => substr($this->value, 0, -3).' '.substr($this->value, -3),
        };
    }
}

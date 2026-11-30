<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SK;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\Internal\NumericPostalCode;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stringable;

/**
 * Slovak postal routing code. Structural validation and lexical generation (docs/reference/sk.md#sk-psc-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/svkEn.pdf
 */
#[NumberType(iso: Iso::SK, kind: Kind::PostalRouting, name: 'Slovak postal routing code', localName: 'Poštové smerovacie číslo', abbreviation: 'PSČ', id: 'sk.psc')]
final readonly class Psc implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 5, InvalidPscException::class, split: 3, separator: ' ');
        if (! in_array($digits[0], ['0', '8', '9'], true)) {
            throw new InvalidPscException($value, GenericInvalidReason::InvalidComponent, 'Slovak PSČ starts with 0, 8 or 9.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('0%04d', Fake::rng($seed)->nextInt(0, 9_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: 3, separator: ' ');
    }
}

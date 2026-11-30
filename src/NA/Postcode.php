<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NA;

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
 * Namibian postcode. Structural validation and lexical generation (docs/reference/na.md#na-postcode-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/namEn.pdf
 */
#[NumberType(iso: Iso::NA, kind: Kind::PostalRouting, name: 'Namibian postcode', localName: 'Post Code', id: 'na.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 5, InvalidPostcodeException::class);
        if ($digits[2] !== '0') {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'NamPost phase-one codes require zero in the service position.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%05d', Fake::rng($seed)->nextInt(10_000, 10_034)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

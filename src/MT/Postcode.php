<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MT;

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
use Stdnum\Support\InputBound;
use Stringable;

/**
 * Maltese postcode. Structural validation and lexical generation (docs/reference/mt.md#mt-postcode-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/mltEn.pdf
 */
#[NumberType(iso: Iso::MT, kind: Kind::PostalRouting, name: 'Maltese postcode', localName: 'Postcode', id: 'mt.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        if (preg_match('/\A([A-Z]{3}) ?([0-9]+)\z/D', strtoupper($value), $matches) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'Maltese postcodes require three ASCII letters followed by digits, optionally separated by one space.');
        }
        if (strlen($matches[2]) !== 4) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'Maltese postcodes require four digits after the locality code.');
        }
        $this->value = $matches[1].$matches[2];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static('ZTN'.Fake::rng($seed)->nextInt(1_000, 1_999));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, 3, ' ');
    }
}

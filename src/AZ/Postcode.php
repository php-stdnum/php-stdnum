<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AZ;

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

/** @see docs/reference/az.md#az-postcode-provenance */
#[NumberType(iso: Iso::AZ, kind: Kind::PostalRouting, name: 'Azerbaijani postal index', localName: 'Poçt indeksi', id: 'az.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        if (preg_match('/\AAZ[ -]?([0-9]+)\z/iD', $value, $matches) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'Azerbaijani indices require AZ and ASCII digits, optionally separated by a space or hyphen.');
        }
        if (strlen($matches[1]) !== 4) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'Azerbaijani postal indices require four digits.');
        }
        $this->value = 'AZ'.$matches[1];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static('AZ'.sprintf('%04d', Fake::rng($seed)->nextInt(1_000, 1_099)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

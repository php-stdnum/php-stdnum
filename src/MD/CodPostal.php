<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MD;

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

/** @see docs/reference/md.md#md-cod-postal-provenance */
#[NumberType(iso: Iso::MD, kind: Kind::PostalRouting, name: 'Moldovan postal code', localName: 'Cod poștal', id: 'md.cod_postal')]
final readonly class CodPostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidCodPostalException::inputTooLarge($value);
        }
        if (preg_match('/\A(?:MD-?)?([0-9]+)\z/iD', $value, $matches) !== 1) {
            throw new InvalidCodPostalException($value, GenericInvalidReason::InvalidFormat, 'Moldovan postal codes require ASCII digits, optionally preceded by MD or MD-.');
        }
        if (strlen($matches[1]) !== 4) {
            throw new InvalidCodPostalException($value, GenericInvalidReason::InvalidLength, 'Moldovan postal codes require four digits.');
        }
        $this->value = 'MD'.$matches[1];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static('MD'.sprintf('%04d', Fake::rng($seed)->nextInt(2_000, 2_099)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, 2);
    }
}

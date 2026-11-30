<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NU;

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
 * @see docs/reference/nu.md#nu-postcode-provenance
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/niuEn.pdf
 */
#[NumberType(iso: Iso::NU, kind: Kind::PostalRouting, name: 'Niuean postcode', localName: 'Postcode', id: 'nu.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const POSTCODE = '9974';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $code = NumericPostalCode::digits($value, 4, InvalidPostcodeException::class);
        if ($code !== self::POSTCODE) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'The postcode falls outside the documented Niuean postcode field.');
        }
        $this->value = $code;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        // Preserve the native null-seed draw even for a single-value domain.
        Fake::rng($seed);

        return new static(self::POSTCODE);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AD;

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
 * Andorran postal code. Structural validation and lexical generation (docs/reference/ad.md#ad-codi-postal-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/andEn.pdf
 */
#[NumberType(iso: Iso::AD, kind: Kind::PostalRouting, name: 'Andorran postal code', localName: 'Codi postal', id: 'ad.codi_postal')]
final readonly class CodiPostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidCodiPostalException::inputTooLarge($value);
        }
        if (preg_match('/\AAD([0-9]+)\z/iD', $value, $matches) !== 1) {
            throw new InvalidCodiPostalException($value, GenericInvalidReason::InvalidFormat, 'The postal code requires AD followed by ASCII digits.');
        }
        if (strlen($matches[1]) !== 3) {
            throw new InvalidCodiPostalException($value, GenericInvalidReason::InvalidLength, 'The postal code requires 3 digits after AD.');
        }
        $this->value = 'AD'.$matches[1];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('AD%d00', Fake::rng($seed)->nextInt(1, 7)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DJ;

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
 * @see docs/reference/dj.md#dj-code-postal-provenance
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/djiEn.pdf
 */
#[NumberType(iso: Iso::DJ, kind: Kind::PostalRouting, name: 'Djibouti postcode', localName: 'Code postal', id: 'dj.code_postal')]
final readonly class CodePostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 5, InvalidCodePostalException::class);
        if (! str_starts_with($digits, '77')) {
            throw new InvalidCodePostalException($value, GenericInvalidReason::InvalidComponent, 'Djibouti uses the country routing code 77.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('771%02d', Fake::rng($seed)->nextInt(1, 5)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

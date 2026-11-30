<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\Internal\NumericPostalCode;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stringable;

/**
 * Estonian postcode. Structural validation and lexical generation (docs/reference/ee.md#ee-sihtnumber-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/estEn.pdf
 */
#[NumberType(iso: Iso::EE, kind: Kind::PostalRouting, name: 'Estonian postcode', localName: 'Sihtnumber', id: 'ee.sihtnumber')]
final readonly class Sihtnumber implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = NumericPostalCode::digits($value, 5, InvalidSihtnumberException::class);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%05d', Fake::rng($seed)->nextInt(0, 99_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

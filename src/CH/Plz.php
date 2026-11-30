<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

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
 * Swiss postal routing code. Structural validation and lexical generation (docs/reference/ch.md#ch-plz-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/cheEn.pdf
 */
#[NumberType(iso: Iso::CH, kind: Kind::PostalRouting, name: 'Swiss postal routing code', localName: 'Postleitzahl / numéro postal d’acheminement / numero postale d’avviamento', abbreviation: 'PLZ', id: 'ch.plz')]
final readonly class Plz implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 4, InvalidPlzException::class);
        if ($digits[0] === '0') {
            throw new InvalidPlzException($value, GenericInvalidReason::InvalidComponent, 'Swiss postal routing code requires a nonzero first digit.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%04d', Fake::rng($seed)->nextInt(1_000, 9_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

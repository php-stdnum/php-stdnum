<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LV;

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
 * Latvian postcode. Structural validation and lexical generation (docs/reference/lv.md#lv-pasta-indekss-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/lvaEn.pdf
 */
#[NumberType(iso: Iso::LV, kind: Kind::PostalRouting, name: 'Latvian postcode', localName: 'Pasta indekss', id: 'lv.pasta_indekss')]
final readonly class PastaIndekss implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPastaIndekssException::inputTooLarge($value);
        }
        if (preg_match('/\ALV-?([0-9]+)\z/iD', $value, $matches) !== 1) {
            throw new InvalidPastaIndekssException($value, GenericInvalidReason::InvalidFormat, 'Latvian postal indices require LV and ASCII digits, optionally separated by a hyphen.');
        }
        if (strlen($matches[1]) !== 4) {
            throw new InvalidPastaIndekssException($value, GenericInvalidReason::InvalidLength, 'Latvian postal indices require four digits after LV.');
        }
        $this->value = 'LV'.$matches[1];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static('LV'.sprintf('%04d', Fake::rng($seed)->nextInt(1_000, 1_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, 2);
    }
}

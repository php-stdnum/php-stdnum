<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GH;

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
 * Ghanaian postcode. Structural validation and lexical generation (docs/reference/gh.md#gh-postcode-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ghaEn.pdf
 */
#[NumberType(iso: Iso::GH, kind: Kind::PostalRouting, name: 'Ghanaian postcode', localName: 'Postcode', id: 'gh.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        if (preg_match('/\A([A-Z][A-Z0-9])-?([0-9]+)\z/D', strtoupper($value), $matches) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'Ghanaian postcodes require a region letter, a district letter or digit and an ASCII numeric area, optionally separated by one hyphen.');
        }
        if (strlen($matches[2]) < 3 || strlen($matches[2]) > 4) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'Ghanaian postcodes require three or four area digits.');
        }
        $this->value = $matches[1].$matches[2];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static('AK'.sprintf('%03d', Fake::rng($seed)->nextInt(0, 999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, 2);
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BB;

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
 * Barbadian postal code. Structural validation and lexical generation (docs/reference/bb.md#bb-postal-code-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/brbEn.pdf
 */
#[NumberType(iso: Iso::BB, kind: Kind::PostalRouting, name: 'Barbadian postal code', localName: 'Postal Code', id: 'bb.postal_code')]
final readonly class PostalCode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostalCodeException::inputTooLarge($value);
        }
        if (preg_match('/\ABB([0-9]+)\z/iD', $value, $matches) !== 1) {
            throw new InvalidPostalCodeException($value, GenericInvalidReason::InvalidFormat, 'The postal code requires BB followed by ASCII digits.');
        }
        if (strlen($matches[1]) !== 5) {
            throw new InvalidPostalCodeException($value, GenericInvalidReason::InvalidLength, 'The postal code requires 5 digits after BB.');
        }
        $this->value = 'BB'.$matches[1];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('BB%05d', Fake::rng($seed)->nextInt(26_000, 26_099)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}

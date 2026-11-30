<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BM;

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
 * @see docs/reference/bm.md#bm-postal-code-provenance
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/bmuEn.pdf
 */
#[NumberType(iso: Iso::BM, kind: Kind::PostalRouting, name: 'Bermuda postal code', localName: 'Postal code', id: 'bm.postal_code')]
final readonly class PostalCode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostalCodeException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        if (preg_match('/\A([A-Z]{2}) ?([A-Z]+|[0-9]+)\z/D', $upper, $parts) !== 1) {
            throw new InvalidPostalCodeException($value, GenericInvalidReason::InvalidFormat, 'Use two letters followed by two digits or two letters, with an optional space.');
        }
        $compact = $parts[1].$parts[2];
        if (strlen($compact) !== 4) {
            throw new InvalidPostalCodeException($value, GenericInvalidReason::InvalidLength, 'The postal code requires 4 characters.');
        }
        $this->value = $compact;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('FL%02d', Fake::rng($seed)->nextInt(0, 99)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: 2, separator: ' ');
    }
}

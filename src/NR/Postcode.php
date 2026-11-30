<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NR;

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
use Stdnum\Postal\Internal\PrefixedPostalCode;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stringable;

/**
 * @see docs/reference/nr.md#nr-postcode-provenance
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/nruEn.pdf
 */
#[NumberType(iso: Iso::NR, kind: Kind::PostalRouting, name: 'Nauruan ordinary-mail postcode', localName: 'Postcode', id: 'nr.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const POSTCODE = 'NRU68';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $code = PrefixedPostalCode::compact($value, 'NRU', 2, InvalidPostcodeException::class);
        if ($code !== self::POSTCODE) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'The postcode falls outside the documented Nauruan ordinary-mail postcode field.');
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

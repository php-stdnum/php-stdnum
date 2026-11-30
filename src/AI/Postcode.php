<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AI;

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
 * @see docs/reference/ai.md#ai-postcode-provenance
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/aiaEn.pdf
 */
#[NumberType(iso: Iso::AI, kind: Kind::PostalRouting, name: 'Anguillan postcode', localName: 'Postal code', id: 'ai.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const POSTCODE = 'AI2640';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        if (preg_match('/\AAI-?([0-9]+)\z/D', strtoupper($value), $parts) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'Use AI followed by digits, optionally separated by a hyphen.');
        }
        if (strlen($parts[1]) !== 4) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'The numeric part requires four digits.');
        }
        if ('AI'.$parts[1] !== self::POSTCODE) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'The digits do not match the Anguillan postcode.');
        }
        $this->value = self::POSTCODE;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        Fake::rng($seed);

        return new static(self::POSTCODE);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: 2);
    }
}

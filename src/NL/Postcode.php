<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stringable;

/**
 * European PostNL numeric and letter fields, in compact or official presentation.
 * See docs/reference/nl.md#nl-postcode-provenance.
 *
 * @link https://developer.postnl.nl/documentation-rest/
 */
#[NumberType(iso: Iso::NL, kind: Kind::PostalRouting, name: 'European Netherlands postal code', localName: 'Postcode', abbreviation: 'Postcode', id: 'nl.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const string LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private const string FORMAT_MESSAGE = 'The Dutch postcode requires four digits followed by two uppercase letters.';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        if (preg_match('/\A(?:[A-Z0-9]+|[0-9]{4} [A-Z]{2})\z/D', $value) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, self::FORMAT_MESSAGE);
        }
        $compact = str_replace(' ', '', $value);
        if (strlen($compact) !== 6) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'The Dutch postcode has six positions.');
        }
        if (preg_match('/\A[0-9]{4}[A-Z]{2}\z/D', $compact) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, self::FORMAT_MESSAGE);
        }
        if ($compact[0] === '0' || in_array(substr($compact, 4), ['SA', 'SD', 'SS'], true)) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'The European Dutch postcode has a prohibited initial digit or letter pair.');
        }
        $this->value = $compact;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $digits = (string) $rng->nextInt(1000, 9999);
        $first = self::LETTERS[$rng->nextInt(0, 25)];
        $alphabet = $first === 'S' ? 'BCEFGHIJKLMNOPQRTUVWXYZ' : self::LETTERS;
        $last = $alphabet[$rng->nextInt(0, strlen($alphabet) - 1)];

        return new static($digits.$first.$last);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return match ($format) {
            PostalFormat::Raw => $this->value,
            PostalFormat::Masked => Mask::window($this->value),
            PostalFormat::Separated => substr($this->value, 0, 4).' '.substr($this->value, 4),
        };
    }
}

<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\AU\Internal\TfnChecksum;
use Stdnum\AU\Internal\TfnFaker;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Australian Tax File Number: structural eight- or nine-digit MOD11 validation.
 *
 * Positional weights apply directly to the supplied width; no zero is added or
 * discarded. Exact compact or 3-3-3 space groups are accepted, with 3-3-2 groups
 * for eight digits as project presentation policy. Only outer ASCII whitespace
 * is trimmed. Known reporting substitutes and the eight-zero absence sentinel
 * are refused. Reporting exemptions are a separate application concern.
 *
 * The public arithmetic remains [CORROBORATED:au-tfn-mod11]. Direct eight-digit
 * acceptance has no universal historical issuance proof
 * [CORROBORATED:au-tfn-eight-digit-scope]. The eight-zero sentinel is project
 * policy [UNSOURCED:au-tfn-eight-zero-sentinel]. Maximal Company and Person
 * purposes do not classify a value's holder [UNSOURCED:au-tfn-holder-possibility].
 * No assignment, existence, taxpayer status, holder identity, nationality,
 * legal form or tax eligibility is established. ABN, ACN, ARBN and WPN remain
 * distinct identifiers. No personal or generated TFN is queried at an authority.
 *
 * Rules, source periods and limitations: docs/reference/au.md#au-tfn-provenance
 *
 * @link https://www.oecd.org/tax/automatic-exchange/crs-implementation-and-assistance/tax-identification-numbers/Australia-TIN.pdf Exact TFN identity, widths and possible purposes
 * @link https://www.anao.gov.au/work/performance-audit/australian-taxation-office-tax-file-number-integrity Historical eight- and nine-digit identity
 * @link https://softwaredevelopers.ato.gov.au/TFNspecification Reporting specification, substitution codes and algorithm access context
 */
#[NumberType(
    iso: Iso::AU,
    kind: Kind::Tax,
    name: 'Australian Tax File Number (structure only)',
    abbreviation: 'TFN',
    additionalKinds: [Kind::Company, Kind::Person],
    id: 'au.tfn',
)]
final readonly class Tfn implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = TfnFormat::class;

    /** Current reporting substitutes; the final eight-zero entry is project policy. */
    private const REPORTING_CODES = [
        '000000000', '111111111', '333333333', '444444444', '987654321',
        '00000000',
    ];

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidTfnException::inputTooLarge($value);
            }

            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[0-9]+\z/D', $normalized) === 1) {
                if (! in_array(strlen($normalized), [8, 9], true)) {
                    throw InvalidTfnException::invalidLength($normalized);
                }
            } elseif (preg_match('/\A[0-9]{3} [0-9]{3} [0-9]{2,3}\z/D', $normalized) === 1) {
                $normalized = str_replace(' ', '', $normalized);
            } else {
                throw InvalidTfnException::invalidFormat($normalized);
            }

            if (in_array($normalized, self::REPORTING_CODES, true)) {
                throw InvalidTfnException::invalidComponent($normalized);
            }
            if (! TfnChecksum::passes($normalized)) {
                throw InvalidTfnException::invalidChecksum($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidTfnException $exception) {
            throw $exception->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidTfnException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidTfnException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /**
     * One bounded eight-body draw, at most two body candidates and no clock read.
     * Nine-digit structural values may coincide with issued TFNs. Non-issuance,
     * reservation, uniqueness, fictional holders and taxpayer status are unknown.
     */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        return new static(TfnFaker::build(Fake::rng($seed)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] TfnFormat $format = TfnFormat::Raw): string
    {
        return match ($format) {
            TfnFormat::Raw => $this->value,
            TfnFormat::Masked => Mask::window($this->value),
            TfnFormat::Separated => substr($this->value, 0, 3).' '.substr($this->value, 3, 3).' '.substr($this->value, 6),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /** @return array<never, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}

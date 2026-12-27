<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Luhn;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * ISO/IEC 7812 structural PAN; no payment-scheme or account existence assertion.
 * [CORROBORATED:global-payment-card-pan-checksum] Current complete final Annex B unread.
 * [UNSOURCED:global-payment-card-pan-allocation-unchecked] No IIN/account allocation check.
 * Sources, rules and limitations: docs/reference/banking-and-securities.md#global-payment-card-pan-provenance.
 *
 * @link https://www.iso.org/standard/70484.html ISO/IEC 7812-1:2017
 * @link https://www.ansi.org/about/roles/registration-program/iin IIN registration
 * @link https://www.pcisecuritystandards.org/faqs/1492/ Display and storage boundaries
 */
#[GlobalNumberType(kind: Kind::Bank, name: 'Payment card primary account number', abbreviation: 'PAN', id: 'global.payment_card_pan')]
final readonly class PaymentCardPan implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = PaymentCardPanFormat::class;

    /** Exact Visa Acceptance sandbox specimens; never expanded into an IIN range. */
    private const array SANDBOX_SPECIMENS = ['4111111111111111', '5555555555554444', '378282246310005', '6011111111111117'];

    /** Prevent incidental property/debug exports from revealing canonical text. */
    private SensitiveParameterValue $pan;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPaymentCardPanException::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw InvalidPaymentCardPanException::invalidFormat($value);
        }
        if (strlen($value) < 10 || strlen($value) > 19) {
            throw InvalidPaymentCardPanException::invalidLength($value);
        }
        if (! Luhn::isValid($value)) {
            throw InvalidPaymentCardPanException::invalidChecksum($value);
        }
        $this->pan = new SensitiveParameterValue($value);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidPaymentCardPanException) {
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
        } catch (InvalidPaymentCardPanException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Arithmetic only, never registration or payment eligibility. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Finite sandbox specimen sampling only; never use output for live payments. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(self::SANDBOX_SPECIMENS[Fake::rng($seed)->nextInt(0, 3)]);
    }

    /** Explicit full disclosure: the caller owns access, transport and storage controls. */
    public function value(): string
    {
        $value = $this->pan->getValue();
        if (! is_string($value)) {
            throw new LogicException('Payment card PAN has no canonical text.');
        }

        return $value;
    }

    /** Explicit full disclosure; every leading zero is significant. */
    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] PaymentCardPanFormat $format = PaymentCardPanFormat::Raw): string
    {
        return match ($format) {
            PaymentCardPanFormat::Raw => $this->value(),
            PaymentCardPanFormat::Masked => Mask::revealTrailing($this->value(), 4),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->format();
    }

    public function __toString(): string
    {
        return $this->format();
    }

    /** @return array{pan:string} */
    public function __debugInfo(): array
    {
        return ['pan' => $this->format(PaymentCardPanFormat::Masked)];
    }
}

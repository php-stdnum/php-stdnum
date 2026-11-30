<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Verification;

/**
 * The ternary result of an existence check: exists / does-not-exist /
 * undetermined. Constructed only through the three named factories, so the
 * invariants hold by construction — an {@see ExistenceStatus::Undetermined}
 * always carries a {@see UndeterminedReason}, and the other two never do.
 *
 * "Undetermined" is deliberately a distinct outcome from "not exists": a check
 * that could not complete tells you nothing about the number's existence.
 */
final readonly class ExistenceResult
{
    private function __construct(
        public ExistenceStatus $status,
        public ?UndeterminedReason $reason = null,
        public ?TraderInfo $trader = null,
    ) {
    }

    /**
     * The check completed with a positive verdict — for VIES, the number is valid
     * for cross-border transactions within the EU. Optional trader details when
     * the service returns them.
     */
    public static function exists(?TraderInfo $trader = null): self
    {
        return new self(ExistenceStatus::Exists, trader: $trader);
    }

    /**
     * The check completed with a negative verdict — for VIES, the number is not
     * valid for cross-border transactions within the EU. That does not prove no
     * such registration exists: a trader registered only domestically lands here
     * ({@see ExistenceStatus::NotExists}).
     */
    public static function notExists(): self
    {
        return new self(ExistenceStatus::NotExists);
    }

    /**
     * The check could not reach a verdict — not a statement about existence.
     */
    public static function undetermined(UndeterminedReason $reason): self
    {
        return new self(ExistenceStatus::Undetermined, reason: $reason);
    }

    /**
     * A copy carrying only the existence verdict, with any {@see TraderInfo}
     * stripped. A sole trader's name/address is personal data, so this is what the
     * verifier persists to a shared cache by default — the PII stays in the live
     * response and never lands in a PSR-16 store for the TTL (docs/development/architecture.md#privacy-and-disclosure).
     */
    public function withoutTrader(): self
    {
        return $this->trader === null ? $this : new self($this->status, $this->reason, null);
    }

    public function isExists(): bool
    {
        return $this->status === ExistenceStatus::Exists;
    }

    public function isNotExists(): bool
    {
        return $this->status === ExistenceStatus::NotExists;
    }

    public function isUndetermined(): bool
    {
        return $this->status === ExistenceStatus::Undetermined;
    }
}

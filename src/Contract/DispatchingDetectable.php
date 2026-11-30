<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * A {@see Detectable} that is a **dispatcher/facade** — it validates by resolving
 * a routing key (e.g. an EU VAT country prefix) and delegating to a concrete
 * national type, adding no number logic of its own.
 *
 * Detection uses this to **collapse** the facade into its delegate: when a value
 * validates as both the facade and the national type it delegated to, the two are
 * one identification counted twice, not two independent matches. Keeping both
 * manufactures a same-confidence tie that nulls `best()`. The Detector
 * drops the facade candidate whenever its {@see delegateType()} is also among the
 * matches, so the more specific national delegate is the answer.
 */
interface DispatchingDetectable extends Detectable
{
    /**
     * The concrete type this facade delegated validation to for the value it
     * parsed — the class whose match makes the facade redundant.
     *
     * @return class-string<Detectable>
     */
    public function delegateType(): string;
}

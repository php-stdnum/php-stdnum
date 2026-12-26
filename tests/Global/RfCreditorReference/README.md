<!-- SPDX-License-Identifier: MIT -->

# RF Creditor Reference expectations

The builder imports no PHP or stdnum implementation: Python arbitrary integers
expand letters into decimal digits and independently compute `% 97` and `98 − r`.
The builder has `--check` for exact reproducibility.

Five positive values are explicitly published instructional specimens, not
invoice, account or payment records:

| Value | Publisher and location |
| --- | --- |
| `RF712348231` | ISO 11649:2009 public preview, Annex B.1.7, p5 |
| `RF18539007547034` | EPC069-12, v3.1, 19 March 2024, sections 2.2/2.3, pp3/4 |
| `RF541234`, `RF98REF1234` | Finance Finland, October 2023 guide, p1, valid 18 November 2024 |
| `RF81123453` | Nordea support, Finnish creditor-reference formation, Phase 2 |

Sources and access limits are in
[global rf creditor reference provenance](../../../docs/reference/banking-and-securities.md#global-rf-creditor-reference-provenance).
The retrieved public ISO facsimile prints `RF68539007547034` in Annex A; its
remainder is 51, while the EPC value above remainders to 1. The literal is retained
as a negative example. This does not claim to have inspected the JS-only ISO OBP
or protected full text.

The native fixtures cover all 97 canonical generation controls 02..98 and all 100
verification pairs for those bodies. Clauses 6.2.3–6.2.5 verify remainder 1,
including congruent 00/01/99 alternatives in three classes; generation remains
canonical. There are 1302 positional values (21 positions × 62 characters),
21 lengths and explicit zero/case extremes. Upper/lowercase bodies are accepted
and retained; the RF prefix is literal uppercase. Only compact or exact groups
of four with ASCII spaces are accepted, with outer ASCII whitespace trimmed.

Faker fixtures reproduce the local mulberry32 stream independently for 2008
seeds: 0..1999, signed/uint32 seams, and 64-bit extremes. The first draw chooses
length 1..21; following draws choose one character from
`0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz`, without retries.
This covers all lengths, characters, and 97 generation controls. A supplied clock
is ignored. Explicit seeds preserve global MT; a null seed draws once globally.
These are synthetic local structure/control examples without issuance,
nonassignment, uniqueness or existence guarantees.

`verify-standalone.php ROOT native|runtime` checks the numeric examples without
Composer and reports the loaded source paths.
`verify-faults.py --source ROOT --out MANAGED_WORKSPACE --php php8.3 --php php8.4
--php php8.5` applies behavioral faults to minimal source copies. It checks the
loaded paths and changed bytes, requires independent assertions to fail and
reruns the checks after restoring the original bytes and modes.

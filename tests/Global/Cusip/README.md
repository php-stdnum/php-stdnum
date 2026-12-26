<!-- SPDX-License-Identifier: MIT -->

# CUSIP independent expectations

`build-expectations.py` reads no PHP or external stdnum code and imports no
securities dataset. Its explicit character conversion map and grouped odd/even contributions follow
CGS's public *Inside the CGS Identification System* (2024), printed pp8–9.
It enumerates all ten complete-number congruences to choose the control.
Published `837649128` and `392690QT3` each complete the body contribution to 50;
CGS's current identifier illustrations independently supply `303075105`,
`023135106` and `008911703`. A changed final control and the independently calculated `1E3456786` boundary
prove the builder rejects corrupted arithmetic. The latter detects a wrong
contribution for E at a doubled position (14×2=28, decimal sum 10).

CGS's linked 2023 Private Placement Numbers factsheet qualifies `*`, `@`, `#`
only at positions 6–8 as a PPN-compatible formation branch. Tests preserve that
scope and reject recomputed controls with symbols at positions 1–5. No PPN
allocation, CINS identity or conversion to ISIN is inferred. The complete source
and limitation record is [global cusip provenance](../../../docs/reference/banking-and-securities.md#global-cusip-provenance).

Bounded expectations contain five public illustrations, 297 position/character
rows, ten controls, twelve numeric historical shapes, four edges, fifteen
forbidden symbol positions, two explicit CINS structural overlaps and 72 numeric
Faker seeds.
Generation and validation are independently checked: Faker agreement with its
own validator is not evidence. Numeric generation deliberately selects a narrow
historical subset; synthetic values may coincide with real identifiers.

Regenerate with `python3 tests/Global/Cusip/build-expectations.py`; add `--check`
to compare the committed bytes. Run `vendor/bin/pest --parallel
tests/Global/Cusip` on a compatible development graph.

`verify-standalone.php` and `verify-faults.py` reuse the existing source-only
fault-control procedure: checksum bypass, reversed parity, shifted symbol value,
raw mask output, extra local Faker draw and extra global draw are applied to
isolated source copies. The controller verifies the changed bytes and syntax,
checks for a behavioral assertion failure and reruns the checks after restoration.

# LEI independent expectations

`build-expectations.py` uses Python arbitrary integers for ISO 17442 conversion
and forward MOD 97-10 control, plus integer mulberry32 for the separately frozen
library sampling policy. It calls no PHP implementation and queries no generated
value. `python3 tests/Global/Lei/build-expectations.py --check` reproduces both
fixtures: 42 synthetic bodies, 97 residues, 3 historical residue-equivalent control
spellings and 2,008 seeds.

The published GLEIF identity anchor has its exact source in the native fixture.
Other positives are constructed structural strings; none asserts assignment,
reservation, non-assignment or current registration. Actual corporate observations
belong in the separate reality corpus. Source periods and compatibility acceptance
are recorded in [global Legal Entity Identifier](../../../docs/reference/banking-and-securities.md#global-lei-provenance).

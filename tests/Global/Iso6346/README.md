# ISO 6346 independent vectors

`native.generated.json` combines published specimens with synthetic formation
boundaries. The BIC identification figure shows `BICU 123456 5`; the corrected
ISO 6346:2022 public sample, 7.2.1.1 Figure 1, shows `ABZU 001234 3`. The historical
ISO 6346:1995 Annex A worked example is `ZEPU 003725 5` (sum 4592). See
[the source reference](../../../docs/reference/international.md#global-iso6346-provenance) for precise
source access, versions, digests and the current Annex A access limitation.

The Python builder uses the corrected explicit letter table and positional
products. Native Pest tests verify it through reverse Horner evaluation and an
independent alphabet-rank formula. The Node reader separately checks both native
fixtures and portable mulberry32 Faker expectations, preserving signed integer
seeds as BigInt. No production PHP or competing implementation builds these
expectations.

Run `python3 tests/Global/Iso6346/build-expectations.py --check` and
`node tests/Global/Iso6346/verify-independent.mjs --self-test`. The reader proves
three applied fixture corruptions fail before trusting its restored result.
Normal native and Faker tests run with Pest. The 2,008 seeds exercise ten draws for owner letters, U/J/Z category,
then six decimal serial digits. Values demonstrate local formation only. They
make no claim about owner registration, licensing, assignment, existence,
uniqueness or nonassignment.

The same builder exports 207 source-adjudicated rows to
`tests/Oracle/fixtures/global-iso6346.json`, replayed through the existing
`FixtureCorpusRunner`. The export adds no checksum implementation or external
oracle execution; it reuses the independent formation fixture and its boundaries.

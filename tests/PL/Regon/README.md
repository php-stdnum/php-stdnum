# Independent REGON expectations

`build-expectations.py` imports no PHP source, Faker,
validator or third-party stdnum. It uses explicit integer coefficient polynomials from GUS's
`isRegonValid` and a separate integer mulberry32 implementation.

```sh
python3 tests/PL/Regon/build-expectations.py --check
php8.3 vendor/bin/pest tests/PL/Regon --parallel
php8.3 vendor/bin/pest tests/Oracle/PlRegonCorpusTest.php --parallel
```

The corpus includes all 11 remainders for both widths, all 10 decimal controls,
80 entity/120 local positional constructions, nine wrong-parent/correct-final
cases, zeros, width/format/input-bound refusals and typed textual surfaces.
208 independent seeds each specify both 9/14 results and exact 8/12 draw states;
additional tests cover global-MT, uint32 equivalence, ignored hostile clocks and
safe errors/TypeError traces. No acceptance depends only on Faker→validator.
The Oracle fixture contains 210 source-adjudicated rows; no cross-library parity
is asserted. Its constant row count is an instrument population guard.

The optional `qualify-source.py` reads the actual linked GUS script with a 1 MiB
bound and decodes it without executing it. `--file=DOWNLOADED_SCRIPT` repeats the
same factual reading offline. A modified-weight input must fail before accepting
its reported weights. Only factual summaries are printed; GUS code is not bundled.
Source identity, exact links, grades and historical boundaries are in
[pl regon provenance](../../../docs/reference/pl.md#pl-regon-provenance).

All numeric constructions are synthetic. The separate reality corpus contains
two minimal public institutional/corporate observations, without personal names,
contacts or addresses. Those observations are finite evidence, never a complete
issued-population or registration-status oracle.
`build-issued.py --out=FRESH_EXTERNAL_JSON` reproduces that bounded field
projection from the two fixed official publications, using `pdftotext` for NFZ
page 98. Use the managed data TMPDIR; no registration query or raw source archive
is created. Publication changes or missing labels fail instead of guessing.
